<?php
/**
 * SMCstylus_ProductAttachments – Rule widget: new condition row.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Rule;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\Rule\Model\ConditionFactory;
use SMCstylus\ProductAttachments\Model\Rule\Condition\Combine;
use SMCstylus\ProductAttachments\Model\Rule\Condition\Product;
use SMCstylus\ProductAttachments\Model\Rule\Rule;
use SMCstylus\ProductAttachments\Model\Rule\RuleFactory;

/** The HTML of one new condition row, asked by the rule widget when "+" is used. */
class NewConditionHtml extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::rules';

    public function __construct(Context $context, private readonly ConditionFactory $conditions, private readonly RuleFactory $rules)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $types = explode('|', str_replace('-', '/', (string)$this->getRequest()->getParam('type', '')));
        $types[0] = Rule::canonicalType($types[0]); // the widget offers the generated \Interceptor class for the group
        $html = '';
        if (in_array($types[0], [Combine::class, Product::class], true)) {
            $model = $this->conditions->create($types[0]);
            $prefix = (string)$this->getRequest()->getParam('prefix');
            $model->setId($this->getRequest()->getParam('id'))->setType($types[0])->setRule($this->rules->create())
                ->setPrefix(preg_match('/^[A-Za-z0-9]+$/', $prefix) ? $prefix : 'conditions');
            if (!empty($types[1])) {
                $model->setAttribute($types[1]);
            }
            if ($model instanceof AbstractCondition) {
                $form = (string)$this->getRequest()->getParam('form');
                $model->setJsFormObject(preg_match('/^[A-Za-z0-9_]+$/', $form) ? $form : '');
                $html = $model->asHtmlRecursive();
            }
        }
        $this->getResponse()->setBody($html);
    }
}
