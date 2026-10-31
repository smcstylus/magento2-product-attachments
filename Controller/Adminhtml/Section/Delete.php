<?php
/**
 * SMCstylus_ProductAttachments – Delete a section.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Section;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\PageCleaner;
use SMCstylus\ProductAttachments\Model\SectionRepository;

class Delete extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::sections';

    public function __construct(
        Context $context,
        private readonly SectionRepository $sections,
        private readonly PageCleaner $cleaner,
        private readonly LoggerManager $loggers
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $this->sections->delete((int)$this->getRequest()->getParam('section_id'));
            $this->cleaner->cleanAll();
            $this->messageManager->addSuccessMessage(__('The section was deleted. Its files are now without a section.'));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Section delete failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The section could not be deleted. See the log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
