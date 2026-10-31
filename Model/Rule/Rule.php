<?php
/**
 * SMCstylus_ProductAttachments – Automatic rule.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Rule;

use Magento\Rule\Model\AbstractModel;
use SMCstylus\ProductAttachments\Model\Rule\Condition\Combine;
use SMCstylus\ProductAttachments\Model\Rule\Condition\CombineFactory;

/** Conditions only; persistence is RuleRepository (this model is never loaded or saved through a resource). */
class Rule extends AbstractModel
{
    public function __construct(
        \Magento\Framework\Model\Context $context,
        \Magento\Framework\Registry $registry,
        \Magento\Framework\Data\FormFactory $formFactory,
        \Magento\Framework\Stdlib\DateTime\TimezoneInterface $localeDate,
        private readonly CombineFactory $combineFactory,
        array $data = []
    ) {
        parent::__construct($context, $registry, $formFactory, $localeDate, null, null, $data);
    }

    public function getConditionsInstance()
    {
        return $this->combineFactory->create();
    }

    /** Unused: automatic rules have conditions only. */
    public function getActionsInstance()
    {
        return $this->combineFactory->create();
    }

    /** @param array $tree stored rule array ({type, aggregator, value, conditions}) */
    public function loadTree(array $tree, string $prefix = 'conditions'): Combine
    {
        $c = $this->getConditionsInstance();
        $c->setRule($this)->setId('1')->setPrefix($prefix);
        $c->loadArray($tree);
        $this->setConditions($c);

        return $c;
    }

    /** The widget posts rule[conditions][...] with the generated "\Interceptor" subclass as type: plain class names only. */
    public static function canonicalType(string $type): string
    {
        return (string)preg_replace('/\\\\Interceptor$/', '', $type);
    }

    /** A stored/asArray tree with plain class names (loaded condition objects report their Interceptor class). */
    public static function plain(array $node): array
    {
        isset($node['type']) && $node['type'] = self::canonicalType((string)$node['type']);
        isset($node['conditions']) && $node['conditions'] = array_map(static fn($c) => self::plain((array)$c), (array)$node['conditions']);

        return $node;
    }
}
