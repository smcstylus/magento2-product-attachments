<?php
/**
 * SMCstylus_ProductAttachments – CSV / ZIP export.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Transfer;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\SectionRepository;
use SMCstylus\ProductAttachments\Model\Storage;

/**
 * Columns: file_code,type,file,url,mode,section,active,groups,skus,label,filename,visible and the same three with
 * [store_code] for each store view that has its own value. Lists use "|"; a SKU linked for one store view only is
 * "SKU@store_code", a SKU with a position is "SKU#position" (both: "SKU@store_code#position").
 */
class Exporter
{
    public const FIXED = ['file_code', 'type', 'file', 'url', 'mode', 'section', 'active', 'groups', 'skus'];
    public const PER_STORE = ['label', 'filename', 'visible'];

    public function __construct(
        private readonly AttachmentRepository $repository,
        private readonly SectionRepository $sections,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly Storage $storage,
        private readonly DirectoryList $dirs
    ) {
    }

    /** Spreadsheet formula guard: a cell that starts with = + - @ tab or CR gets a leading apostrophe. */
    public static function safe(string $v): string
    {
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    }

    /** Undoes safe() on import. */
    public static function unsafe(string $v): string
    {
        return strlen($v) > 1 && $v[0] === "'" && strpbrk($v[1], "=+-@\t\r") !== false ? substr($v, 1) : $v;
    }

    /** Name of the file inside files/ for an attachment: `<id>-<code>.<ext>`, so two codes can never collide after sanitizing. */
    public static function entryName(int $id, string $code, string $ext): string
    {
        return $id . '-' . trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '_', $code), '.') . '.' . $ext;
    }

    /**
     * @param int[]|null $ids null = every attachment
     * @return array{value: string, name: string} file under var/ (removed after sending) and the download name
     * @throws LocalizedException
     */
    public function export(?array $ids, bool $withFiles): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('smcstylus_attachment'), 'attachment_id')->order('attachment_id');
        if ($ids !== null) {
            if (!$ids) {
                throw new LocalizedException(__('Nothing to export.'));
            }
            $select->where('attachment_id IN (?)', array_map('intval', $ids));
        }
        $items = array_map(fn($id) => $this->repository->get((int)$id), $db->fetchCol($select));
        $dir = $this->tempDir();
        $stamp = date('Ymd-His');
        $base = "$dir/export-" . bin2hex(random_bytes(12));
        $csv = "$base.csv";
        $zipPath = "$base.zip";
        $ok = false;
        try {
            $entries = $this->writeCsv($csv, $items, $withFiles);
            if (!$withFiles) {
                $ok = true;

                return ['value' => 'smcstylus/export/' . basename($csv), 'name' => "attachments-$stamp.csv"];
            }
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::EXCL) !== true) {
                throw new LocalizedException(__('The export ZIP cannot be created.'));
            }
            $zip->addFile($csv, "attachments-$stamp.csv") || throw new LocalizedException(__('The export ZIP cannot be created.'));
            $n = 1;
            foreach ($entries as $entry => $src) {
                $zip->addFile($src, "files/$entry") || throw new LocalizedException(__('The export ZIP cannot be created.'));
                if (++$n % 300 === 0) {
                    // ZipArchive keeps every added file open until close()
                    if (!$zip->close() || $zip->open($zipPath) !== true) {
                        throw new LocalizedException(__('The export ZIP cannot be created.'));
                    }
                }
            }
            if (!$zip->close()) {
                throw new LocalizedException(__('The export ZIP cannot be created.'));
            }
            $ok = true;

            return ['value' => 'smcstylus/export/' . basename($zipPath), 'name' => "attachments-$stamp.zip"];
        } finally {
            // the CSV is inside the ZIP (or is the result itself); on any failure nothing stays behind
            if (!$ok) {
                @unlink($zipPath);
            }
            if (!$ok || $withFiles) {
                @unlink($csv);
            }
        }
    }

    /** @return array<string, string> entry name => absolute source path of the files that go into the ZIP */
    private function writeCsv(string $path, array $items, bool $withFiles): array
    {
        $db = $this->resource->getConnection();
        $codes = [];
        foreach ($this->stores->getStores(true) as $store) {
            $codes[(int)$store->getId()] = (string)$store->getCode();
        }
        $storeIds = [];
        $pids = [];
        foreach ($items as $a) {
            foreach (array_keys($a->getStoreValues()) as $sid) {
                $sid > 0 && isset($codes[$sid]) && $storeIds[$sid] = $sid;
            }
            $pids = array_merge($pids, array_keys($a->getProductPositions()));
        }
        ksort($storeIds);
        $skus = $pids ? $db->fetchPairs($db->select()->from($this->resource->getTableName('catalog_product_entity'), ['entity_id', 'sku'])
            ->where('entity_id IN (?)', array_unique($pids))) : [];
        $groups = $db->fetchPairs($db->select()->from($this->resource->getTableName('customer_group'), ['customer_group_id', 'customer_group_code']));
        $sections = [];
        foreach ($this->sections->getList() as $s) {
            $sections[$s['id']] = $s['code'];
        }
        $header = self::FIXED;
        foreach (array_merge([0], $storeIds) as $sid) {
            foreach (self::PER_STORE as $f) {
                $header[] = $sid ? "{$f}[{$codes[$sid]}]" : $f;
            }
        }
        $fh = @fopen($path, 'xb');
        if (!$fh) {
            throw new LocalizedException(__('The export file cannot be created.'));
        }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $header, ',', '"', '');
        $entries = [];
        foreach ($items as $a) {
            $file = '';
            if ($a->getType() === 'file') {
                $file = self::entryName((int)$a->getId(), $a->getCode(), $a->getExt());
                if ($withFiles) {
                    try {
                        fclose($this->storage->open($a));
                        $entries[$file] = $this->storage->root() . '/' . $a->getPath();
                    } catch (\Throwable $e) {
                        // a missing stored file is exported as a row without a file, so an import never touches it
                        $file = '';
                    }
                }
            }
            $products = [];
            foreach ($a->getProductLinks() as $pid => $byStore) {
                foreach ($byStore as $sid => $pos) {
                    if (isset($skus[$pid]) && ($sid === 0 || isset($codes[$sid]))) {
                        $products[] = $skus[$pid] . ($sid ? '@' . $codes[$sid] : '') . ($pos ? '#' . $pos : '');
                    }
                }
            }
            $row = [
                $a->getCode(), $a->getType(), $file, $a->getType() === 'link' ? $a->getPath() : '', $a->getMode(),
                $a->getSectionId() ? ($sections[$a->getSectionId()] ?? '') : '', $a->isActive() ? '1' : '0',
                implode('|', array_map(fn($g) => $groups[$g] ?? (string)$g, $a->getGroupIds())), implode('|', $products),
            ];
            foreach (array_merge([0], $storeIds) as $sid) {
                $v = $a->getStoreValues()[$sid] ?? [];
                $row[] = (string)($v['label'] ?? '');
                $row[] = (string)($v['filename'] ?? '');
                $row[] = ($v['is_visible'] ?? null) === null ? '' : ($v['is_visible'] ? '1' : '0');
            }
            fputcsv($fh, array_map(fn($c) => self::safe((string)$c), $row), ',', '"', '');
        }
        fclose($fh);

        return $entries;
    }

    /** Leftovers of an interrupted download: only files this class creates (export-*), older than a day. */
    public function purgeOld(): void
    {
        $dir = $this->dirs->getPath(DirectoryList::VAR_DIR) . '/smcstylus/export';
        foreach (glob($dir . '/export-*') ?: [] as $old) {
            is_file($old) && filemtime($old) < time() - 86400 && @unlink($old);
        }
    }

    private function tempDir(): string
    {
        $dir = $this->dirs->getPath(DirectoryList::VAR_DIR) . '/smcstylus/export';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new LocalizedException(__('The export folder cannot be created.'));
        }
        $this->purgeOld();

        return $dir;
    }
}
