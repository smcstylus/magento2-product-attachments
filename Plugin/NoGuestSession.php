<?php
/**
 * SMCstylus_ProductAttachments – Session guard.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Session\Config\ConfigInterface;
use Magento\Framework\Session\SessionStartChecker;
use SMCstylus\ProductAttachments\Controller\Router;

/** A guest download (no session cookie) must not start a session: no session file, no Set-Cookie. */
class NoGuestSession
{
    public function __construct(private readonly Http $request, private readonly ConfigInterface $config)
    {
    }

    public function afterCheck(SessionStartChecker $subject, bool $result): bool
    {
        return $result
            && !(preg_match(Router::PATH, (string)$this->request->getPathInfo()) && !$this->request->getCookie($this->config->getName()));
    }
}
