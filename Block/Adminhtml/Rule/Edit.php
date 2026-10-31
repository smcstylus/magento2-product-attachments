<?php
/**
 * SMCstylus_ProductAttachments – Rule form block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Rule;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Form\Renderer\Fieldset;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\FormFactory;
use Magento\Rule\Block\Conditions;
use SMCstylus\ProductAttachments\Controller\Adminhtml\Rule\Save;
use SMCstylus\ProductAttachments\Model\Rule\RuleFactory;
use SMCstylus\ProductAttachments\Model\RuleRepository;

class Edit extends Template
{
    public const RULE_FIELDSET = 'smcatt_conditions_fieldset';

    private ?array $values = null;

    public function __construct(
        Context $context,
        private readonly RuleRepository $rules,
        private readonly RuleFactory $ruleFactory,
        private readonly FormFactory $formFactory,
        private readonly Conditions $conditionsRenderer,
        private readonly ResourceConnection $resource,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** The rule being edited, or the refused POST (once), or an empty form. */
    public function values(): array
    {
        if ($this->values === null) {
            $session = $this->_backendSession;
            $post = $session->getData(Save::FORM_DATA, true);
            $row = $this->rules->get((int)$this->getRequest()->getParam('id')) ?? ['rule_id' => 0, 'name' => '', 'attachment_id' => 0, 'is_active' => 1, 'priority' => 0];
            $this->values = is_array($post) ? ['post' => $post] + array_merge($row, array_intersect_key($post, $row), ['is_active' => (int)!empty($post['is_active'])]) : $row;
        }

        return $this->values;
    }

    /** @return array<int, string> attachment id => "label (code, .ext)" (default store view label, else the code) */
    public function attachments(): array
    {
        $db = $this->resource->getConnection();
        $t = fn(string $n) => $this->resource->getTableName($n);
        $label = "CONCAT(COALESCE(NULLIF(s.label, ''), a.code), ' (', a.code, IF(a.ext = '', '', CONCAT(', .', a.ext)), ')')";

        return $db->fetchPairs($db->select()->from(['a' => $t('smcstylus_attachment')], ['attachment_id', new \Zend_Db_Expr($label)])
            ->joinLeft(['s' => $t('smcstylus_attachment_store')], 's.attachment_id = a.attachment_id AND s.store_id = 0', [])
            ->order(new \Zend_Db_Expr($label)));
    }

    /** Magento's rule widget with this module's Combine, filled from the rule or from the refused post. */
    public function conditionsHtml(): string
    {
        $v = $this->values();
        $rule = null;
        $posted = $v['post']['rule']['conditions'] ?? null;
        if (is_array($posted) && $posted) {
            try {
                $rule = $this->rules->parse($posted, false); // the same checks as the save: nothing is instantiated unchecked
            } catch (\Throwable $e) {
                $rule = null; // refused again: show the stored rule (or an empty one)
            }
        }
        if (!$rule) {
            $rule = !empty($v['rule_id']) ? $this->rules->toRule($v) : $this->ruleFactory->create();
        }
        $conditions = $rule->getConditions();
        $this->tag($conditions);
        $form = $this->formFactory->create();
        $form->setUseContainer(false);
        $renderer = $this->getLayout()->createBlock(Fieldset::class);
        $renderer->setTemplate('SMCstylus_ProductAttachments::rule/fieldset.phtml')
            ->setNewChildUrl($this->getUrl('smcattachments/rule/newConditionHtml', ['form' => self::RULE_FIELDSET]))
            ->setFieldSetId(self::RULE_FIELDSET);
        $fieldset = $form->addFieldset('smcatt_rule', ['legend' => (string)__('Conditions')])->setRenderer($renderer);
        $fieldset->addField('conditions', 'text', ['name' => 'conditions', 'label' => (string)__('Conditions'), 'title' => (string)__('Conditions')])
            ->setRule($rule)->setRenderer($this->conditionsRenderer);

        return $form->toHtml();
    }

    private function tag(\Magento\Rule\Model\Condition\AbstractCondition $c): void
    {
        $c->setJsFormObject(self::RULE_FIELDSET);
        foreach ((array)$c->getConditions() as $child) {
            $this->tag($child);
        }
    }
}
