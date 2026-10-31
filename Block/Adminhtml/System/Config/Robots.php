<?php
/**
 * SMCstylus_ProductAttachments – Robots table field.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\DataObject;

/** Editable rows: Name | User-agent contains | Host ends in | IP ranges | Official IP list URL | Active. */
class Robots extends AbstractFieldArray
{
    private ?ActiveSelect $activeRenderer = null;

    protected function _prepareToRender()
    {
        $this->addColumn('name', ['label' => __('Name'), 'class' => 'required-entry']);
        $this->addColumn('ua', ['label' => __('User-agent contains'), 'class' => 'required-entry']);
        $this->addColumn('hosts', ['label' => __('Host ends in')]);
        $this->addColumn('ranges', ['label' => __('IP ranges')]);
        $this->addColumn('url', ['label' => __('Official IP list URL')]);
        $this->addColumn('active', ['label' => __('Active'), 'renderer' => $this->activeRenderer()]);
        $this->_addAfter = false;
        $this->_addButtonLabel = (string)__('Add robot');
    }

    protected function _prepareArrayRow(DataObject $row)
    {
        $row->setData('option_extra_attrs', ['option_' . $this->activeRenderer()->calcOptionHash((string)$row->getData('active')) => 'selected="selected"']);
    }

    /** The table sits in a narrow settings column: let it use the width and give the text boxes room. */
    protected function _getElementHtml(\Magento\Framework\Data\Form\Element\AbstractElement $element)
    {
        return '<style>#smc_attachments_protection td.label{min-width:230px}#row_smc_attachments_protection_robots table input[type=text]{min-width:7em}'
            . '#row_smc_attachments_protection_robots table input[type=text]:nth-of-type(1){min-width:11em}</style>'
            . '<div style="max-width:48vw;overflow-x:auto">' . parent::_getElementHtml($element) . '</div>';
    }

    private function activeRenderer(): ActiveSelect
    {
        return $this->activeRenderer ??= $this->getLayout()->createBlock(ActiveSelect::class, '', ['data' => ['is_render_to_js_template' => true]]);
    }
}
