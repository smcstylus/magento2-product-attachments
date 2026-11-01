<?php
/**
 * SMCstylus_ProductAttachments – Amasty importer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Import\Amasty;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Access;
use SMCstylus\ProductAttachments\Model\AttachmentFactory;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\Download\Aggregator;
use SMCstylus\ProductAttachments\Model\PageCleaner;
use SMCstylus\ProductAttachments\Model\Storage;
use SMCstylus\ProductAttachments\Model\Token;
use SMCstylus\ProductAttachments\Model\Upload\Handler;
use SMCstylus\ProductAttachments\Model\Upload\Validator;

/**
 * Copies the Amasty attachments into the module. Amasty tables and files are only ever read.
 * Idempotent by (source = amasty, source_id = file_id): a file imported before is left as it is.
 */
class Importer
{
    public const SOURCE = 'amasty';
    public const LOCK = 'smcatt_import_amasty';
    /** written to by the live shop while we run: only its row count and highest id are compared, never its checksum */
    private const LIVE_TABLE = 'amasty_file_report';
    private const CHUNK = 500;

    public function __construct(
        private readonly Reader $reader,
        private readonly ResourceConnection $resource,
        private readonly DirectoryList $directoryList,
        private readonly Handler $handler,
        private readonly Validator $validator,
        private readonly Storage $storage,
        private readonly Token $token,
        private readonly AttachmentFactory $factory,
        private readonly AttachmentRepository $repository,
        private readonly PageCleaner $pages,
        private readonly LoggerManager $loggers,
        private readonly LockManagerInterface $locks,
        private readonly Aggregator $aggregator
    ) {
    }

    /** attachments of this module already imported from Amasty */
    public function importedCount(): int
    {
        return (int)$this->resource->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->resource->getTableName('smcstylus_attachment')
            . ' WHERE source = ?', [self::SOURCE]);
    }

    /**
     * Imports made before 1.4.0 folded the Amasty link store views into the file visibility. This puts the links of every
     * imported file Amasty still has back on their Amasty store views (with the Amasty positions) and the visibility back
     * to Amasty's. Labels, download names, groups, state and statistics are left as they are. Amasty is only read.
     *
     * @return array{files: int, changed: int}
     */
    public function restoreLinkStores(bool $dryRun): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $n): string => $this->resource->getTableName($n);
        $imported = $this->reader->isAvailable() ? $db->fetchPairs($db->select()->from($t('smcstylus_attachment'), ['source_id', 'attachment_id'])
            ->where('source = ?', self::SOURCE)->where('source_id IN (?)', array_keys($this->reader->files()) ?: [0])) : [];
        if (!$imported) {
            return ['files' => 0, 'changed' => 0];
        }
        $stores = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $t('store') . ' WHERE store_id > 0'));
        $productIds = array_flip(array_map('intval', $db->fetchCol('SELECT entity_id FROM ' . $t('catalog_product_entity'))));
        $storeRows = $this->reader->storeRows();
        $groups = $this->reader->groups();
        $links = $this->linksByFile();
        $changed = [];
        $productsToClean = [];
        foreach ($imported as $fid => $aid) {
            $fid = (int)$fid;
            $aid = (int)$aid;
            $plan = $this->plan($fid, $storeRows[$fid] ?? [], $groups[$fid] ?? [], $links[$fid] ?? [], $stores, $productIds, new Report());
            $want = [];
            foreach ($plan['products'] as $pid => $byStore) {
                foreach ($byStore as $sid => $pos) {
                    $want[] = ['attachment_id' => $aid, 'product_id' => (int)$pid, 'store_id' => (int)$sid, 'position' => (int)$pos];
                }
            }
            $have = array_map(static fn($r) => array_map('intval', $r), $db->fetchAll($db->select()
                ->from($t('smcstylus_attachment_product'), ['attachment_id', 'product_id', 'store_id', 'position'])->where('attachment_id = ?', $aid)));
            $key = static fn(array $r) => $r['product_id'] . ':' . $r['store_id'] . ':' . $r['position'];
            $wantKeys = array_map($key, $want);
            $haveKeys = array_map($key, $have);
            sort($wantKeys);
            sort($haveKeys);
            $vis = [];
            foreach ($plan['stores'] as $sid => $v) {
                $vis[(int)$sid] = $v['is_visible'] === null ? null : (int)$v['is_visible'];
            }
            $haveVis = [];
            foreach ($db->fetchPairs($db->select()->from($t('smcstylus_attachment_store'), ['store_id', 'is_visible'])->where('attachment_id = ?', $aid)) as $sid => $v) {
                $haveVis[(int)$sid] = $v === null ? null : (int)$v;
            }
            $visChanged = false;
            foreach (array_unique(array_merge(array_keys($vis), array_keys($haveVis))) as $sid) {
                $visChanged = $visChanged || ($vis[$sid] ?? null) !== ($haveVis[$sid] ?? null);
            }
            if ($wantKeys === $haveKeys && !$visChanged) {
                continue;
            }
            $changed[] = $aid;
            $productsToClean = array_merge($productsToClean, array_column($want, 'product_id'), array_column($have, 'product_id'));
            if ($dryRun) {
                continue;
            }
            $db->beginTransaction();
            try {
                $db->delete($t('smcstylus_attachment_product'), ['attachment_id = ?' => $aid]);
                $want && $db->insertMultiple($t('smcstylus_attachment_product'), $want);
                foreach (array_unique(array_merge(array_keys($vis), array_keys($haveVis))) as $sid) {
                    $v = $vis[$sid] ?? null;
                    array_key_exists($sid, $haveVis)
                        ? $db->update($t('smcstylus_attachment_store'), ['is_visible' => $v], ['attachment_id = ?' => $aid, 'store_id = ?' => $sid])
                        : $db->insert($t('smcstylus_attachment_store'), ['attachment_id' => $aid, 'store_id' => $sid, 'is_visible' => $v]);
                }
                // a store row left with nothing of its own means "use the default"
                $db->delete($t('smcstylus_attachment_store'), ['attachment_id = ?' => $aid, 'store_id > 0',
                    'label IS NULL', 'filename IS NULL', 'is_visible IS NULL']);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        }
        if (!$dryRun && $changed) {
            $this->pages->clean(array_values(array_unique($productsToClean)), $changed);
        }

        return ['files' => count($imported), 'changed' => count($changed)];
    }

    /**
     * @param int[] $ids Amasty file ids; empty = all
     * @param bool $verify compare the Amasty tables and files before and after (reads every Amasty file twice)
     */
    public function run(bool $dryRun, array $ids = [], bool $verify = true): Report
    {
        if (!$this->locks->lock(self::LOCK, 0)) {
            throw new \RuntimeException('Another Amasty import is already running (lock ' . self::LOCK . ' is held). Try again when it has finished.');
        }
        try {
            return $this->doRun($dryRun, $ids, $verify);
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }

    private function doRun(bool $dryRun, array $ids, bool $verify): Report
    {
        $report = new Report();
        $report->dryRun = $dryRun;
        if (!$this->reader->isAvailable()) {
            $report->available = false;

            return $report;
        }
        $before = $verify ? $this->fingerprint() : null;
        $db = $this->resource->getConnection();
        $stores = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->resource->getTableName('store') . ' WHERE store_id > 0'));
        $productIds = array_flip(array_map('intval', $db->fetchCol('SELECT entity_id FROM ' . $this->resource->getTableName('catalog_product_entity'))));
        $files = $this->reader->files($ids);
        $storeRows = $this->reader->storeRows();
        $groups = $this->reader->groups();
        $links = $this->linksByFile();
        $report->count['files'] = count($files);
        $report->count['amasty_store_rows'] = array_sum(array_map(static fn($f) => count($storeRows[$f] ?? []), array_keys($files)));
        $cat = $this->reader->categoryLinks();
        $report->count['category_links_skipped'] = $cat['rows'] + $cat['products'];
        $products = $createdIds = $planned = [];

        foreach ($files as $fid => $file) {
            $existing = (int)$db->fetchOne('SELECT attachment_id FROM ' . $this->resource->getTableName('smcstylus_attachment')
                . ' WHERE source = ? AND source_id = ?', [self::SOURCE, $fid]);
            $plan = $this->plan($fid, $storeRows[$fid] ?? [], $groups[$fid] ?? [], $links[$fid] ?? [], $stores, $productIds, $report);
            $plan['review'] && $report->review[$fid] = $plan['review'];
            foreach ($plan['products'] as $pid => $pos) {
                $products[$pid] = true;
            }
            if ($existing) {
                $report->count['already']++;
                continue;
            }
            $report->count['store_rows'] += count($plan['stores']);
            try {
                $newId = $this->importFile($file, $plan, $dryRun, $report);
            } catch (\Throwable $e) {
                $report->failed[$fid] = $e->getMessage();
                $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Amasty file not imported: ' . $e->getMessage(), ['amasty_file_id' => $fid]);
                continue;
            }
            if ($newId === null) {
                isset($report->missing[$fid]) || $planned[] = $fid;   // dry run
                continue;
            }
            $createdIds[] = $newId;
        }
        $report->count['created'] = $dryRun ? count($files) - $report->count['already'] - count($report->missing) - count($report->failed) : count($createdIds);
        $report->count['products'] = count($products);
        $report->count['downloads_orphan'] = $this->reader->downloadCount() - $this->reader->downloadCount(array_keys($this->reader->files()));
        if ($dryRun) {
            $report->count['downloads'] = $planned ? $this->reader->downloadCount($planned) : 0;
        } else {
            // every run: the daily totals of all Amasty attachments are recounted from the raw rows (idempotent upsert),
            // so a run that stopped half way never leaves them short. only days that still have raw rows are written, today excluded (the nightly job owns it)
            $all = array_map('intval', $db->fetchCol('SELECT attachment_id FROM ' . $this->resource->getTableName('smcstylus_attachment')
                . ' WHERE source = ?' . ($ids ? ' AND source_id IN (' . implode(',', array_map('intval', $ids)) . ')' : ''), [self::SOURCE]));
            $this->rebuildDaily($all);
            $report->count['daily_rebuilt'] = count($all);
        }
        $this->downloadMismatches($ids, $report);
        if (!$dryRun && $createdIds) {
            $this->pages->cleanAll();
        }
        if ($before !== null) {
            $after = $this->fingerprint();
            $isLive = static fn(string $k): bool => str_starts_with($k, 'live:');
            $fixedB = array_diff_key($before, array_filter($before, $isLive, ARRAY_FILTER_USE_KEY));
            $fixedA = array_diff_key($after, array_filter($after, $isLive, ARRAY_FILTER_USE_KEY));
            $report->readOnly = $fixedB === $fixedA;
            foreach (array_keys(array_diff_assoc($fixedA, $fixedB) + array_diff_assoc($fixedB, $fixedA)) as $k) {
                $report->readOnlyDetail[] = 'changed: ' . $k;
            }
            // the report table is written by the live shop: it may grow, it must never shrink
            foreach (['live:count', 'live:maxid'] as $k) {
                if ((int)($after[$k] ?? 0) < (int)($before[$k] ?? 0)) {
                    $report->readOnly = false;
                    $report->readOnlyDetail[] = sprintf('decreased: %s (%s -> %s)', $k, $before[$k], $after[$k]);
                }
            }
            $report->readOnlyDetail[] = sprintf('fingerprint %s (%d tables + files; %s: %s rows, last id %s)', md5(json_encode($fixedA)), count($fixedA),
                self::LIVE_TABLE, $after['live:count'] ?? 0, $after['live:maxid'] ?? 0);
        }

        return $report;
    }

    /**
     * @return int|null new attachment id; null for a missing source or a dry run
     */
    private function importFile(array $file, array $plan, bool $dryRun, Report $report): ?int
    {
        $fid = (int)$file['file_id'];
        $isLink = (int)$file['attachment_type'] !== 0;
        $reasons = [];
        $stored = null;
        $source = '';
        if ($isLink) {
            $url = (string)$file['link'];
            if (!Access::isWebUrl($url)) {
                $reasons[] = 'link address is not a valid http(s) URL: ' . mb_substr($url, 0, 200);
                $report->invalid[$fid] = $reasons;
            }
        } else {
            $source = $this->mediaRoot() . '/amasty/amfile/attach/' . $file['filepath'] . '.' . $file['extension'];
            if (!is_file($source) || is_link($source)) {
                $report->missing[$fid] = $source;

                return null;
            }
            $name = $file['filepath'] . '.' . strtolower((string)$file['extension']);
            $reasons = $this->validator->validate($source, $name);
            if ((int)filesize($source) !== (int)$file['size']) {
                $reasons[] = sprintf('size differs from Amasty (%d on disk, %d recorded)', filesize($source), $file['size']);
            }
            if ($reasons) {
                $report->invalid[$fid] = $reasons;
            }
        }
        if ($dryRun) {
            return null;
        }

        $attachment = $this->factory->create();
        try {
            if ($isLink) {
                $attachment->setData(['type' => 'link', 'path' => substr((string)$file['link'], 0, 1024), 'mime' => '', 'ext' => '',
                    'allow_bad_link' => 1]);   // only honoured while inactive
            } else {
                $stored = $this->ingest($source, (string)$file['extension'], $name, (bool)$reasons);
                $attachment->setData(['type' => 'file', 'ext' => $stored['ext'], 'mime' => $stored['mime'], 'size' => $stored['size'],
                    'sha256' => $stored['sha256'], 'token' => $stored['token']]);
            }
            $attachment->addData(['mode' => 'download', 'is_active' => $reasons || $plan['review'] ? 0 : 1,
                'needs_review' => $reasons || $plan['review'] ? 1 : 0,
                'source' => self::SOURCE, 'source_id' => $fid]);
            $saved = $this->repository->save($attachment, $plan['stores'], $plan['groups'], $plan['products']);
        } catch (\Throwable $e) {
            $stored && $this->deleteQuietly($stored);
            throw $e;
        }
        $id = (int)$saved->getId();
        $db = $this->resource->getConnection();
        $db->beginTransaction();
        try {
            $db->update($this->resource->getTableName('smcstylus_attachment'),
                ['created_at' => $file['created_at'], 'updated_at' => new \Zend_Db_Expr('updated_at')], ['attachment_id = ?' => $id]);
            $n = $this->importDownloads($fid, $id, $plan['products']);
            $db->commit();
            $report->count['downloads'] += $n;
        } catch (\Throwable $e) {
            $db->rollBack();
            $this->repository->delete($id);   // rows cascade, the file goes too; a rerun imports it again
            throw $e;
        }

        return $id;
    }

    /** Validated copy through the upload handler, or the raw bytes (inactive, never served) when validation failed. */
    private function ingest(string $source, string $ext, string $name, bool $invalid): array
    {
        $sourceSha = hash_file('sha256', $source);
        $stored = null;
        try {
            if ($invalid) {
                $ext = strtolower($ext);
                $ext = isset(Validator::CANONICAL_MIME[$ext]) ? $ext : 'bin';
                $token = $this->token->generate();
                $rel = $this->storage->put($source, $token, $ext);
                $path = $this->storage->root() . '/' . $rel;
                $stored = ['path' => $rel, 'ext' => $ext, 'mime' => Validator::CANONICAL_MIME[$ext] ?? 'application/octet-stream',
                    'size' => (int)filesize($path), 'sha256' => (string)hash_file('sha256', $path), 'token' => $token];
            } else {
                $stored = $this->handler->storePath($source, $name);
            }
            if ($stored['sha256'] !== $sourceSha) {
                throw new \RuntimeException('checksum of the copy differs from the source');
            }
        } catch (\Throwable $e) {
            $stored && $this->deleteQuietly($stored);
            throw $e;
        }

        return $stored;
    }

    private function deleteQuietly(array $stored): void
    {
        try {
            $this->storage->delete($stored['token'], $stored['ext']);
        } catch (\Throwable $e) {
        }
    }

    /**
     * Store 0 = Amasty default values; a store gets a value only where it differs from store 0.
     * Product links keep their Amasty store view (0 = all store views), so a link saved only under a store is shown in
     * that store only, exactly as Amasty does.
     *
     * @return array{stores: array, groups: int[], products: array<int, array<int, int>>, review: string[]}
     */
    private function plan(int $fid, array $sr, array $groups, array $links, array $realStores, array $productIds, Report $report): array
    {
        $products = [];
        $dupes = 0;
        $single = count(array_unique(array_column($links, 'product_id'))) === 1;
        $review = [];
        foreach ($links as $l) {
            $pid = (int)$l['product_id'];
            $store = (int)$l['store_id'];
            if (!isset($productIds[$pid])) {
                $report->notes[] = sprintf('file %d: product %d does not exist, link skipped', $fid, $pid);
                continue;
            }
            if ($store !== 0 && !in_array($store, $realStores, true)) {
                $report->notes[] = sprintf('file %d product %d: store %d does not exist, link skipped', $fid, $pid, $store);
                continue;
            }
            if (isset($products[$pid][$store])) {
                $dupes++;
                if ((int)$l['position'] !== $products[$pid][$store]) {
                    $report->warnings[] = sprintf('file %d product %d: position %d of a repeated link row (store %d) dropped, %d kept',
                        $fid, $pid, (int)$l['position'], $store, $products[$pid][$store]);
                    $review[] = 'dropped link position';
                }
            } else {
                $products[$pid][$store] = (int)$l['position'];
            }
            foreach (['filename', 'label', 'is_visible'] as $o) {
                if ($l[$o] === null || $l[$o] === '') {
                    continue;
                }
                // a value set on the link only has a place in the module when the file belongs to one product
                if ($single && !isset($sr[$store][$o . '@link'])) {
                    $sr[$store][$o] = $l[$o];
                    $sr[$store][$o . '@link'] = true;
                    $report->notes[] = sprintf('file %d product %d: product level %s applied to store %d', $fid, $pid, $o, $store);
                } else {
                    $report->warnings[] = sprintf('file %d product %d: product level %s "%s" (store %d) dropped, the module has no per product values',
                        $fid, $pid, $o, $l[$o], $store);
                    $review[] = 'dropped product level ' . $o;
                }
            }
            if ($l['customer_groups'] !== null && $l['customer_groups'] !== '') {
                $report->notes[] = sprintf('file %d product %d: product level customer_groups ignored', $fid, $pid);
            }
        }

        $val = static function (int $store, string $field) use ($sr) {
            foreach ([$store, 0] as $s) {
                $v = isset($sr[$s][$field]) ? trim((string)$sr[$s][$field]) : '';
                if ($v !== '') {
                    return $v;
                }
            }

            return null;
        };
        $vis = static fn(int $store): bool => (bool)(($sr[$store]['is_visible'] ?? null) ?? ($sr[0]['is_visible'] ?? 1));

        $dupes && $report->dedupes[] = sprintf('file %d: %d repeated product link row(s) collapsed', $fid, $dupes);

        $default = $vis(0);
        $stores = [0 => ['label' => $val(0, 'label'), 'filename' => $val(0, 'filename'), 'is_visible' => $default]];
        foreach (array_keys($sr) as $s) {
            if ($s === 0) {
                continue;
            }
            if (!in_array($s, $realStores, true)) {
                $report->notes[] = sprintf('file %d: store %d does not exist, its values skipped', $fid, $s);
                continue;
            }
            $row = [
                'label' => $val($s, 'label') !== $stores[0]['label'] ? $val($s, 'label') : null,
                'filename' => $val($s, 'filename') !== $stores[0]['filename'] ? $val($s, 'filename') : null,
                'is_visible' => $vis($s) !== $default ? $vis($s) : null,
            ];
            if ($row['label'] !== null || $row['filename'] !== null || $row['is_visible'] !== null) {
                $stores[$s] = $row;
            }
        }
        $grp = array_unique($groups[0] ?? []);
        sort($grp);
        foreach ($groups as $s => $g) {
            if ($s !== 0 && array_unique($g) != $grp) {
                $report->notes[] = sprintf('file %d: customer groups of store %d differ from the default; the default set is used', $fid, $s);
            }
        }

        return ['stores' => $stores, 'groups' => $grp, 'products' => $products, 'review' => array_values(array_unique($review))];
    }

    /** @return array<int, array[]> file_id => link rows, store 0 first */
    private function linksByFile(): array
    {
        $out = [];
        foreach ($this->reader->productLinks() as $l) {
            $out[(int)$l['file_id']][] = $l;
        }

        return $out;
    }

    private function importDownloads(int $fid, int $id, array $linked): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_attachment_download');
        $n = 0;
        foreach (array_chunk($this->reader->downloads($fid), self::CHUNK) as $chunk) {
            $rows = [];
            foreach ($chunk as $r) {
                $pid = (int)$r['product_id'];
                $rows[] = [
                    'attachment_id' => $id,
                    'product_id' => isset($linked[$pid]) ? $pid : null,
                    'store_id' => (int)$r['store_id'],
                    'customer_group_id' => 0,
                    'customer_id' => (int)$r['customer_id'] > 0 ? (int)$r['customer_id'] : null,
                    'agent_class' => 'browser',
                    'created_at' => $r['downloaded_at'],
                ];
            }
            $db->insertMultiple($table, $rows);
            $n += count($rows);
        }

        return $n;
    }

    /** Download rows we hold per Amasty file against the Amasty report: a difference means a half done or older import. */
    private function downloadMismatches(array $ids, Report $report): void
    {
        $db = $this->resource->getConnection();
        $amasty = $this->reader->downloadCounts();
        $sql = 'SELECT a.source_id, COUNT(d.attachment_id) FROM ' . $this->resource->getTableName('smcstylus_attachment') . ' a LEFT JOIN '
            . $this->resource->getTableName('smcstylus_attachment_download') . ' d ON d.attachment_id = a.attachment_id WHERE a.source = ?'
            . ($ids ? ' AND a.source_id IN (' . implode(',', array_map('intval', $ids)) . ')' : '') . ' GROUP BY a.source_id';
        foreach ($db->fetchPairs($sql, [self::SOURCE]) as $fid => $ours) {
            $theirs = $amasty[(int)$fid] ?? 0;
            if ((int)$ours !== $theirs) {
                $report->mismatch[(int)$fid] = sprintf('Amasty has %d download rows, the module %d', $theirs, $ours);
            }
        }
    }

    /** @param int[] $attachmentIds recounted from the raw rows */
    private function rebuildDaily(array $attachmentIds): void
    {
        foreach (array_chunk($attachmentIds, 100) as $chunk) {
            $this->aggregator->aggregate(null, null, $chunk);
        }
    }

    /** @return array<string, string> table checksums and the sha256 of every file under pub/media/amasty/amfile */
    public function fingerprint(): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        foreach ($this->reader->tables() as $t) {
            if ($t === $this->resource->getTableName(self::LIVE_TABLE)) {
                $out['live:count'] = (string)$db->fetchOne("SELECT COUNT(*) FROM `$t`");
                $out['live:maxid'] = (string)$db->fetchOne("SELECT IFNULL(MAX(item_id), 0) FROM `$t`");
                continue;
            }
            $row = $db->fetchRow('CHECKSUM TABLE `' . $t . '`');
            $out['table:' . $t] = (string)end($row);
        }
        $root = $this->mediaRoot() . '/amasty/amfile';
        if (is_dir($root)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $out['file:' . substr($f->getPathname(), strlen($root) + 1)] = (string)hash_file('sha256', $f->getPathname());
                }
            }
        }
        ksort($out);

        return $out;
    }

    private function mediaRoot(): string
    {
        return $this->directoryList->getPath(DirectoryList::MEDIA);
    }
}
