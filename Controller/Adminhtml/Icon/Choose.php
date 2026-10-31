<?php
/**
 * SMCstylus_ProductAttachments – Use image or icon.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Icon;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\IconRepository;
use SMCstylus\ProductAttachments\Model\PageCleaner;

class Choose extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::icons';

    public function __construct(
        Context $context,
        private readonly IconRepository $icons,
        private readonly PageCleaner $cleaner,
        private readonly LoggerManager $loggers
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $req = $this->getRequest();
        try {
            $image = (string)$req->getParam('mode') === 'image';
            $this->icons->useImage((string)$req->getParam('extension'), $image);
            $this->cleaner->cleanAll();
            $this->messageManager->addSuccessMessage($image ? __('The PNG is now used.') : __('The icon is now used.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Icon switch failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The icon could not be changed. See the log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
