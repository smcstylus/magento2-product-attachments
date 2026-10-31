<?php
/**
 * SMCstylus_ProductAttachments – Rule repository.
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
use Magento\Framework\Serialize\Serializer\Json;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Rule\Condition\Combine;
use SMCstylus\ProductAttachments\Model\Rule\Rule;
use SMCstylus\ProductAttachments\Model\Rule\RuleFactory;

/** Automatic rules (smcstylus_attachment_rule). Which products a rule matches is RuleMaterializer's job. */
class RuleRepository
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleFactory $rules,
        private readonly Json $json,
        private readonly PageCleaner $cleaner,
        private readonly LoggerManager $loggers
    ) {
    }

    /** @return list<array<string, mixed>> by priority then name, with the attachment code/label and the matched product count */
    public function getList(bool $activeOnly = false): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $n) => $this->resource->getTableName($n);
        $select = $db->select()->from(['r' => $t('smcstylus_attachment_rule')])
            ->joinLeft(['a' => $t('smcstylus_attachment')], 'a.attachment_id = r.attachment_id', ['code'])
            ->joinLeft(['s' => $t('smcstylus_attachment_store')], 's.attachment_id = r.attachment_id AND s.store_id = 0', ['label'])
            ->joinLeft(['p' => $t('smcstylus_attachment_rule_product')], 'p.rule_id = r.rule_id', ['matched' => new \Zend_Db_Expr('COUNT(p.product_id)')])
            ->group('r.rule_id')->order('r.priority')->order('r.name')->order('r.rule_id');
        $activeOnly && $select->where('r.is_active = 1');

        return array_map(static function (array $r): array {
            $r['attachment_label'] = (string)(($r['label'] ?? '') !== '' ? $r['label'] : $r['code']);

            return $r;
        }, $db->fetchAll($select));
    }

    public function get(int $id): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow('SELECT * FROM ' . $this->resource->getTableName('smcstylus_attachment_rule') . ' WHERE rule_id = ?', [$id]);

        return $row ?: null;
    }

    /**
     * The rule with its condition tree loaded from the stored JSON. A tree that does not load completely (unknown
     * class, too deep, a child that failed) is logged and the rule comes back invalid with no conditions: it matches
     * nothing, never something broader.
     */
    public function toRule(array $row): Rule
    {
        $rule = $this->rules->create();
        try {
            $tree = (string)($row['conditions'] ?? '') !== '' ? $this->json->unserialize((string)$row['conditions']) : [];
            is_array($tree) && $tree && $rule->loadTree($tree);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule has invalid stored conditions, treated as matching nothing: ' . $e->getMessage(), ['rule_id' => $row['rule_id'] ?? null]);
            $rule = $this->rules->create();
            $rule->setData('smcatt_invalid', true);
        }

        return $rule;
    }

    /**
     * @param array<string, mixed> $tree the conditions as the widget posted them (flat: "1", "1--1"...), plain or Interceptor types
     * @return int the rule id
     * @throws LocalizedException
     */
    public function save(?int $id, string $name, int $attachmentId, bool $active, int $priority, array $tree): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new LocalizedException(__('The rule needs a name.'));
        }
        $db = $this->resource->getConnection();
        if (!$db->fetchOne('SELECT 1 FROM ' . $this->resource->getTableName('smcstylus_attachment') . ' WHERE attachment_id = ?', [$attachmentId])) {
            throw new LocalizedException(__('Choose the file this rule adds.'));
        }
        if ($id !== null && !$this->get($id)) {
            throw new LocalizedException(__('This rule no longer exists.'));
        }
        $conditions = $this->normalize($tree);
        $table = $this->resource->getTableName('smcstylus_attachment_rule');
        $data = ['attachment_id' => $attachmentId, 'name' => mb_substr($name, 0, 255), 'conditions' => $conditions,
            'is_active' => (int)$active, 'priority' => $priority];
        if ($id === null) {
            $db->insert($table, $data);

            return (int)$db->lastInsertId($table);
        }
        $db->update($table, $data, ['rule_id = ?' => $id]);

        return $id;
    }

    /**
     * The widget's flat rule[conditions] loaded into a rule, every class checked before it is instantiated.
     *
     * @param bool $requireSound false only to re-render a refused form (classes and depth are still enforced)
     * @throws LocalizedException an unknown class, a nested "conditions" key on a flat node, too deep, a group without conditions
     */
    public function parse(array $tree, bool $requireSound = true): Rule
    {
        if (!isset($tree['1'])) {
            throw new LocalizedException(__('Add at least one condition: a rule without conditions would match nothing.'));
        }
        foreach ($tree as $node) {
            if (!is_array($node) || array_key_exists('conditions', $node)) {
                throw new LocalizedException(__('The rule contains a condition this module does not know.'));
            }
        }
        $rule = $this->rules->create();
        $rule->loadPost(['conditions' => $tree]); // Combine::loadArray enforces classes and depth
        $root = $rule->getConditions();
        if (!$root instanceof Combine || !$root->getConditions()) {
            throw new LocalizedException(__('Add at least one condition: a rule without conditions would match nothing.'));
        }
        if ($requireSound && !$root->isSound()) {
            throw new LocalizedException(__('Every condition group needs at least one condition.'));
        }

        return $rule;
    }

    /** @throws LocalizedException */
    private function normalize(array $tree): string
    {
        return $this->json->serialize(Rule::plain($this->parse($tree)->getConditions()->asArray()));
    }

    /** Deletes the rule; its product rows go with it (cascade) and the pages that showed them are cleaned. */
    public function delete(int $id): bool
    {
        $row = $this->get($id);
        if (!$row) {
            return false;
        }
        $db = $this->resource->getConnection();
        $products = array_map('intval', $db->fetchCol($db->select()->from($this->resource->getTableName('smcstylus_attachment_rule_product'), 'product_id')
            ->where('rule_id = ?', $id)));
        $db->delete($this->resource->getTableName('smcstylus_attachment_rule'), ['rule_id = ?' => $id]);
        $this->cleaner->clean($products, $products ? [(int)$row['attachment_id']] : []);

        return true;
    }
}
