<?php
/**
 * SMCstylus_ProductAttachments – Upload validator (extension, size, MIME and magic bytes).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Upload;

use SMCstylus\ProductAttachments\Model\Config;

class Validator
{
    /** Any dot-separated part of the name equal to one of these is refused (shell.php.pdf). */
    private const FORBIDDEN_PARTS = [
        'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'phar', 'pht', 'html', 'htm', 'js',
        'svg', 'shtml', 'cgi', 'pl', 'py', 'sh', 'exe',
    ];

    /** Fixed MIME stored per extension (never the sniffed value). */
    public const CANONICAL_MIME = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'txt' => 'text/plain',
        'csv' => 'text/csv',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'zip' => 'application/zip',
    ];

    private const TEXT_MIMES = ['text/plain', 'text/csv', 'application/csv', 'application/x-empty'];
    private const ACTIVE = '/<\?|<script|<!doctype|<html|<body|<iframe|<img|<svg|<object|<embed|\bon\w+\s*=/i';

    private const OOXML = ['docx', 'xlsx', 'pptx'];
    private const OLE = ['doc', 'xls', 'ppt'];
    private const MIMES = [
        'pdf' => ['application/pdf', 'application/x-pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
    ];

    /** @var Config */
    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Lower-case extension from the last dot (empty when there is none).
     */
    public function extension(string $name): string
    {
        return strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    }

    /**
     * @param string $path file to check
     * @param string $originalName name the uploader gave it
     * @param int|null $maxBytes override of the configured size limit
     * @return string[] translated reasons, empty = accepted
     */
    public function validate(string $path, string $originalName, ?int $maxBytes = null): array
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $originalName)) {
            return [(string)__('The file name contains invalid characters.')];
        }
        $ext = $this->extension($originalName);
        $errors = [];
        foreach (array_slice(explode('.', strtolower(basename($originalName))), 1) as $part) {
            $part = (string)preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $part);
            if (in_array($part, self::FORBIDDEN_PARTS, true)) {
                $errors[] = (string)__('The file name contains a forbidden part (.%1).', mb_substr($part, 0, 20));
                break;
            }
        }
        if (!in_array($ext, $this->config->getAllowedExtensions(), true)) {
            $errors[] = (string)__('The file type ".%1" is not allowed.', mb_substr($ext, 0, 20));
        }
        $size = is_file($path) ? (int)filesize($path) : 0;
        $max = $maxBytes ?? $this->config->getMaxBytes();
        if ($size <= 0) {
            $errors[] = (string)__('The file is missing or empty.');
        } elseif ($size > $max) {
            $errors[] = (string)__('The file is larger than %1 MB.', round($max / 1048576, 2));
        }
        if ($errors) {
            return $errors;
        }
        if (!$this->contentMatches($path, $ext)) {
            return [(string)__('The file content does not match its extension.')];
        }
        if (in_array($ext, ['txt', 'csv'], true) && $this->hasActiveContent($path)) {
            return [(string)__('The file contains active content (script or markup).')];
        }

        return [];
    }

    private function contentMatches(string $path, string $ext): bool
    {
        $fh = fopen($path, 'rb');
        $head = $fh ? (string)fread($fh, 16) : '';
        $fh && fclose($fh);
        $mime = strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($path));

        if (in_array($ext, ['txt', 'csv'], true)) {
            return in_array($mime, self::TEXT_MIMES, true);
        }
        if (in_array($ext, self::OLE, true)) {
            return str_starts_with($head, "\xD0\xCF\x11\xE0")
                && (str_starts_with($mime, 'application/vnd.ms-') || $mime === 'application/msword'
                    || str_contains($mime, 'cdf') || str_contains($mime, 'ole-storage'));
        }
        if (in_array($ext, self::OOXML, true)) {
            return str_starts_with($head, "PK\x03\x04")
                && ($mime === 'application/zip' || str_starts_with($mime, 'application/vnd.openxmlformats-'))
                && $this->zipHas($path, '[Content_Types].xml');
        }
        $magic = match ($ext) {
            'pdf' => str_starts_with($head, '%PDF-'),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'zip', 'odt', 'ods' => str_starts_with($head, "PK\x03\x04"),
            default => false,
        };

        return $magic && in_array($mime, self::MIMES[$ext] ?? [], true);
    }

    private function zipHas(string $path, string $entry): bool
    {
        $zip = new \ZipArchive();
        $found = $zip->open($path) === true && $zip->locateName($entry) !== false;
        $zip->close();

        return $found;
    }

    /** Whole file in 8 KB chunks, 64-byte overlap (ponytail: an `on...=` name longer than the overlap could straddle a chunk). */
    private function hasActiveContent(string $path): bool
    {
        $fh = fopen($path, 'rb');
        if (!$fh) {
            return true;
        }
        $tail = '';
        while (!feof($fh)) {
            $buf = $tail . (string)fread($fh, 8192);
            if (str_contains($buf, "\0") || preg_match(self::ACTIVE, $buf)) {
                fclose($fh);
                return true;
            }
            $tail = substr($buf, -64);
        }
        fclose($fh);

        return false;
    }
}
