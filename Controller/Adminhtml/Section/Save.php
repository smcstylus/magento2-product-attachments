<?php
/**
 * SMCstylus_ProductAttachments – Save a section.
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
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\PageCleaner;
use SMCstylus\ProductAttachments\Model\SectionRepository;

class Save extends Action implements HttpPostActionInterface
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
        $req = $this->getRequest();
        $id = (int)$req->getParam('section_id') ?: null;
        $titles = is_array($req->getParam('title')) ? $req->getParam('title') : [];
        $stores = is_array($req->getParam('use_default')) ? $req->getParam('use_default') : [];
        foreach (array_keys($stores) as $storeId) {
            $titles[(int)$storeId] = ''; // "use default" wins over whatever text is left in the field
        }
        try {
            $this->sections->save($id, (string)$req->getParam('code'), (int)$req->getParam('position'), $titles);
            $this->cleaner->cleanAll();
            $this->messageManager->addSuccessMessage(__('The section was saved.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Section save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The section could not be saved. See the log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
