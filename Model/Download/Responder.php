<?php
/**
 * SMCstylus_ProductAttachments – Download responder.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\Response\Http;
use SMCstylus\ProductAttachments\Model\Attachment;
use SMCstylus\ProductAttachments\Model\Upload\Validator;

/** Headers, conditional requests and chunked streaming of a stored file. */
class Responder
{
    private const MAX_NAME = 150;
    private const INLINE = ['pdf', 'png', 'jpg', 'jpeg', 'webp'];

    /** Name shown to the visitor: store filename, else label, else code; the extension is always the stored one. */
    public function downloadName(Attachment $a, int $storeId): string
    {
        $name = (string)($a->resolve('filename', $storeId) ?: $a->resolve('label', $storeId) ?: $a->getCode());
        $name = trim((string)preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $name));
        $ext = $a->getExt() === '' ? '' : '.' . $a->getExt();
        $name = $name === '' ? $a->getCode() : $name;
        if ($ext !== '' && str_ends_with(strtolower($name), $ext)) {
            $name = substr($name, 0, -strlen($ext));
        }

        return mb_substr($name, 0, max(1, self::MAX_NAME - strlen($ext))) . $ext;
    }

    private function isInline(string $mode, string $ext): bool
    {
        return $mode === 'inline' && in_array($ext, self::INLINE, true);
    }

    /** Strong validator: changes with content, update time, mode and the name shown to the visitor. */
    public function etag(Attachment $a, string $name): string
    {
        return '"' . hash('sha256', implode('|', [$a->getSha256(), (string)$a->getData('updated_at'), $a->getMode(), $name])) . '"';
    }

    /** RFC 6266: quote-free ASCII fallback plus filename* in percent-encoded UTF-8. */
    public function disposition(string $mode, string $ext, string $name): string
    {
        $type = $this->isInline($mode, $ext) ? 'inline' : 'attachment';
        $tr = class_exists(\Transliterator::class) ? \Transliterator::create('Any-Latin; Latin-ASCII') : null;
        $ascii = $tr ? (string)$tr->transliterate($name) : $name;
        $ascii = trim((string)preg_replace(['/["\\\\%;]+/', '/[^\x20-\x7E]+/', '/\s+/'], ['', '_', ' '], $ascii));

        return $type . '; filename="' . ($ascii === '' ? 'download' : $ascii) . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /** Sets status and headers and returns 200 or 304; the caller streams the body only for 200 and GET. */
    public function prepare(Attachment $a, $handle, int $storeId, string $ifNoneMatch, string $ifModifiedSince, Http $response): int
    {
        $name = $this->downloadName($a, $storeId);
        $updated = (string)$a->getData('updated_at');
        $etag = $this->etag($a, $name);
        $mtime = $updated !== '' ? strtotime($updated . ' UTC') : false;
        // inline PDFs cannot live under `sandbox` (Chrome's viewer breaks); everything else is sandboxed. The site policy is skipped for this route.
        $inlinePdf = $a->getExt() === 'pdf' && $this->isInline($a->getMode(), $a->getExt());
        $response->setHeader('Cache-Control', 'private, max-age=0', true)
            ->setHeader('ETag', $etag, true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Content-Security-Policy', $inlinePdf ? "default-src 'none'; object-src 'self'; plugin-types application/pdf" : 'sandbox', true);
        if ($mtime !== false) {
            $response->setHeader('Last-Modified', gmdate('D, d M Y H:i:s', $mtime) . ' GMT', true);
        }
        $since = $mtime !== false && $ifModifiedSince !== '' ? strtotime($ifModifiedSince) : false;
        // If-None-Match wins over If-Modified-Since when both are sent
        $same = $ifNoneMatch !== ''
            ? trim($ifNoneMatch) === '*' || in_array($etag, array_map(static fn($t) => preg_replace('#^W/#', '', trim($t)), explode(',', $ifNoneMatch)), true)
            : ($since !== false && $mtime !== false && $since >= $mtime);
        if ($same) {
            $response->setHttpResponseCode(304);

            return 304;
        }
        $mime = Validator::CANONICAL_MIME[$a->getExt()] ?? 'application/octet-stream';
        $response->setHttpResponseCode(200);
        $response->setHeader('Content-Type', $mime, true)
            ->setHeader('Content-Length', (string)fstat($handle)['size'], true)
            ->setHeader('Content-Disposition', $this->disposition($a->getMode(), $a->getExt(), $name), true);

        return 200;
    }

    public function stream($handle, Http $response): void
    {
        $response->sendHeaders();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        while (!feof($handle)) {
            echo fread($handle, 65536);
            flush();
        }
        fclose($handle);
    }
}
