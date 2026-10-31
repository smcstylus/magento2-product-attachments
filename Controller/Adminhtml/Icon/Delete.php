<?php
/**
 * SMCstylus_ProductAttachments – Delete icon.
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
use SMCstylus\ProductAttachments\Model\IconDefaults;
use SMCstylus\ProductAttachments\Model\IconRepository;
use SMCstylus\ProductAttachments\Model\PageCleaner;

class Delete extends Action implements HttpPostActionInterface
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
        $ext = strtolower((string)$req->getParam('extension'));
        try {
            if ($req->getParam('png')) {
                $this->icons->deleteImage($ext);
                $this->messageManager->addSuccessMessage(__('The PNG was deleted.'));
            } else {
                $this->icons->delete($ext);
                $this->messageManager->addSuccessMessage(__('The icon is back to the default.'));
            }
            $this->cleaner->cleanAll();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Icon delete failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The icon could not be deleted. See the log.'));
        }

        // a default extension reopens its form with its own default icon and color
        return $this->resultRedirectFactory->create()->setPath('*/*/', isset(IconDefaults::MAP[$ext]) ? ['ext' => $ext] : []);
    }
}
