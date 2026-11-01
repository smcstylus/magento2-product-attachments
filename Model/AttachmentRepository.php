<?php
/**
 * SMCstylus_ProductAttachments – Attachment repository.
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
use Magento\Framework\Exception\NoSuchEntityException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Api\Data\AttachmentInterface;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment as AttachmentResource;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\CollectionFactory;

class AttachmentRepository
{
    private AttachmentFactory $factory;
    private AttachmentResource $resource;
    private CollectionFactory $collectionFactory;
    private ResourceConnection $connection;
    private Storage $storage;
    private Token $token;
    private LoggerManager $loggers;
    private PageCleaner $pages;

    public function __construct(
        AttachmentFactory $factory,
        AttachmentResource $resource,
        CollectionFactory $collectionFactory,
        ResourceConnection $connection,
        Storage $storage,
        Token $token,
        LoggerManager $loggers,
        PageCleaner $pages
    ) {
        $this->factory = $factory;
        $this->resource = $resource;
        $this->collectionFactory = $collectionFactory;
        $this->connection = $connection;
        $this->storage = $storage;
        $this->token = $token;
        $this->loggers = $loggers;
        $this->pages = $pages;
    }

    public function get(int $id): Attachment
    {
        $attachment = $this->factory->create();
        $this->resource->load($attachment, $id);
        if (!$attachment->getId()) {
            throw new NoSuchEntityException(__('Attachment %1 does not exist.', $id));
        }

        return $attachment;
    }

    public function getByToken(string $token): ?Attachment
    {
        return Token::isValid($token) ? $this->getBy('token', $token) : null;
    }

    public function getByCode(string $code): ?Attachment
    {
        return $this->getBy('code', $code);
    }

    /**
     * Saves the attachment and replaces its children.
     *
     * @param array<int, array{label?: ?string, filename?: ?string, is_visible?: ?bool}> $stores store id => values, null = use default
     * @param int[] $groups customer group ids; empty = every group
     * @param array<int, int> $products product id => position
     */
    public function save(Attachment $attachment, array $stores, array $groups, array $products): Attachment
    {
        $before = [];
        if ($attachment->getId()) {
            $stored = $this->get((int)$attachment->getId());
            $before = array_keys($stored->getProductPositions());
            if ($stored->getToken() !== $attachment->getToken() || $stored->getExt() !== $attachment->getExt()
                || $stored->getType() !== $attachment->getType()) {
                throw new LocalizedException(__('The token, extension and type of an attachment cannot be changed.'));
            }
        }
        $this->normalize($attachment);
        $rows = ['stores' => [], 'groups' => [], 'products' => []];
        foreach ($stores as $storeId => $v) {
            $rows['stores'][] = [
                'store_id' => (int)$storeId,
                'label' => $this->text($v['label'] ?? null),
                'filename' => $this->text($v['filename'] ?? null),
                'is_visible' => in_array($v['is_visible'] ?? null, [null, ''], true) ? null : (int)(bool)$v['is_visible'],
            ];
        }
        foreach (array_unique(array_map('intval', $groups)) as $gid) {
            $rows['groups'][] = ['customer_group_id' => $gid];
        }
        $products = self::links($products);
        foreach ($products as $pid => $byStore) {
            foreach ($byStore as $sid => $pos) {
                $rows['products'][] = ['product_id' => (int)$pid, 'store_id' => (int)$sid, 'position' => (int)$pos];
            }
        }
        $attachment->setData('pending_links', $rows);
        $this->resource->save($attachment);
        $this->cleanPages(array_merge($before, array_keys($products)), [(int)$attachment->getId()]);

        return $this->get((int)$attachment->getId());
    }

    /**
     * Swaps the stored file of a file attachment. $stored is the Handler::store result (already on disk).
     * The token changes (old links stop working). Any failure removes the NEW file; the old one goes only after commit.
     */
    public function replaceFile(int $id, array $stored): Attachment
    {
        $old = $this->get($id);
        if ($old->getType() !== 'file') {
            throw new LocalizedException(__('This attachment has no stored file.'));
        }
        if (($stored['token'] ?? '') === $old->getToken()) {
            throw new LocalizedException(__('The new file must have a new token.'));
        }
        $db = $this->connection->getConnection();
        try {
            if (!Token::isValid((string)($stored['token'] ?? '')) || (int)($stored['size'] ?? 0) < 1
                || !preg_match('/^[0-9a-f]{64}$/', (string)($stored['sha256'] ?? ''))) {
                throw new LocalizedException(__('The uploaded file data is invalid.'));
            }
            $db->beginTransaction();
            try {
                $db->update($this->connection->getTableName('smcstylus_attachment'), [
                    'token' => $stored['token'],
                    'path' => $this->storage->relativePath($stored['token'], (string)$stored['ext']),
                    'ext' => $stored['ext'],
                    'mime' => $stored['mime'],
                    'size' => (int)$stored['size'],
                    'sha256' => $stored['sha256'],
                ], ['attachment_id = ?' => $id]);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } catch (\Throwable $e) {
            try {
                $this->storage->delete((string)($stored['token'] ?? ''), (string)($stored['ext'] ?? ''));
            } catch (\Throwable $ignored) {
            }
            $this->loggers->getForModule('SMCstylus_ProductAttachments')
                ->error('Attachment file not replaced: ' . $e->getMessage(), ['attachment_id' => $id]);
            throw new LocalizedException(__('The file could not be replaced. The previous file was kept.'));
        }
        try {
            $this->storage->delete($old->getToken(), $old->getExt());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')
                ->error('Old attachment file not removed: ' . $e->getMessage(), ['attachment_id' => $id]);
        }
        $new = $this->get($id);
        $this->cleanPages(array_keys($new->getProductPositions()), [$id]);

        return $new;
    }

    /** Mass activate / deactivate. @param int[] $ids */
    public function setActive(array $ids, bool $active): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return;
        }
        $db = $this->connection->getConnection();
        $db->update($this->connection->getTableName('smcstylus_attachment'), ['is_active' => (int)$active], ['attachment_id IN (?)' => $ids]);
        $this->cleanPages($this->productIdsOf($ids), $ids);
    }

    /** Adds the products to each attachment for all store views, keeping positions already set. @param int[] $ids @param int[] $productIds */
    public function addProducts(array $ids, array $productIds): void
    {
        $rows = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            foreach (array_unique(array_map('intval', $productIds)) as $pid) {
                $rows[] = ['attachment_id' => $id, 'product_id' => $pid, 'position' => 0];
            }
        }
        if ($rows) {
            $this->connection->getConnection()->insertOnDuplicate($this->connection->getTableName('smcstylus_attachment_product'), $rows, ['product_id']);
            $this->cleanPages($productIds, $ids);
        }
    }

    /**
     * @param string[] $skus
     * @return array{ids: array<string, int>, unknown: string[]} typed sku => product id, and the skus that match nothing
     */
    public function productIdsBySku(array $skus): array
    {
        $skus = array_values(array_unique(array_filter(array_map('trim', $skus), 'strlen')));
        $db = $this->connection->getConnection();
        $found = $skus ? $db->fetchPairs($db->select()->from($this->connection->getTableName('catalog_product_entity'), ['sku', 'entity_id'])
            ->where('sku IN (?)', $skus)) : [];
        $lower = array_change_key_case($found, CASE_LOWER);
        $ids = $unknown = [];
        foreach ($skus as $sku) {
            isset($lower[strtolower($sku)]) ? $ids[$sku] = (int)$lower[strtolower($sku)] : $unknown[] = $sku;
        }

        return ['ids' => $ids, 'unknown' => $unknown];
    }

    /**
     * Product links in their full form. A plain position (product id => position) is a link for all store views.
     *
     * @param array<int, int|array<int, int>> $products
     * @return array<int, array<int, int>> product id => store id (0 = all) => position
     */
    public static function links(array $products): array
    {
        $out = [];
        foreach ($products as $pid => $v) {
            foreach (is_array($v) ? $v : [0 => $v] as $sid => $pos) {
                $out[(int)$pid][(int)$sid] = (int)$pos;
            }
        }

        return $out;
    }

    /**
     * Replaces the hand-made links of one product (the product form section). Unknown attachment ids are ignored.
     *
     * @param array<int, int|array<int, int>> $items attachment id => store id (0 = all store views) => position;
     *        a plain position is a link for all store views
     */
    public function syncProduct(int $productId, array $items): void
    {
        $items = self::links($items);
        $db = $this->connection->getConnection();
        $table = $this->connection->getTableName('smcstylus_attachment_product');
        $known = $items ? array_map('intval', $db->fetchCol($db->select()
            ->from($this->connection->getTableName('smcstylus_attachment'), 'attachment_id')->where('attachment_id IN (?)', array_keys($items)))) : [];
        $items = array_intersect_key($items, array_flip($known));
        $before = array_map('intval', $db->fetchCol($db->select()->distinct()->from($table, 'attachment_id')->where('product_id = ?', $productId)));
        $db->beginTransaction();
        try {
            $db->delete($table, ['product_id = ?' => $productId]);
            foreach ($items as $aid => $byStore) {
                foreach ($byStore as $sid => $pos) {
                    $db->insert($table, ['attachment_id' => (int)$aid, 'product_id' => $productId, 'store_id' => (int)$sid, 'position' => (int)$pos]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        $this->cleanPages([$productId], array_unique(array_merge($before, array_keys($items))));
    }

    /** Removes the row (children cascade) and then the stored file. */
    public function delete(int $id): void
    {
        $attachment = $this->get($id);
        $products = array_merge(array_keys($attachment->getProductPositions()), $this->ruleProductIds([$id]));
        $this->resource->delete($attachment);
        $this->cleanPages($products, [$id]);
        if ($attachment->getType() === 'file') {
            try {
                $this->storage->delete($attachment->getToken(), $attachment->getExt());
            } catch (\Throwable $e) {
                // the row is gone; an orphan file is worth a log line, not a failed delete
                $this->loggers->getForModule('SMCstylus_ProductAttachments')
                    ->error('Attachment file not removed: ' . $e->getMessage(), ['attachment_id' => $id]);
            }
        }
    }

    /** @param int[] $ids */
    private function productIdsOf(array $ids): array
    {
        $db = $this->connection->getConnection();

        return array_values(array_unique(array_merge(array_map('intval', $db->fetchCol($db->select()->distinct()
            ->from($this->connection->getTableName('smcstylus_attachment_product'), 'product_id')->where('attachment_id IN (?)', $ids))),
            $this->ruleProductIds($ids))));
    }

    /** Products that show these files through rules. @param int[] $ids */
    private function ruleProductIds(array $ids): array
    {
        $db = $this->connection->getConnection();

        return array_map('intval', $db->fetchCol($db->select()->distinct()
            ->from($this->connection->getTableName('smcstylus_attachment_rule_product'), 'product_id')->where('attachment_id IN (?)', $ids)));
    }

    /**
     * Product pages (full page cache) that show these products must be rebuilt; the tab also carries smcatt_<id>.
     *
     * @param int[] $productIds
     * @param int[] $attachmentIds
     */
    private function cleanPages(array $productIds, array $attachmentIds = []): void
    {
        // files reached through rules live on pages that have no manual link
        $attachmentIds && $productIds = array_merge($productIds, $this->ruleProductIds($attachmentIds));
        $this->pages->clean($productIds, $attachmentIds);
    }

    private function getBy(string $field, string $value): ?Attachment
    {
        $attachment = $this->factory->create();
        $this->resource->load($attachment, $value, $field);

        return $attachment->getId() ? $attachment : null;
    }

    private function normalize(Attachment $a): void
    {
        if (!in_array($a->getType(), AttachmentInterface::TYPES, true)) {
            throw new LocalizedException(__('Invalid attachment type.'));
        }
        if (!in_array($a->getMode(), AttachmentInterface::MODES, true)) {
            throw new LocalizedException(__('Invalid attachment mode.'));
        }
        $a->setData('mode', $a->getMode());
        if ($a->getToken() === '') {
            $a->setData('token', $this->token->generate());
        }
        if (!Token::isValid($a->getToken())) {
            throw new LocalizedException(__('Invalid attachment token.'));
        }
        if ($a->getType() === 'file') {
            // the stored path is always derived, never taken from the caller
            $a->setData('path', $this->storage->relativePath($a->getToken(), $a->getExt()));
        } else {
            // the importer keeps a bad address of an INACTIVE link for review ('allow_bad_link'); it is never served
            $lenient = $a->getData('allow_bad_link') && !$a->isActive();
            if (!$lenient && !Access::isWebUrl($a->getPath())) {
                throw new LocalizedException(__('Invalid link address.'));
            }
            $a->setData('ext', '');
        }
        if ($a->getCode() === '') {
            $db = $this->connection->getConnection();
            $table = $this->connection->getTableName('smcstylus_attachment');
            do {
                $code = 'att-' . bin2hex(random_bytes(3));
            } while ($db->fetchOne("SELECT 1 FROM $table WHERE code = ?", [$code]));
            $a->setData('code', $code);
        }
    }

    private function text($v): ?string
    {
        $v = $v === null ? '' : trim((string)$v);

        return $v === '' ? null : $v;
    }
}
