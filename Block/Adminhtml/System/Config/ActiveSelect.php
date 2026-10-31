<?php
/**
 * SMCstylus_ProductAttachments – Yes/No column.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\System\Config;

use Magento\Framework\View\Element\Html\Select;

class ActiveSelect extends Select
{
    public function setInputName($value)
    {
        return $this->setName($value);
    }

    public function setInputId($value)
    {
        return $this->setId($value);
    }

    protected function _toHtml()
    {
        if (!$this->getOptions()) {
            $this->setOptions([['value' => '1', 'label' => __('Yes')], ['value' => '0', 'label' => __('No')]]);
        }

        return parent::_toHtml();
    }
}
