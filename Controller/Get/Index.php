<?php
/**
 * SMCstylus_ProductAttachments – Download controller.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Get;

use Magento\Customer\Model\SessionFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpHeadActionInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Session\Config\ConfigInterface as SessionConfig;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductAttachments\Model\Access;
use SMCstylus\ProductAttachments\Model\Attachment;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\MainCore\Model\Security\VisitorIp;
use SMCstylus\ProductAttachments\Model\Download\Protection;
use SMCstylus\ProductAttachments\Model\Download\Recorder;
use SMCstylus\ProductAttachments\Model\Download\Responder;
use SMCstylus\ProductAttachments\Model\Download\RouteFlag;
use SMCstylus\ProductAttachments\Model\Storage;

class Index implements HttpGetActionInterface, HttpHeadActionInterface
{
    public function __construct(
        private readonly Request $request,
        private readonly Response $response,
        private readonly RouteFlag $flag,
        private readonly AttachmentRepository $repository,
        private readonly Access $access,
        private readonly Storage $storage,
        private readonly Responder $responder,
        private readonly Recorder $recorder,
        private readonly StoreManagerInterface $storeManager,
        private readonly SessionFactory $sessionFactory,
        private readonly SessionConfig $sessionConfig,
        private readonly Protection $protection,
        private readonly VisitorIp $visitorIp
    ) {
    }

    public function execute(): ResponseInterface
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        // a guest has no session cookie: Plugin\NoGuestSession keeps the framework from starting one (no file, no Set-Cookie)
        $session = $this->request->getCookie($this->sessionConfig->getName()) ? $this->sessionFactory->create() : null;
        $customerId = $session && $session->isLoggedIn() ? (int)$session->getCustomerId() : null;
        $groupId = $customerId ? (int)$session->getCustomerGroupId() : 0;
        $session?->writeClose(); // release the session lock before the file is opened and streamed

        $a = $this->flag->isMarked() ? $this->repository->getByToken((string)$this->request->getParam('token')) : null;
        $handle = null;
        $allowed = $a !== null && $this->access->allows($a, $storeId, $groupId, $customerId);
        if ($allowed && $a->getType() === 'link') {
            // Access has just re-validated the address (http/https only); the visitor leaves for exactly that URL
            if ($this->request->getMethod() !== 'HEAD' && !$this->recordDownload($a, $storeId, $groupId, $customerId)) {
                return $this->notFound();
            }

            return $this->response->setHttpResponseCode(302)->setHeader('Location', $a->getPath(), true)
                ->setHeader('Cache-Control', 'no-store, private', true)->setHeader('X-Content-Type-Options', 'nosniff', true);
        }
        if ($allowed) {
            try {
                $handle = $this->storage->open($a);
            } catch (\Throwable $e) {
                $handle = null;
            }
        }
        if ($handle === null) {
            // one answer for every refusal
            return $this->notFound();
        }
        $status = $this->responder->prepare(
            $a,
            $handle,
            $storeId,
            (string)$this->request->getHeader('If-None-Match'),
            (string)$this->request->getHeader('If-Modified-Since'),
            $this->response
        );
        if ($status !== 200 || $this->request->getMethod() === 'HEAD') {
            fclose($handle);
            return $this->response;
        }
        // device cookie, then simultaneous-download slots; nothing here applies to links, HEAD or 304
        $ip = $this->visitorIp->get();
        $cookie = $this->request->getCookie(Protection::COOKIE);
        $cookie = is_string($cookie) && $this->protection->validCookie($cookie) ? $cookie : null; // unsigned or forged = no cookie
        $robot = false;
        $step = $this->protection->cookieStep(
            $cookie,
            (string)$this->request->getParam('ck') === '1',
            function () use (&$robot, $ip, $customerId): bool {
                return $robot = $customerId === null && $this->protection->robot($ip, (string)$this->request->getHeader('User-Agent')) !== null;
            }
        );
        if ($step !== Protection::COOKIE_OK) {
            fclose($handle);
            $this->response->clearHeaders();

            return $step === Protection::COOKIE_REDIRECT ? $this->askForCookie() : $this->refusal(403, (string)__('Enable cookies to download this file.'));
        }
        if ($cookie === null && !$robot) {
            $this->setCookie($this->protection->newCookie()); // cookies are optional here: give the device its identity for the next download
            $cookie = null;
        }
        $held = $this->protection->acquire($customerId, $cookie, $ip, $robot);
        if ($held === null) {
            fclose($handle);
            $this->response->clearHeaders();

            return $this->refusal(429, (string)__('Too many downloads at once. Try again in a few seconds.'), ['Retry-After' => '5']);
        }
        try {
            if (!$this->recordDownload($a, $storeId, $groupId, $customerId)) {
                fclose($handle);
                $this->response->clearHeaders(); // drop the ETag etc. set for the file: a refusal looks like any other

                return $this->notFound();
            }
            $this->responder->stream($handle, $this->response);
        } finally {
            $this->protection->release($held);
        }

        return $this->response;
    }

    private function setCookie(string $value): void
    {
        // path follows the store's base path (subdirectory installs); Secure also when the base URL is https (TLS ended at a proxy)
        $base = (string)$this->storeManager->getStore()->getBaseUrl();
        $path = rtrim((string)(parse_url($base, PHP_URL_PATH) ?: ''), '/') . '/smcfile/';
        $secure = $this->request->isSecure() || str_starts_with(strtolower($base), 'https://');
        $this->response->setHeader(
            'Set-Cookie',
            Protection::COOKIE . '=' . $value . '; Path=' . $path . '; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : ''),
            false
        );
    }

    /** Gives the device its cookie and sends it back to the same address with ck=1, which tells a second visit from a first. */
    private function askForCookie(): ResponseInterface
    {
        $uri = '/' . ltrim((string)preg_replace('/([?&])ck=[^&]*&?/', '$1', $this->request->getRequestUri()), '/');
        $uri = rtrim($uri, '?&');
        $this->setCookie($this->protection->newCookie());

        return $this->response->setHttpResponseCode(302)
            ->setHeader('Location', $uri . (str_contains($uri, '?') ? '&' : '?') . 'ck=1', true)
            ->setHeader('Cache-Control', 'no-store, private', true);
    }

    /** 403 / 429: a small translated page; not an access refusal, so it differs from the 404 on purpose. */
    private function refusal(int $code, string $message, array $headers = []): ResponseInterface
    {
        foreach ($headers as $k => $v) {
            $this->response->setHeader($k, $v, true);
        }
        $m = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        return $this->response->setHttpResponseCode($code)->setHeader('Cache-Control', 'no-store, private', true)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8', true)->setHeader('X-Robots-Tag', 'noindex', true)
            ->setBody('<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $m
                . '</title></head><body style="font:16px/1.5 sans-serif;max-width:32em;margin:15vh auto;padding:0 1em"><p>' . $m . '</p></body></html>');
    }

    /** One answer for every refusal. */
    private function notFound(): ResponseInterface
    {
        return $this->response->setHttpResponseCode(404)->setHeader('Cache-Control', 'no-store, private', true)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8', true)->setBody('Not found');
    }

    /** Records the download once; false when the period limit (re-checked under a lock) refuses it. */
    private function recordDownload(Attachment $a, int $storeId, int $groupId, ?int $customerId): bool
    {
        $p = $this->request->getParam('p');

        return $this->access->recordWithinLimit($a, $customerId, fn() => $this->recorder->record(
            $a,
            is_scalar($p) && ctype_digit((string)$p) ? (int)$p : null,
            $storeId,
            $groupId,
            $customerId,
            (string)$this->request->getHeader('User-Agent')
        ));
    }
}
