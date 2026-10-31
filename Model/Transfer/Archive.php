<?php
/**
 * SMCstylus_ProductAttachments – Safe reader for an import ZIP.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Transfer;

use Magento\Framework\Exception\LocalizedException;

/**
 * Lists the entries of a ZIP and extracts single files. Entry names are normalized; `..`, absolute paths, drive
 * letters, backslashes, control characters and symlinks are refused (never extracted, reported as warnings).
 * Only files under `files/` can be extracted, and only one at a time, with a size cap.
 */
class Archive
{
    public const MAX_ENTRIES = 500;
    public const MAX_RATIO = 100;

    /** @var array<string, int> name under files/ => entry index */
    private array $files = [];
    /** @var string[] */
    private array $warnings = [];
    private ?int $csvIndex = null;
    private \ZipArchive $zip;
    private int $extracted = 0;

    /**
     * @param int $maxBytes size limit of one file; the whole archive may expand to ten times that
     * @throws LocalizedException
     */
    public function __construct(string $path, private readonly int $maxBytes)
    {
        if ((int)filesize($path) > $this->maxBytes * 10) {
            throw new LocalizedException(__('The ZIP is larger than %1 MB.', $this->maxBytes * 10 / 1048576));
        }
        $this->zip = new \ZipArchive();
        if ($this->zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new LocalizedException(__('The ZIP file cannot be read.'));
        }
        try {
            $this->scan();
        } catch (\Throwable $e) {
            $this->zip->close();
            throw $e;
        }
    }

    /** @throws LocalizedException */
    private function scan(): void
    {
        if ($this->zip->numFiles > self::MAX_ENTRIES) {
            throw new LocalizedException(__('The ZIP has more than %1 entries.', self::MAX_ENTRIES));
        }
        // zip bomb pre-check from the headers (the streaming counters in copy() do not trust them either)
        $sum = 0;
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $st = $this->zip->statIndex($i);
            if (!$st) {
                continue;
            }
            $sum += (int)$st['size'];
            if ((int)$st['size'] > 1048576 && (int)$st['comp_size'] > 0 && $st['size'] / $st['comp_size'] > self::MAX_RATIO) {
                throw new LocalizedException(__('The ZIP is refused: an entry is compressed more than %1 times.', self::MAX_RATIO));
            }
        }
        if ($sum > $this->maxBytes * 10) {
            throw new LocalizedException(__('The ZIP expands to more than %1 MB.', $this->maxBytes * 10 / 1048576));
        }
        $csv = [];
        $names = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $raw = (string)$this->zip->getNameIndex($i);
            if (isset($names[$raw])) {
                throw new LocalizedException(__('The ZIP has two entries with the same name.'));
            }
            $names[$raw] = true;
            if ($raw === '' || str_ends_with($raw, '/')) {
                continue;
            }
            $name = self::normalize($raw);
            if ($name === null || $this->isSymlink($i)) {
                $this->warnings[] = (string)__('ZIP entry skipped (unsafe path): %1', mb_substr(preg_replace('/[\x00-\x1f\x7f]/', '?', $raw), 0, 120));
                continue;
            }
            if (str_starts_with($name, 'files/')) {
                $key = substr($name, 6);
                if (isset($this->files[$key])) {
                    $this->warnings[] = (string)__('ZIP entry skipped (duplicate name): %1', $name);
                    continue;
                }
                $this->files[$key] = $i;
            } elseif (!str_contains($name, '/') && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'csv') {
                $csv[] = $i;
            }
        }
        if (count($csv) !== 1) {
            throw new LocalizedException(__('The ZIP must contain exactly one CSV file at its top level.'));
        }
        $this->csvIndex = $csv[0];
    }

    /**
     * Normalized entry name, or null when it must be refused. Used for the `file` column of the CSV too.
     */
    public static function normalize(string $name): ?string
    {
        if ($name === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $name) || $name[0] === '/' || preg_match('#^[A-Za-z]:#', $name)) {
            return null;
        }
        $out = [];
        foreach (explode('/', $name) as $part) {
            if ($part === '..') {
                return null;
            }
            if ($part !== '' && $part !== '.') {
                $out[] = $part;
            }
        }

        return $out ? implode('/', $out) : null;
    }

    /** @return string[] */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function has(string $name): bool
    {
        return isset($this->files[$name]);
    }

    /** @throws LocalizedException */
    public function extractCsv(string $dest): void
    {
        $this->copy((int)$this->csvIndex, $dest, 20 * 1048576);
    }

    /** @throws LocalizedException the entry is missing or larger than the limit */
    public function extract(string $name, string $dest): void
    {
        if (!isset($this->files[$name])) {
            throw new LocalizedException(__('The file "%1" is not in the ZIP (under files/).', $name));
        }
        $this->copy($this->files[$name], $dest, $this->maxBytes);
    }

    public function close(): void
    {
        $this->zip->close();
    }

    private function isSymlink(int $i): bool
    {
        $opsys = 0;
        $attr = 0;

        return $this->zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX
            && (($attr >> 16) & 0170000) === 0120000;
    }

    /** Streams the entry to $dest, never trusting the size stored in the ZIP header. */
    private function copy(int $index, string $dest, int $limit): void
    {
        $expected = (int)($this->zip->statIndex($index)['size'] ?? 0);
        // getStreamIndex() exists from PHP 8.2; on 8.1 the name is unique because scan() refuses duplicate entry names
        $in = method_exists($this->zip, 'getStreamIndex') ? $this->zip->getStreamIndex($index) : $this->zip->getStream((string)$this->zip->getNameIndex($index));
        $out = $in ? @fopen($dest, 'xb') : false;
        if (!$in || !$out) {
            throw new LocalizedException(__('The ZIP entry cannot be read.'));
        }
        $total = 0;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk === '' || $chunk === false) {
                    break;
                }
                $total += strlen($chunk);
                $this->extracted += strlen($chunk);
                if ($total > $limit || $this->extracted > $this->maxBytes * 10) {
                    throw new LocalizedException(__('The ZIP entry is too large.'));
                }
                if (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new LocalizedException(__('The ZIP entry cannot be written (disk full?).'));
                }
            }
            if ($total < $expected) {
                throw new LocalizedException(__('The ZIP entry is damaged (shorter than its header says).'));
            }
        } catch (\Throwable $e) {
            fclose($out);
            fclose($in);
            @unlink($dest);
            throw $e;
        }
        fclose($out);
        fclose($in);
        @chmod($dest, 0600);
    }
}
