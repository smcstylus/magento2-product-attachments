<?php
/**
 * SMCstylus_ProductAttachments – Extension icons.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Icon\RemixSvg;

/**
 * The icon of a file extension, set by hand (without a row an extension shows its default Remix icon, see IconDefaults).
 * A row can hold both a Remix icon with a color and an image (an uploaded one, or the PNG generated from the Remix
 * icon); use_image says which one the storefront prints. Images are small and validated (png, jpg, webp only; no SVG),
 * so they are stored publicly under pub/media/smcstylus/attachments/icons/<sha1>.<ext>. A Remix icon keeps its name,
 * color and the inline SVG MainCore extracted for it when it was saved.
 */
class IconRepository
{
    public const DIR = 'smcstylus/attachments/icons';
    public const MAX_BYTES = 524288;
    public const MAX_SIDE = 512;
    private const TYPES = [IMAGETYPE_PNG => ['png', 'image/png'], IMAGETYPE_JPEG => ['jpg', 'image/jpeg'], IMAGETYPE_WEBP => ['webp', 'image/webp']];

    /** @var array<string, array{path: ?string, remix: ?string, color: ?string, svg: ?string, use_image: bool}>|null ext => row, one query per request */
    private ?array $rows = null;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DirectoryList $directoryList,
        private readonly StoreManagerInterface $storeManager,
        private readonly RemixSvg $remixSvg
    ) {
    }

    /** Lower-case key [a-z0-9]{1,10}; a leading dot is allowed. */
    public static function normalize(string $ext): string
    {
        $ext = strtolower(ltrim(trim($ext), '.'));
        if (!preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            throw new LocalizedException(__('The extension must be 1 to 10 letters or digits.'));
        }

        return $ext;
    }

    /** @return array<string, string> extension => public image URL (uploaded images only) */
    public function getMap(): array
    {
        $base = rtrim($this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/';

        return array_map(static fn(string $p) => $base . $p, $this->paths());
    }

    /** @return array<string, array{path: ?string, remix: ?string, color: ?string, svg: ?string, use_image: bool}> every icon set by hand, by extension */
    public function getRows(): array
    {
        return $this->rows();
    }

    /** @return list<array{extension: string, path: ?string, remix: ?string, color: ?string, updated: int}> */
    public function getList(): array
    {
        $out = [];
        foreach ($this->rows() as $ext => $r) {
            $out[] = ['extension' => $ext, 'path' => $r['path'], 'remix' => $r['remix'], 'color' => $r['color'],
                'updated' => $r['path'] !== null ? (int)@filemtime($this->mediaRoot() . '/' . $r['path']) : 0];
        }

        return $out;
    }

    public function has(string $ext): bool
    {
        return isset($this->rows()[self::normalize($ext)]);
    }

    /** @return array{0: string, 1: string, 2: string} validated [name, color, svg]: the name must exist, the color is #rrggbb */
    private function remixParts(string $name, string $color): array
    {
        $name = (string)preg_replace('/^ri-/', '', strtolower(trim($name)));
        $color = strtolower(trim($color));
        $svg = $this->remixSvg->get($name);
        if ($svg === null) {
            throw new LocalizedException(__('Choose a Remix icon from the list.'));
        }
        if (!preg_match(IconDefaults::COLOR, $color)) {
            throw new LocalizedException(__('The color must look like #d93a2f.'));
        }

        return [$name, $color, $svg];
    }

    /** Sets (or replaces) the extension's Remix icon and color and switches the extension to it; a stored image is kept for "Use PNG". */
    public function saveIcon(string $ext, string $name, string $color): void
    {
        $ext = self::normalize($ext);
        [$name, $color, $svg] = $this->remixParts($name, $color);
        $this->locked(function () use ($ext, $name, $color, $svg): void {
            $this->resource->getConnection()->insertOnDuplicate(
                $this->table(),
                ['extension' => $ext, 'remix' => $name, 'color' => $color, 'svg' => $svg, 'use_image' => 0],
                ['remix', 'color', 'svg', 'use_image']
            );
            $this->rows = null;
            $this->dropIfDefault($ext);
        });
    }

    /** Switches an extension that has an image between the image (true) and its Remix icon / the default (false). */
    public function useImage(string $ext, bool $image): void
    {
        $ext = self::normalize($ext);
        $this->locked(function () use ($ext, $image): void {
            $row = $this->rows()[$ext] ?? null;
            if ($row === null || ($image && $row['path'] === null)) {
                throw new LocalizedException(__('There is no PNG or image for this extension.'));
            }
            $this->resource->getConnection()->update($this->table(), ['use_image' => $image ? 1 : 0], ['extension = ?' => $ext]);
            $this->rows = null;
        });
    }

    /** Removes the stored image (file and reference); the Remix choice stays, a row with nothing left goes. */
    public function deleteImage(string $ext): void
    {
        $ext = self::normalize($ext);
        $this->locked(function () use ($ext): void {
            $row = $this->rows()[$ext] ?? null;
            if ($row === null || $row['path'] === null) {
                throw new LocalizedException(__('There is no PNG or image for this extension.'));
            }
            $db = $this->resource->getConnection();
            if ($row['remix'] === null) {
                $db->delete($this->table(), ['extension = ?' => $ext]);
            } else {
                $db->update($this->table(), ['path' => null, 'use_image' => 0], ['extension = ?' => $ext]);
            }
            $this->rows = null;
            $this->dropFile($row['path']);
            $this->dropIfDefault($ext);
        });
    }

    /** A row with no image whose icon and color are the type default (or that holds nothing) is a copy of the default: removed. */
    private function dropIfDefault(string $ext): void
    {
        $row = $this->rows()[$ext] ?? null;
        if ($row === null || $row['path'] !== null) {
            return;
        }
        if ($row['remix'] === null || [$row['remix'], $row['color']] === IconDefaults::for($ext)) {
            $this->resource->getConnection()->delete($this->table(), ['extension = ?' => $ext]);
            $this->rows = null;
        }
    }

    /**
     * Validates the image, re-encodes it, stores it and makes it the extension's image, in use. The Remix choice is kept;
     * a generated PNG passes the icon and color it was drawn from, which become the Remix choice.
     */
    public function save(string $ext, string $sourcePath, ?string $remixName = null, ?string $color = null): void
    {
        $ext = self::normalize($ext);
        $parts = $remixName !== null ? $this->remixParts($remixName, (string)$color) : null;
        $type = $this->check($sourcePath);
        $bytes = $this->reencode($sourcePath, $type);
        $dir = $this->mediaRoot() . '/' . self::DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new LocalizedException(__('The icon folder is not writable.'));
        }
        $rel = self::DIR . '/' . sha1($bytes) . '.' . $type;
        $this->locked(function () use ($ext, $rel, $bytes, $parts): void {
            $target = $this->mediaRoot() . '/' . $rel;
            $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
            // temp name in the same folder + rename = readers never see a half-written file
            if (@file_put_contents($tmp, $bytes) !== strlen($bytes) || !@chmod($tmp, 0664) || !@rename($tmp, $target)) {
                @unlink($tmp);
                throw new LocalizedException(__('The icon could not be stored.'));
            }
            $old = $this->paths()[$ext] ?? null;
            $data = ['extension' => $ext, 'path' => $rel, 'use_image' => 1];
            $parts && $data += ['remix' => $parts[0], 'color' => $parts[1], 'svg' => $parts[2]];
            $this->resource->getConnection()->insertOnDuplicate($this->table(), $data, array_diff(array_keys($data), ['extension']));
            $this->rows = null;
            $old !== null && $old !== $rel && $this->dropFile($old);
        });
    }

    public function delete(string $ext): void
    {
        $ext = self::normalize($ext);
        $this->locked(function () use ($ext): void {
            if (!isset($this->rows()[$ext])) {
                throw new LocalizedException(__('No icon exists for this extension.'));
            }
            $old = $this->paths()[$ext] ?? null;
            $this->resource->getConnection()->delete($this->table(), ['extension = ?' => $ext]);
            $this->rows = null;
            $old !== null && $this->dropFile($old);
        });
    }

    /** Serializes file + row work between requests (named MySQL lock, released even on error). */
    private function locked(callable $work): void
    {
        $db = $this->resource->getConnection();
        if ((int)$db->fetchOne('SELECT GET_LOCK(?, 10)', ['smcatt_icons']) !== 1) {
            throw new LocalizedException(__('The icons are being changed by someone else. Try again.'));
        }
        $this->rows = null; // fresh read inside the lock
        try {
            $work();
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', ['smcatt_icons']);
        }
    }

    /** Decodes and encodes through GD, dropping metadata and any trailing payload; the validated original if GD lacks the function. */
    private function reencode(string $path, string $type): string
    {
        $fn = ['png' => 'png', 'jpg' => 'jpeg', 'webp' => 'webp'][$type];
        if (!function_exists('imagecreatefrom' . $fn) || !function_exists('image' . $fn)) {
            return (string)file_get_contents($path);
        }
        $im = @('imagecreatefrom' . $fn)($path);
        if (!$im) {
            throw new LocalizedException(__('The icon must be a PNG, JPG or WebP image.'));
        }
        if ($fn !== 'jpeg') {
            imagepalettetotruecolor($im);
            imagealphablending($im, false);
            imagesavealpha($im, true);
        }
        ob_start();
        $ok = $fn === 'png' ? imagepng($im, null, 9) : ('image' . $fn)($im, null, 90);
        $bytes = (string)ob_get_clean();
        imagedestroy($im);
        if (!$ok || $bytes === '') {
            throw new LocalizedException(__('The icon could not be stored.'));
        }

        return $bytes;
    }

    /** Only files directly inside the icons folder are ever read or removed. */
    private static function safe(string $rel): bool
    {
        return str_starts_with($rel, self::DIR . '/') && !str_contains($rel, '..');
    }

    /** @return string the real extension (png, jpg, webp); throws with the reason */
    private function check(string $path): string
    {
        $size = is_file($path) ? (int)filesize($path) : 0;
        if ($size <= 0) {
            throw new LocalizedException(__('The file is missing or empty.'));
        }
        if ($size > self::MAX_BYTES) {
            throw new LocalizedException(__('The icon is larger than %1 KB.', self::MAX_BYTES / 1024));
        }
        $info = @getimagesize($path);
        $type = $info ? (self::TYPES[$info[2]] ?? null) : null;
        // magic bytes (finfo) and the image parser must agree; svg, gif, php renamed to png and the rest fail here
        if (!$type || strtolower((string)(new \finfo(FILEINFO_MIME_TYPE))->file($path)) !== $type[1]) {
            throw new LocalizedException(__('The icon must be a PNG, JPG or WebP image.'));
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw new LocalizedException(__('The icon must be at most %1 x %1 pixels.', self::MAX_SIDE));
        }

        return $type[0];
    }

    /** @return array<string, string> extension => stored image path, for the rows that have one */
    private function paths(): array
    {
        return array_filter(array_map(static fn(array $r) => $r['path'], $this->rows()), static fn($p) => $p !== null);
    }

    /** @return array<string, array{path: ?string, remix: ?string, color: ?string, svg: ?string, use_image: bool}> */
    private function rows(): array
    {
        if ($this->rows === null) {
            $this->rows = [];
            $db = $this->resource->getConnection();
            foreach ($db->fetchAll($db->select()->from($this->table(), ['extension', 'path', 'remix', 'color', 'svg', 'use_image'])->order('extension')) as $r) {
                // a stored path is trusted only inside the icons folder; a stored color and name only in their exact shape
                $this->rows[(string)$r['extension']] = [
                    'path' => $r['path'] !== null && self::safe((string)$r['path']) ? (string)$r['path'] : null,
                    'remix' => $r['remix'] !== null && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', (string)$r['remix']) ? (string)$r['remix'] : null,
                    'color' => $r['color'] !== null && preg_match(IconDefaults::COLOR, (string)$r['color']) ? (string)$r['color'] : null,
                    'svg' => $r['svg'] !== null ? (string)$r['svg'] : null,
                    'use_image' => (bool)(int)$r['use_image'],
                ];
            }
        }

        return $this->rows;
    }

    /** The shared file goes only when no extension uses it any more (same image content = same name). */
    private function dropFile(string $rel): void
    {
        $db = $this->resource->getConnection();
        if (self::safe($rel) && !(int)$db->fetchOne($db->select()->from($this->table(), 'COUNT(*)')->where('path = ?', $rel))) {
            @unlink($this->mediaRoot() . '/' . $rel);
        }
    }

    private function mediaRoot(): string
    {
        return $this->directoryList->getPath(DirectoryList::MEDIA);
    }

    private function table(): string
    {
        return $this->resource->getTableName('smcstylus_attachment_icon');
    }
}
