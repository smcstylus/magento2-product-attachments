<?php
/**
 * SMCstylus_ProductAttachments – Product attribute condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Rule\Condition;

use Magento\Framework\Model\AbstractModel;
use Magento\Rule\Model\Condition\Product\AbstractProduct;

class Product extends AbstractProduct
{
    private const SKIP_INPUTS = ['media_image', 'gallery', 'image', 'weee'];

    public function __construct(
        \Magento\Rule\Model\Condition\Context $context,
        \Magento\Backend\Helper\Data $backendData,
        \Magento\Eav\Model\Config $config,
        \Magento\Catalog\Model\ProductFactory $productFactory,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \Magento\Catalog\Model\ResourceModel\Product $productResource,
        \Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection $attrSetCollection,
        \Magento\Framework\Locale\FormatInterface $localeFormat,
        private readonly \Magento\Catalog\Model\Product\Type $productType,
        array $data = []
    ) {
        parent::__construct(
            $context, $backendData, $config, $productFactory, $productRepository, $productResource,
            $attrSetCollection, $localeFormat, $data
        );
    }

    /** Magento's rule widget has no value list for the product type; this module offers it. */
    protected function _prepareValueOptions()
    {
        if ($this->getAttribute() === 'type_id' && !$this->getData('value_select_options')) {
            $this->setData('value_select_options', $this->productType->getOptionArray());
        }

        return parent::_prepareValueOptions();
    }

    public function getInputType()
    {
        return $this->getAttribute() === 'type_id' ? 'select' : parent::getInputType();
    }

    public function getValueElementType()
    {
        return $this->getAttribute() === 'type_id' ? 'select' : parent::getValueElementType();
    }

    public function getType()
    {
        return static::class;
    }

    /** Every attribute with a label, not only those flagged for promo rules (stock is not an attribute value). */
    public function loadAttributeOptions()
    {
        $options = [];
        foreach ($this->_productResource->loadAllAttributes()->getAttributesByCode() as $a) {
            if ($a->getFrontendLabel() && $a->getAttributeCode() !== 'quantity_and_stock_status'
                && !in_array($a->getFrontendInput(), self::SKIP_INPUTS, true)) {
                $options[$a->getAttributeCode()] = $a->getFrontendLabel();
            }
        }
        foreach (['attribute_set_id' => __('Attribute Set'), 'type_id' => __('Type'), 'category_ids' => __('Category')] as $code => $label) {
            $options[$code] = $label;
        }
        asort($options);
        $this->setAttributeOption($options);

        return $this;
    }

    /** Category ids come preloaded on the batch (one query for all), not one query per product. */
    public function validate(AbstractModel $model)
    {
        if ($this->getAttribute() === 'category_ids') {
            return $this->validateAttribute(array_map('strval', (array)$model->getCategoryIds()));
        }

        return parent::validate($model);
    }
}
