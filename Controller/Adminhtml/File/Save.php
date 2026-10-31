<?php
/**
 * SMCstylus_ProductAttachments – Save file.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\ProductAttachments\Model\FileSaver;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(Context $context, private readonly FileSaver $saver, private readonly Session $session)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $req = $this->getRequest();
        $id = (int)$req->getParam('id');
        $post = (array)$req->getPostValue();
        $redirect = $this->resultRedirectFactory->create();
        try {
            $result = $this->saver->save($post, $_FILES['file'] ?? null, $id);
            $this->session->unsetData('smcatt_form');
            $this->session->unsetData('smcatt_form_id');
            $this->messageManager->addSuccessMessage(__('The file was saved.'));
            if ($result['unknown_skus']) {
                $this->messageManager->addWarningMessage(__('These SKUs do not exist and were skipped: %1', implode(', ', $result['unknown_skus'])));
            }
            $savedId = (int)$result['attachment']->getId();

            return $redirect->setPath('*/*/edit', ['id' => $savedId]);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            // the chosen file cannot be kept by the browser; every other field comes back
            $this->session->setData('smcatt_form', $post);
            $this->session->setData('smcatt_form_id', $id);

            return $id ? $redirect->setPath('*/*/edit', ['id' => $id]) : $redirect->setPath('*/*/new');
        }
    }
}
