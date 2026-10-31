<?php
/**
 * SMCstylus_ProductAttachments – Rule combination.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Rule\Condition;

use Magento\Rule\Model\Condition\Combine as BaseCombine;
use Magento\Framework\Exception\LocalizedException;
use Magento\Rule\Model\Condition\Context;

class Combine extends BaseCombine
{
    public function __construct(Context $context, private readonly ProductFactory $productFactory, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public const MAX_DEPTH = 5;

    /**
     * The only place a condition class is instantiated from data (posted tree, stored JSON, session re-render): every
     * child type must be one of ours BEFORE the factory sees it, the nesting is bounded, and a child that cannot be
     * loaded is an error (the core swallows it and silently drops the child, which would make a rule broader).
     *
     * @throws LocalizedException
     */
    public function loadArray($arr, $key = 'conditions')
    {
        $depth = (int)$this->getData('smcatt_depth');
        $this->setAggregator($arr['aggregator'] ?? null)->setValue($arr['value'] ?? null);
        $children = $arr[$key] ?? [];
        if (!is_array($children)) {
            throw new LocalizedException(__('The rule contains a condition this module does not know.'));
        }
        foreach ($children as $child) {
            $type = is_array($child) && is_string($child['type'] ?? null) ? preg_replace('/\\\\Interceptor$/', '', $child['type']) : '';
            if (!in_array($type, [self::class, Product::class], true)) {
                throw new LocalizedException(__('The rule contains a condition this module does not know.'));
            }
            if ($type === self::class && $depth + 1 >= self::MAX_DEPTH) {
                throw new LocalizedException(__('The rule is nested too deeply.'));
            }
            try {
                $condition = $this->_conditionFactory->create($type);
            } catch (\Throwable $e) {
                throw new LocalizedException(__('The rule contains a condition this module does not know.'));
            }
            $condition->setData('smcatt_depth', $depth + 1);
            $this->addCondition($condition);
            $condition->loadArray($child, $key);
        }

        return $this;
    }

    /** Every group has at least one child and every child group is sound: a group without a leaf would match everything. */
    public function isSound(): bool
    {
        $children = (array)$this->getConditions();
        foreach ($children as $child) {
            if ($child instanceof self && !$child->isSound()) {
                return false;
            }
        }

        return (bool)$children;
    }

    public function getType()
    {
        return static::class;
    }

    public function getNewChildSelectOptions()
    {
        $attrs = [];
        foreach ($this->productFactory->create()->loadAttributeOptions()->getAttributeOption() as $code => $label) {
            $attrs[] = ['value' => Product::class . '|' . $code, 'label' => $label];
        }

        return array_merge_recursive(parent::getNewChildSelectOptions(), [
            ['value' => static::class, 'label' => __('Conditions Combination')],
            ['label' => __('Product Attribute'), 'value' => $attrs],
        ]);
    }

    /** Every attribute code the tree tests (category_ids and the entity columns are read separately). */
    public function attributeCodes(): array
    {
        $codes = [];
        foreach ((array)$this->getConditions() as $child) {
            if ($child instanceof self) {
                $codes = array_merge($codes, $child->attributeCodes());
            } elseif ($child instanceof Product) {
                $codes[] = (string)$child->getAttribute();
            }
        }

        return array_values(array_unique($codes));
    }
}
