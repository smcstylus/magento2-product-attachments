<?php
/**
 * SMCstylus_ProductAttachments – File storage.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductAttachments\Api\Data\AttachmentInterface;

/**
 * Files live under var/smcstylus/attachments/<2 hex>/<token>.<ext>. Every write, read and delete goes through
 * relativePath() (token and extension validated) and then checks that the real path is that exact path inside
 * the storage root, so symlinks and traversal cannot leave it.
 */
class Storage
{
    private DirectoryList $directoryList;

    public function __construct(DirectoryList $directoryList)
    {
        $this->directoryList = $directoryList;
    }

    /** Real path of the storage root, created on first use. */
    public function root(): string
    {
        $base = $this->directoryList->getPath(DirectoryList::VAR_DIR) . '/smcstylus/attachments';
        if (!is_dir($base) && !@mkdir($base, 0775, true) && !is_dir($base)) {
            throw new LocalizedException(__('Attachment storage is not writable.'));
        }
        $real = realpath($base);
        if ($real === false) {
            throw new LocalizedException(__('Attachment storage is not writable.'));
        }

        return $real;
    }

    public function relativePath(string $token, string $ext): string
    {
        if (!Token::isValid($token)) {
            throw new LocalizedException(__('Invalid attachment token.'));
        }
        if (!preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            throw new LocalizedException(__('Invalid attachment file extension.'));
        }

        return substr($token, 0, 2) . "/$token.$ext";
    }

    /**
     * Copies a file into the storage and returns its relative path. The source is left in place.
     */
    public function put(string $srcPath, string $token, string $ext): string
    {
        $rel = $this->relativePath($token, $ext);
        if (!is_file($srcPath) || !is_readable($srcPath)) {
            throw new LocalizedException(__('The attachment source file cannot be read.'));
        }
        $root = $this->root();
        $dir = $root . '/' . substr($token, 0, 2);
        if (is_link($dir) || (!is_dir($dir) && !@mkdir($dir, 0775) && !is_dir($dir)) || realpath($dir) !== $dir) {
            throw $this->outside();
        }
        $target = "$root/$rel";
        $tmp = $dir . '/.tmp-' . bin2hex(random_bytes(6));
        if (!@copy($srcPath, $tmp)) {
            @unlink($tmp);
            throw new LocalizedException(__('Attachment storage is not writable.'));
        }
        @chmod($tmp, 0640);
        // link() fails when the target exists (also as a symlink), so nothing is ever overwritten
        $linked = @link($tmp, $target);
        @unlink($tmp);
        if (!$linked) {
            throw new LocalizedException(__('The attachment file already exists.'));
        }

        return $rel;
    }

    /** Opens the stored file of a file attachment for reading. */
    public function open(AttachmentInterface $attachment)
    {
        if ($attachment->getType() !== 'file') {
            throw new LocalizedException(__('This attachment has no stored file.'));
        }
        $path = $this->existing($attachment->getToken(), $attachment->getExt());
        $handle = $path === null ? false : @fopen($path, 'rb');
        if (!$handle) {
            throw new LocalizedException(__('The attachment file is missing.'));
        }

        return $handle;
    }

    /** Removes a stored file; false when there was none. */
    public function delete(string $token, string $ext): bool
    {
        $path = $this->existing($token, $ext);

        return $path !== null && @unlink($path);
    }

    /** Absolute path of the stored file, null when absent; refuses anything that resolves elsewhere. */
    private function existing(string $token, string $ext): ?string
    {
        $path = $this->root() . '/' . $this->relativePath($token, $ext);
        if (is_link($path)) {
            throw $this->outside();
        }
        if (!is_file($path)) {
            return null;
        }
        if (realpath($path) !== $path) {
            throw $this->outside();
        }

        return $path;
    }

    private function outside(): LocalizedException
    {
        return new LocalizedException(__('The path is outside the attachment storage.'));
    }
}
