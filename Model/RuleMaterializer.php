<?php
/**
 * SMCstylus_ProductAttachments – Rule materializer.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Rule\Condition\Combine;

/**
 * Fills smcstylus_attachment_rule_product (rule, attachment, product) from the active rules, as a diff: only the
 * products that start or stop matching are written, and only their pages (and the attachment's) are cleaned.
 * Rules are evaluated on the default (admin) scope values; category means directly assigned categories.
 */
class RuleMaterializer
{
    private const BATCH = 500;

    public function __construct(
        private readonly RuleRepository $rules,
        private readonly CollectionFactory $products,
        private readonly ResourceConnection $resource,
        private readonly PageCleaner $cleaner,
        private readonly LoggerManager $loggers
    ) {
    }

    /** Re-evaluates one rule against the whole catalog (rule saved, "Apply now", cron). @return int products it now matches */
    public function applyRule(int $ruleId): int
    {
        $row = $this->rules->get($ruleId);

        return $row ? count($this->sync($row, null)) : 0;
    }

    /** Daily rebuild: every active rule over the whole catalog; rows of inactive/missing rules cannot exist (cascade, sync on save). */
    public function rebuildAll(): void
    {
        foreach ($this->rules->getList() as $row) {
            try {
                $this->sync($row, null);
            } catch (\Throwable $e) {
                $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule rebuild failed: ' . $e->getMessage(), ['rule_id' => $row['rule_id']]);
            }
        }
    }

    /** A product was saved/imported/mass-updated: re-evaluate just these products against the active rules. @param int[] $productIds */
    public function refreshProducts(array $productIds): void
    {
        try {
            $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
            if (!$productIds || !$this->hasActiveRules()) {
                return;
            }
            foreach ($this->rules->getList(true) as $row) {
                foreach (array_chunk($productIds, self::BATCH) as $chunk) {
                    try {
                        $this->sync($row, $chunk);
                    } catch (\Throwable $e) {
                        $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh failed: ' . $e->getMessage(), ['rule_id' => $row['rule_id']]);
                    }
                }
            }
        } catch (\Throwable $e) {
            // never propagates into a product save, import or mass update
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh failed: ' . $e->getMessage());
        }
    }

    /**
     * @param ?int[] $scope product ids to look at, null = the whole catalog
     * @return int[] the ids the rule matches inside the scope
     */
    public function matchingIds(array $row, ?array $scope): array
    {
        if (!(int)$row['is_active']) {
            return [];
        }
        $rule = $this->rules->toRule($row);
        $root = $rule->getConditions();
        if ($rule->getData('smcatt_invalid') || !$root instanceof Combine || !$root->isSound()) {
            return []; // no conditions, an empty group or a tree that did not load = nothing, never "every product"
        }
        $codes = array_diff($root->attributeCodes(), ['category_ids', 'attribute_set_id', 'type_id', 'sku']);
        $db = $this->resource->getConnection();
        $entity = $this->resource->getTableName('catalog_product_entity');
        $ids = $scope ?? array_map('intval', $db->fetchCol($db->select()->from($entity, 'entity_id')));
        $matched = [];
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $c = $this->products->create()->setStoreId(0)->addIdFilter($chunk);
            $codes && $c->addAttributeToSelect(array_values($codes));
            in_array('category_ids', $root->attributeCodes(), true) && $c->addCategoryIds();
            foreach ($c as $product) {
                $root->validate($product) && $matched[] = (int)$product->getId();
            }
        }

        return $matched;
    }

    /**
     * One sync per rule at a time (GET_LOCK), the current rows read inside the transaction, written as a diff.
     *
     * @return int[] the ids the rule matches in the scope after the sync
     */
    private function sync(array $row, ?array $scope): array
    {
        $ruleId = (int)$row['rule_id'];
        $attachmentId = (int)$row['attachment_id'];
        $db = $this->resource->getConnection();
        $lock = 'smcatt_rule_' . $ruleId;
        if (!(int)$db->fetchOne('SELECT GET_LOCK(?, 10)', [$lock])) {
            throw new \RuntimeException('Another sync of this rule is running');
        }
        try {
            $new = $this->matchingIds($row, $scope);
            $table = $this->resource->getTableName('smcstylus_attachment_rule_product');
            $add = $remove = [];
            $oldAttachments = [];
            $db->beginTransaction();
            try {
                $sel = $db->select()->from($table, ['product_id', 'attachment_id'])->where('rule_id = ?', $ruleId);
                $scope !== null && $sel->where('product_id IN (?)', $scope ?: [0]);
                $current = array_map('intval', $db->fetchPairs($sel));
                $keep = array_flip($new);
                foreach ($current as $pid => $att) {
                    if (!isset($keep[$pid])) {
                        $remove[] = $pid;
                        $oldAttachments[$att] = true;
                    } elseif ($att !== $attachmentId) {
                        $add[] = $pid; // the rule now points at another file: the upsert below replaces the row
                        $oldAttachments[$att] = true;
                    }
                }
                foreach ($new as $pid) {
                    isset($current[$pid]) || $add[] = $pid;
                }
                foreach (array_chunk($remove, 1000) as $part) {
                    $db->delete($table, ['rule_id = ?' => $ruleId, 'product_id IN (?)' => $part]);
                }
                foreach (array_chunk($add, 1000) as $part) {
                    $db->insertOnDuplicate($table, array_map(static fn(int $p) => ['rule_id' => $ruleId, 'attachment_id' => $attachmentId, 'product_id' => $p], $part), ['attachment_id']);
                }
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
            if ($add || $remove) {
                $this->cleaner->clean(array_merge($add, $remove), array_keys($oldAttachments + ($add ? [$attachmentId => 1] : [])));
            }
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        return $new;
    }

    private function hasActiveRules(): bool
    {
        $db = $this->resource->getConnection();

        return (bool)$db->fetchOne('SELECT 1 FROM ' . $this->resource->getTableName('smcstylus_attachment_rule') . ' WHERE is_active = 1 LIMIT 1');
    }
}
