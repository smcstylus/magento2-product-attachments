<?php
/**
 * SMCstylus_ProductAttachments – Save a rule.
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
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\RuleMaterializer;
use SMCstylus\ProductAttachments\Model\RuleRepository;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::rules';
    public const FORM_DATA = 'smcatt_rule_form';

    public function __construct(
        Context $context,
        private readonly RuleRepository $rules,
        private readonly RuleMaterializer $materializer,
        private readonly LoggerManager $loggers
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $req = $this->getRequest();
        $post = $req->getPostValue();
        $id = (int)$req->getParam('rule_id') ?: null;
        $redirect = $this->resultRedirectFactory->create();
        try {
            // the rule widget posts the tree as rule[conditions][...]
            $tree = is_array($post['rule']['conditions'] ?? null) ? $post['rule']['conditions'] : [];
            $id = $this->rules->save($id, (is_scalar($req->getParam('name')) ? (string)$req->getParam('name') : ''), (int)$req->getParam('attachment_id'),
                (bool)$req->getParam('is_active'), (int)$req->getParam('priority'), $tree);
            $count = $this->materializer->applyRule($id);
            $this->messageManager->addSuccessMessage(__('The rule was saved. It matches %1 product(s).', $count));

            return $redirect->setPath('*/*/edit', ['id' => $id]);
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The rule could not be saved. See the log.'));
        }
        $this->_getSession()->setData(self::FORM_DATA, $post);

        return $redirect->setPath('*/*/edit', $id ? ['id' => $id] : []);
    }
}
