<?php
/**
 * SMCstylus_ProductAttachments – Save icon.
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

class Save extends Action implements HttpPostActionInterface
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
        $ext = (string)$req->getParam('extension');
        try {
            $ext = IconRepository::normalize($ext);
            // a new icon never overwrites silently; Change in the list sends replace=1
            if (!$req->getParam('replace') && $this->icons->has($ext)) {
                throw new LocalizedException(__('An icon for ".%1" already exists. Use Change in the list.', $ext));
            }
            if ((string)$req->getParam('kind') === 'image') {
                $file = $_FILES['image'] ?? null;
                $err = is_array($file) ? ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                    throw new LocalizedException(__('The file is larger than the server upload limit.'));
                }
                if (!is_array($file) || $err !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) {
                    throw new LocalizedException(__('Choose an image to upload.'));
                }
                // a PNG drawn by the icon field or a row's Generate PNG says which Remix icon and color it came from
                $drawn = (bool)$req->getParam('generated');
                $this->icons->save($ext, (string)$file['tmp_name'], $drawn ? (string)$req->getParam('remix') : null, $drawn ? (string)$req->getParam('color') : null);
            } else {
                $this->icons->saveIcon($ext, (string)$req->getParam('remix'), (string)$req->getParam('color'));
            }
            $this->cleaner->cleanAll();
            $this->messageManager->addSuccessMessage(__('The icon for ".%1" was saved.', $ext));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Icon save failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The icon could not be saved. See the log.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
