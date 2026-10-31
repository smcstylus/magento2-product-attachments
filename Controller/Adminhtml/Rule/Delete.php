<?php
/**
 * SMCstylus_ProductAttachments – Delete a rule.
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
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\RuleRepository;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::rules';

    public function __construct(Context $context, private readonly RuleRepository $rules, private readonly LoggerManager $loggers)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            if ($this->rules->delete((int)$this->getRequest()->getParam('rule_id'))) {
                $this->messageManager->addSuccessMessage(__('The rule was deleted. The files it added are removed from those products.'));
            } else {
                $this->messageManager->addErrorMessage(__('This rule no longer exists.'));
            }
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule delete failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The rule could not be deleted. See the log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
