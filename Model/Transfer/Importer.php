<?php
/**
 * SMCstylus_ProductAttachments – CSV / ZIP import: preview, then apply from the stored upload.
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
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Api\Data\AttachmentInterface;
use SMCstylus\ProductAttachments\Model\Access;
use SMCstylus\ProductAttachments\Model\AttachmentFactory;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\SectionRepository;
use SMCstylus\ProductAttachments\Model\Storage;
use SMCstylus\ProductAttachments\Model\Token;
use SMCstylus\ProductAttachments\Model\Upload\Handler;
use SMCstylus\ProductAttachments\Model\Upload\Validator;

/**
 * The upload is kept on the server (var/smcstylus/import/<token>/); the preview only reads it. Apply plans again from
 * that stored copy, so nothing the browser sends after the preview can change what is written.
 * Rows are matched by file_code. A bad file or a bad cell rejects only its own row.
 */
class Importer
{
    /** "SKU", "SKU@store_code", "SKU#position" or "SKU@store_code#position"; a token that is a whole SKU is tried first. */
    private const LINK = '/^(.+?)(?:@([A-Za-z0-9_]+))?(?:#(-?\d+))?$/';

    public const MAX_ROWS = 5000;
    public const MAX_CSV_BYTES = 20 * 1048576;
    public const MAX_COLUMNS = 200;
    public const MAX_RECORD_BYTES = 262144;

    public function __construct(
        private readonly AttachmentRepository $repository,
        private readonly AttachmentFactory $factory,
        private readonly Handler $handler,
        private readonly Validator $validator,
        private readonly Storage $storage,
        private readonly SectionRepository $sections,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly DirectoryList $dirs,
        private readonly LoggerManager $loggers
    ) {
    }

    /**
     * Keeps the uploaded file, plans, saves the preview. Writes nothing to the attachments.
     *
     * @param array $upload $_FILES entry
     * @return string token of the staged upload
     * @throws LocalizedException
     */
    public function stage(array $upload): string
    {
        $tmp = (string)($upload['tmp_name'] ?? '');
        if ((int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new LocalizedException(__('No file was uploaded, or the upload failed.'));
        }
        return $this->stageFile($tmp, (string)($upload['name'] ?? ''));
    }

    /**
     * Same as stage() for a file already on the server (the uploaded temp file is copied, not moved).
     *
     * @throws LocalizedException
     */
    public function stageFile(string $tmp, string $name): string
    {
        $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'zip'], true)) {
            throw new LocalizedException(__('Upload a .csv or a .zip file.'));
        }
        if ($ext === 'csv' && filesize($tmp) > self::MAX_CSV_BYTES) {
            throw new LocalizedException(__('The CSV is larger than %1 MB.', self::MAX_CSV_BYTES / 1048576));
        }
        $this->purgeOld();
        $token = bin2hex(random_bytes(16));
        $dir = $this->root() . '/' . $token;
        if (!@mkdir($dir, 0700, true) || !@copy($tmp, "$dir/upload.$ext")) {
            $this->remove($token);
            throw new LocalizedException(__('The upload could not be stored.'));
        }
        try {
            $plan = $this->plan($token, $ext);
            file_put_contents("$dir/preview.json", json_encode([
                'name' => mb_substr((string)preg_replace('/[\x00-\x1f\x7f]/', '', $name), 0, 120),
                'kind' => $ext,
                'notes' => $plan['notes'],
                'rows' => array_map(static fn(array $r) => array_diff_key($r, ['data' => 1]), $plan['rows']),
            ], JSON_THROW_ON_ERROR));
        } catch (\Throwable $e) {
            $this->remove($token);
            if (!$e instanceof LocalizedException) {
                $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('CSV import preview failed: ' . $e->getMessage());
            }
            throw $e instanceof LocalizedException ? $e : new LocalizedException(__('The file could not be read.'));
        }
        // the extracted files stay in work/ so that apply does not extract the ZIP a second time; discard, apply or the purge removes them

        return $token;
    }

    /** @return array{name: string, kind: string, notes: string[], rows: array}|null */
    public function preview(string $token): ?array
    {
        $file = $this->dir($token) . '/preview.json';
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Plans again from the stored upload and writes. Removes the stored upload when done.
     *
     * @return array{rows: array, notes: string[]} each row with action created/updated/skip/error
     * @throws LocalizedException
     */
    public function apply(string $token): array
    {
        $file = glob($this->dir($token) . '/upload.*');
        if (!$file) {
            throw new LocalizedException(__('The previewed upload is gone. Upload the file again.'));
        }
        try {
            $plan = $this->plan($token, pathinfo($file[0], PATHINFO_EXTENSION));
            foreach ($plan['rows'] as &$row) {
                if (in_array($row['action'], ['create', 'update'], true)) {
                    $row = $this->execute($row);
                }
                unset($row['data']);
            }
            unset($row);
        } finally {
            $this->remove($token);
        }

        return $plan;
    }

    public function discard(string $token): void
    {
        $this->remove($token);
    }

    /**
     * @return array{rows: array, notes: string[]}
     * @throws LocalizedException file-level problems (unreadable ZIP, bad header, ...)
     */
    private function plan(string $token, string $kind): array
    {
        $dir = $this->dir($token);
        $work = "$dir/work";
        $archive = null;
        $notes = [];
        try {
            $csv = "$dir/upload.csv";
            if ($kind === 'zip') {
                is_dir($work) || @mkdir($work, 0700);
                $archive = new Archive("$dir/upload.zip", $this->config->getMaxBytes());
                $csv = "$work/data.csv";
                is_file($csv) || $archive->extractCsv($csv);
                $notes = $archive->warnings();
            }
            [$header, $records] = $this->readCsv($csv);
            $cols = $this->columns($header);
            $lookups = $this->lookups($cols, $records);
            $rows = [];
            $seen = [];
            $files = [];
            foreach ($records as $i => $rec) {
                $rows[] = $this->planRow($rec, $i + 2, $cols, $lookups, $seen, $archive, $work, $files);
            }
        } finally {
            $archive?->close();
        }

        return ['rows' => $rows, 'notes' => $notes];
    }

    /** @return array{0: string[], 1: array<int, string[]>} */
    private function readCsv(string $path): array
    {
        $fh = fopen($path, 'rb');
        $head = (string)fgets($fh);
        if (!mb_check_encoding($head, 'UTF-8')) {
            throw new LocalizedException(__('The CSV must be UTF-8.'));
        }
        $head = preg_replace('/^\xEF\xBB\xBF/', '', $head);
        $delim = substr_count($head, ';') > substr_count($head, ',') ? ';' : ',';
        rewind($fh);
        if (fread($fh, 3) !== "\xEF\xBB\xBF") {
            rewind($fh);
        }
        $header = fgetcsv($fh, 0, $delim, '"', '');
        $records = [];
        while (($rec = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($rec === [null] || !array_filter($rec, static fn($c) => trim((string)$c) !== '')) {
                continue;
            }
            if (count($rec) > self::MAX_COLUMNS || strlen(implode('', array_map('strval', $rec))) > self::MAX_RECORD_BYTES) {
                fclose($fh);
                throw new LocalizedException(__('A CSV record has more than %1 columns or is longer than %2 KB.', self::MAX_COLUMNS, self::MAX_RECORD_BYTES / 1024));
            }
            foreach ($rec as $c) {
                if (!mb_check_encoding((string)$c, 'UTF-8')) {
                    fclose($fh);
                    throw new LocalizedException(__('The CSV must be UTF-8.'));
                }
            }
            if (count($records) >= self::MAX_ROWS) {
                fclose($fh);
                throw new LocalizedException(__('The CSV has more than %1 rows.', self::MAX_ROWS));
            }
            $records[] = $rec;
        }
        fclose($fh);
        if (!$header) {
            throw new LocalizedException(__('The CSV is empty.'));
        }
        if (count($header) > self::MAX_COLUMNS) {
            throw new LocalizedException(__('A CSV record has more than %1 columns or is longer than %2 KB.', self::MAX_COLUMNS, self::MAX_RECORD_BYTES / 1024));
        }

        return [$header, $records];
    }

    /**
     * @return array{fixed: array<string,int>, stores: array<int, array<string,int>>} column index by name; per store by field
     * @throws LocalizedException
     */
    private function columns(array $header): array
    {
        $codes = [];
        foreach ($this->stores->getStores(true) as $store) {
            $codes[strtolower((string)$store->getCode())] = (int)$store->getId();
        }
        $out = ['fixed' => [], 'stores' => []];
        foreach ($header as $i => $name) {
            $name = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$name)));
            if (in_array($name, Exporter::FIXED, true)) {
                $out['fixed'][$name] ??= $i;
                continue;
            }
            if (!preg_match('/^(label|filename|visible)(?:\[([a-z0-9_]+)\])?$/', $name, $m)) {
                throw new LocalizedException(__('Unknown column: %1', mb_substr($name, 0, 60)));
            }
            $sid = ($m[2] ?? '') === '' ? 0 : ($codes[$m[2]] ?? null);
            if ($sid === null) {
                throw new LocalizedException(__('Unknown store view code in column %1', mb_substr($name, 0, 60)));
            }
            $out['stores'][$sid][$m[1]] ??= $i;
        }
        if (!isset($out['fixed']['file_code'])) {
            throw new LocalizedException(__('The CSV needs a file_code column.'));
        }

        return $out;
    }

    /** One query per kind of reference, for the whole file. */
    private function lookups(array $cols, array $records): array
    {
        $db = $this->resource->getConnection();
        $groups = [];
        foreach ($db->fetchPairs($db->select()->from($this->resource->getTableName('customer_group'), ['customer_group_code', 'customer_group_id'])) as $c => $id) {
            $groups[strtolower((string)$c)] = (int)$id;
        }
        $sections = [];
        foreach ($this->sections->getList() as $s) {
            $sections[strtolower($s['code'])] = $s['id'];
        }
        $skus = [];
        if (isset($cols['fixed']['skus'])) {
            foreach ($records as $rec) {
                foreach ($this->split(Exporter::unsafe(trim((string)($rec[$cols['fixed']['skus']] ?? '')))) as $tok) {
                    $skus[] = $tok;
                    if (preg_match(self::LINK, $tok, $m)) {
                        $skus[] = $m[1];
                    }
                }
            }
        }
        $products = [];
        foreach (array_chunk(array_unique($skus), 1000) as $chunk) {
            foreach ($this->repository->productIdsBySku($chunk)['ids'] as $sku => $pid) {
                $products[strtolower((string)$sku)] = $pid;
            }
        }

        $stores = [];
        foreach ($this->stores->getStores() as $store) {
            $stores[strtolower((string)$store->getCode())] = (int)$store->getId();
        }

        return ['groups' => $groups, 'sections' => $sections, 'products' => $products, 'stores' => $stores];
    }

    /** @return string[] */
    private function split(string $cell): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $cell)), 'strlen'));
    }

    private function planRow(array $rec, int $line, array $cols, array $lk, array &$seen, ?Archive $archive, string $work, array &$files): array
    {
        $cell = static function (string $name) use ($rec, $cols): ?string {
            return isset($cols['fixed'][$name]) ? Exporter::unsafe(trim((string)($rec[$cols['fixed'][$name]] ?? ''))) : null;
        };
        $code = (string)$cell('file_code');
        $row = ['line' => $line, 'code' => mb_substr($code, 0, 64), 'action' => 'error', 'changes' => [], 'errors' => [], 'warnings' => []];
        $err = static function (string $m) use (&$row): void {
            $row['errors'][] = $m;
        };
        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $code)) {
            $err((string)__('file_code is empty or has characters other than letters, digits, ".", "_" and "-" (up to 64).'));
            return $row;
        }
        if (isset($seen[strtolower($code)])) {
            $err((string)__('The same file_code appears again (first in record %1).', $seen[strtolower($code)]));
            return $row;
        }
        $seen[strtolower($code)] = $line;
        $cur = $this->repository->getByCode($code);
        $d = ['code' => $code, 'id' => $cur ? (int)$cur->getId() : 0];

        $type = $cell('type');
        $type = $type ?: ($cur ? $cur->getType() : ((string)$cell('url') !== '' ? 'link' : 'file'));
        if (!in_array($type, AttachmentInterface::TYPES, true)) {
            $err((string)__('type must be "file" or "link".'));
        } elseif ($cur && $type !== $cur->getType()) {
            $err((string)__('The type of an existing attachment cannot change.'));
        }
        $d['type'] = $type;

        $mode = $cell('mode');
        if ($mode !== null && $mode !== '' && !in_array($mode, AttachmentInterface::MODES, true)) {
            $err((string)__('mode must be "download" or "inline".'));
        }
        $d['mode'] = $mode ?: ($cur ? $cur->getMode() : $this->config->getDefaultMode());
        $cur && $d['mode'] !== $cur->getMode() && $row['changes'][] = 'mode';

        $active = $cell('active');
        $flag = $active === null || $active === '' ? null : (['1' => true, 'yes' => true, 'true' => true, '0' => false, 'no' => false, 'false' => false][strtolower($active)] ?? 'bad');
        if ($flag === 'bad') {
            $err((string)__('active must be 1 or 0.'));
            $flag = null;
        }
        $d['active'] = $flag ?? ($cur ? $cur->isActive() : true);
        $cur && $d['active'] !== $cur->isActive() && $row['changes'][] = 'active';

        $section = $cell('section');
        $d['section_id'] = $cur ? $cur->getSectionId() : null;
        if ($section !== null) {
            $sid = $section === '' ? null : ($lk['sections'][strtolower($section)] ?? false);
            if ($sid === false) {
                $err((string)__('Unknown section: %1', mb_substr($section, 0, 60)));
            } else {
                $d['section_id'] = $sid;
            }
        }
        $cur && $d['section_id'] !== $cur->getSectionId() && $row['changes'][] = 'section';

        $d['groups'] = $cur ? $cur->getGroupIds() : [];
        if (($g = $cell('groups')) !== null) {
            $ids = [];
            foreach ($this->split($g) as $name) {
                isset($lk['groups'][strtolower($name)]) ? $ids[] = $lk['groups'][strtolower($name)] : $err((string)__('Unknown customer group: %1', mb_substr($name, 0, 60)));
            }
            sort($ids);
            $d['groups'] = array_values(array_unique($ids));
        }
        $cur && $d['groups'] !== $cur->getGroupIds() && $row['changes'][] = 'groups';

        $d['products'] = $cur ? $cur->getProductLinks() : [];
        if (($s = $cell('skus')) !== null) {
            $d['products'] = [];
            $unknown = [];
            foreach ($this->split($s) as $tok) {
                if (isset($lk['products'][strtolower($tok)])) {
                    $d['products'][$lk['products'][strtolower($tok)]][0] ??= 0;
                } elseif (preg_match(self::LINK, $tok, $m) && isset($lk['products'][strtolower($m[1])])
                    && (($m[2] ?? '') === '' || isset($lk['stores'][strtolower($m[2])]))) {
                    $sid = ($m[2] ?? '') === '' ? 0 : $lk['stores'][strtolower($m[2])];
                    $d['products'][$lk['products'][strtolower($m[1])]][$sid] = (int)($m[3] ?? 0);
                } else {
                    $unknown[] = $tok;
                    $row['warnings'][] = (string)__('Unknown SKU: %1', mb_substr($tok, 0, 80));
                }
            }
            if ($cur && $unknown) {
                // never replace a product list by a partial one: the links stay as they are, the other columns still apply
                $d['products'] = $cur->getProductLinks();
                $row['warnings'][] = (string)__('The product links of this attachment were left unchanged because of the unknown SKU(s).');
            }
            $norm = static function (array $links): array {
                ksort($links);
                foreach ($links as &$byStore) {
                    ksort($byStore);
                }

                return $links;
            };
            $before = $norm($cur ? $cur->getProductLinks() : []);
            $d['products'] = $norm($d['products']);
            $cur && $d['products'] !== $before && $row['changes'][] = 'skus';
        }

        $d['stores'] = $cur ? $cur->getStoreValues() : [];
        foreach ($cols['stores'] as $sid => $fields) {
            foreach ($fields as $f => $idx) {
                // labels and download names keep their spaces; only surrounding line breaks go
                $raw = Exporter::unsafe(trim((string)($rec[$idx] ?? ''), "\r\n"));
                $key = $f === 'visible' ? 'is_visible' : $f;
                if ($f === 'visible') {
                    if (!in_array($raw, ['', '0', '1'], true)) {
                        $err((string)__('visible must be 1, 0 or empty.'));
                        continue;
                    }
                    $val = $raw === '' ? null : $raw === '1';
                } else {
                    if (mb_strlen($raw) > 255) {
                        $err($f === 'label' ? (string)__('The label can have at most 255 characters.') : (string)__('The download name can have at most 255 characters.'));
                        continue;
                    }
                    $val = $raw === '' ? null : $raw;
                }
                if (($d['stores'][$sid][$key] ?? null) !== $val) {
                    $d['stores'][$sid][$key] = $val;
                    $cur && $row['changes'][] = $sid ? $f . '[' . $this->storeCode($sid) . ']' : $f;
                }
            }
        }
        if (!$cur && trim((string)($d['stores'][0]['label'] ?? '')) === '') {
            $d['stores'][0]['label'] = $code;
        }

        $d['replace'] = null;
        if ($type === 'link') {
            $url = $cell('url');
            $d['url'] = $url === null || $url === '' ? ($cur ? $cur->getPath() : '') : $url;
            if (!Access::isWebUrl($d['url'])) {
                $err((string)__('url must be an http(s) address.'));
            }
            $cur && $d['url'] !== $cur->getPath() && $row['changes'][] = 'url';
        } else {
            $this->planFile($cell('file'), $cur, $archive, $work, $files, $d, $row);
        }

        if ($row['errors']) {
            return $row;
        }
        $row['action'] = !$cur ? 'create' : ($row['changes'] ? 'update' : 'skip');
        $row['data'] = $d;

        return $row;
    }

    /** The `file` column: extract, validate and compare with the stored file. Problems go to $row['errors']. */
    private function planFile(?string $name, $cur, ?Archive $archive, string $work, array &$files, array &$d, array &$row): void
    {
        if ($cur && ($name === null || $name === '' || !$archive)) {
            return; // only a ZIP can bring a file for an existing attachment
        }
        if ($name === null || $name === '') {
            $row['errors'][] = (string)__('A new file attachment needs a file.');
            return;
        }
        if (!$archive) {
            $row['errors'][] = (string)__('A new file needs a ZIP upload (files/ folder), a CSV has no files.');
            return;
        }
        $norm = Archive::normalize($name);
        if ($norm === null) {
            $row['errors'][] = (string)__('The file path is not allowed.');
            return;
        }
        if (!isset($files[$norm])) {
            $path = $work . '/f_' . sha1($norm);
            try {
                is_file($path) || $archive->extract($norm, $path); // already extracted at preview
                $errors = $this->validator->validate($path, basename($norm));
                $files[$norm] = $errors ? ['error' => implode(' ', $errors)] : ['path' => $path, 'sha' => hash_file('sha256', $path)];
            } catch (LocalizedException $e) {
                $files[$norm] = ['error' => $e->getMessage()];
            }
        }
        if (isset($files[$norm]['error'])) {
            $row['errors'][] = (string)__('File "%1" rejected: %2', mb_substr($norm, 0, 80), $files[$norm]['error']);
            return;
        }
        if (!$cur || $files[$norm]['sha'] !== $cur->getSha256()) {
            $d['replace'] = ['path' => $files[$norm]['path'], 'name' => basename($norm)];
            $row['changes'][] = 'file';
        }
    }

    /** Writes one planned row. Returns it with action created/updated/error. */
    private function execute(array $row): array
    {
        $d = $row['data'];
        $stored = null;
        try {
            $a = $d['id'] ? $this->repository->get($d['id']) : $this->factory->create();
            if ($d['replace']) {
                $stored = $this->handler->storePath($d['replace']['path'], $d['replace']['name']);
            }
            if (!$d['id']) {
                $a->addData(['code' => $d['code'], 'type' => $d['type']] + ($d['type'] === 'link'
                    ? ['path' => $d['url'], 'token' => '', 'mime' => '', 'size' => 0, 'sha256' => '']
                    : (array)$stored));
            } elseif ($d['type'] === 'link') {
                $a->setData('path', $d['url']);
            }
            $a->addData(['mode' => $d['mode'], 'is_active' => $d['active'] ? 1 : 0, 'section_id' => $d['section_id']]);
            $stores = array_filter($d['stores'], static fn($v, $sid) => $sid === 0 || array_filter($v, static fn($x) => $x !== null), ARRAY_FILTER_USE_BOTH);
            try {
                $saved = $this->repository->save($a, $stores, $d['groups'], $d['products']);
            } catch (\Throwable $e) {
                $stored && $this->storage->delete($stored['token'], $stored['ext']);
                throw $e;
            }
            if ($stored && $d['id']) {
                try {
                    $this->repository->replaceFile((int)$saved->getId(), $stored);
                } catch (\Throwable $e) {
                    throw new LocalizedException(__('The other changes were saved, but the file was not replaced: %1', $e->getMessage()), $e);
                }
            }
            $row['action'] = $d['id'] ? 'updated' : 'created';
        } catch (\Throwable $e) {
            $row['action'] = 'error';
            if ($e instanceof LocalizedException) {
                $row['errors'][] = $e->getMessage();
            } else {
                $row['errors'][] = (string)__('The row could not be saved.');
                $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('CSV import row failed: ' . $e->getMessage(), ['code' => $d['code']]);
            }
        }

        return $row;
    }

    private function storeCode(int $sid): string
    {
        try {
            return (string)$this->stores->getStore($sid)->getCode();
        } catch (\Throwable $e) {
            return (string)$sid;
        }
    }

    private function root(): string
    {
        $root = $this->dirs->getPath(DirectoryList::VAR_DIR) . '/smcstylus/import';
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            throw new LocalizedException(__('The import folder cannot be created.'));
        }

        return $root;
    }

    private function dir(string $token): string
    {
        if (!Token::isValid($token)) {
            throw new LocalizedException(__('Invalid import token.'));
        }

        return $this->root() . '/' . $token;
    }

    private function remove(string $token): void
    {
        $this->removeTree($this->dir($token));
    }

    /** Stored uploads (with their extracted files) nobody applied for a day. */
    public function purgeOld(): void
    {
        foreach (glob($this->root() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
            Token::isValid(basename($d)) && filemtime($d) < time() - 86400 && $this->removeTree($d);
        }
    }

    /** Deletes a folder this class created under the import root; refuses anything else and never follows links. */
    private function removeTree(string $path): void
    {
        $root = realpath($this->root());
        $real = realpath($path);
        if ($real === false || $root === false || !str_starts_with($real, $root . '/') || is_link($path)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($real);
    }
}
