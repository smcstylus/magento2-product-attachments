<?php
/**
 * SMCstylus_ProductAttachments – Admin form saver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductAttachments\Model\Upload\Handler;

/**
 * Turns the admin form post into a saved attachment. Files go in through Handler::store and are removed again
 * when the row cannot be saved, so a failed save leaves no orphan file.
 */
class FileSaver
{
    public function __construct(
        private readonly AttachmentRepository $repository,
        private readonly AttachmentFactory $factory,
        private readonly Handler $handler,
        private readonly Storage $storage,
        private readonly ResourceConnection $resource,
    ) {
    }

    /**
     * @param array $post form fields
     * @param array|null $upload $_FILES['file'] (new file), $_FILES['replace'] (edit)
     * @return array{attachment: Attachment, unknown_skus: string[]}
     * @throws LocalizedException
     */
    public function save(array $post, ?array $upload, int $id = 0): array
    {
        $a = $id ? $this->repository->get($id) : $this->factory->create();
        $hasUpload = $upload !== null && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $str = static fn($v): string => is_string($v) ? $v : '';
        $stores = $this->stores($post);
        // checks that need no stored file come first
        $this->checkLengths($stores);
        $unknown = [];
        $products = $this->products($post, $unknown);
        $this->checkProducts($products);
        $stored = null;
        try {
            if (!$id) {
                if ($str($post['type'] ?? 'file') === 'link') {
                    $url = trim($str($post['url'] ?? ''));
                    $a->addData(['type' => 'link', 'path' => $url, 'token' => '', 'mime' => '', 'size' => 0, 'sha256' => '']);
                    $default = $this->linkLabel($url);
                } else {
                    $stored = $this->handler->store($upload ?? []);
                    $a->addData($stored + ['type' => 'file']);
                    $default = $this->cleanLabel(pathinfo($str($upload['name'] ?? ''), PATHINFO_FILENAME));
                }
                if (trim((string)($stores[0]['label'] ?? '')) === '' && $default !== '') {
                    $stores[0]['label'] = $default;
                }
            } elseif ($hasUpload && $a->getType() === 'file') {
                $stored = $this->handler->store($upload);
            } elseif ($a->getType() === 'link') {
                $a->setData('path', trim($str($post['url'] ?? $a->getPath())));
            }
            $a->addData([
                'mode' => $str($post['mode'] ?? 'download') ?: 'download',
                'section_id' => $this->section($post['section_id'] ?? null),
                'is_active' => empty($post['is_active']) ? 0 : 1,
                'needs_review' => empty($post['needs_review']) ? 0 : 1,
            ]);
            $saved = $this->repository->save($a, $stores, array_map('intval', (array)($post['groups'] ?? [])), $products);
        } catch (\Throwable $e) {
            // a file stored for this request has no row to belong to
            if ($stored !== null) {
                $this->storage->delete($stored['token'], $stored['ext']);
            }
            throw $e instanceof LocalizedException ? $e : new LocalizedException(__('The file could not be saved.'), $e);
        }
        if ($id && $stored !== null) {
            try {
                $saved = $this->repository->replaceFile($id, $stored);
            } catch (\Throwable $e) {
                $msg = $e instanceof LocalizedException ? $e->getMessage() : (string)__('The file could not be saved.');
                throw new LocalizedException(__('The other changes were saved, but the file was not replaced: %1', $msg), $e);
            }
        }

        return ['attachment' => $saved, 'unknown_skus' => $unknown];
    }

    /** Original file name without extension: trimmed, control characters removed, at most 255 characters. */
    private function cleanLabel(string $name): string
    {
        return trim(mb_substr(trim((string)preg_replace('/[\x00-\x1f\x7f]+/u', '', $name)), 0, 255));
    }

    /** Host plus the last path segment of the address, e.g. "example.com/manual.pdf". */
    private function linkLabel(string $url): string
    {
        $p = parse_url($url);
        $host = (string)($p['host'] ?? '');
        $base = basename(rawurldecode((string)($p['path'] ?? '')));

        return $this->cleanLabel($host . ($base !== '' && $base !== '.' && $base !== '/' ? '/' . $base : ''));
    }

    private function checkLengths(array $stores): void
    {
        foreach ($stores as $v) {
            foreach (['label', 'filename'] as $f) {
                if (mb_strlen((string)($v[$f] ?? '')) > 255) {
                    throw new LocalizedException($f === 'label' ? __('The label can have at most 255 characters.') : __('The download name can have at most 255 characters.'));
                }
            }
        }
    }

    /** @param array<int, array<int, int>> $products product id => store id => position */
    private function checkProducts(array $products): void
    {
        if (!$products) {
            return;
        }
        $db = $this->resource->getConnection();
        $found = array_map('intval', $db->fetchCol($db->select()->from($this->resource->getTableName('catalog_product_entity'), ['entity_id'])->where('entity_id IN (?)', array_keys($products))));
        if ($missing = array_diff(array_keys($products), $found)) {
            throw new LocalizedException(__('These product IDs do not exist: %1', implode(', ', $missing)));
        }
        $storeIds = array_unique(array_merge(...array_map('array_keys', array_values($products))));
        $known = array_map('intval', $db->fetchCol($db->select()->from($this->resource->getTableName('store'), ['store_id'])));
        if ($missing = array_diff($storeIds, $known)) {
            throw new LocalizedException(__('These store view IDs do not exist: %1', implode(', ', $missing)));
        }
    }

    /** @return array<int, array> store id => label/filename/is_visible, null = use default */
    private function stores(array $post): array
    {
        $out = [];
        foreach ((array)($post['stores'] ?? []) as $storeId => $v) {
            $v = (array)$v;
            $storeId = (int)$storeId;
            $def = fn(string $f) => $storeId > 0 && !empty($v['default_' . $f]);
            $out[$storeId] = [
                'label' => $def('label') ? null : (is_string($v['label'] ?? null) ? $v['label'] : null),
                'filename' => $def('filename') ? null : (is_string($v['filename'] ?? null) ? $v['filename'] : null),
                'is_visible' => $def('is_visible') ? null : (is_string($v['is_visible'] ?? null) ? $v['is_visible'] : null),
            ];
        }

        return $out;
    }

    /** Picker rows (product id => store id => position) plus the pasted SKU list (all store views). @return array<int, array<int, int>> */
    private function products(array $post, array &$unknown): array
    {
        $out = AttachmentRepository::links(array_map(
            static fn($v) => is_array($v) ? array_map('intval', $v) : (int)$v, (array)($post['products'] ?? [])));
        $skus = preg_split('/[\s,;]+/', (is_string($post['sku_list'] ?? null) ? $post['sku_list'] : ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $found = $this->repository->productIdsBySku($skus);
        foreach ($found['ids'] as $pid) {
            $out[$pid] ??= [0 => 0];
        }
        $unknown = $found['unknown'];

        return $out;
    }

    private function section($v): ?int
    {
        $v = (int)$v;
        $db = $this->resource->getConnection();

        return $v > 0 && $db->fetchOne('SELECT 1 FROM ' . $this->resource->getTableName('smcstylus_attachment_section') . ' WHERE section_id = ?', [$v]) ? $v : null;
    }
}
