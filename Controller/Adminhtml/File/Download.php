<?php
/**
 * SMCstylus_ProductAttachments – Admin file preview.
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
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\Download\Responder;
use SMCstylus\ProductAttachments\Model\Storage;

/**
 * Lets an administrator open any stored file, active or not, restricted or not. Same headers as a visitor download,
 * but no visibility check, no limits, no cookie, and no download row: admin opens never reach the statistics.
 */
class Download extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(
        Context $context,
        private readonly AttachmentRepository $repository,
        private readonly Storage $storage,
        private readonly Responder $responder,
        private readonly Session $authSession
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $response = $this->getResponse();
        try {
            $a = $this->repository->get((int)$this->getRequest()->getParam('id'));
            if ($a->getType() === 'link') {
                if (!\SMCstylus\ProductAttachments\Model\Access::isWebUrl($a->getPath())) {
                    throw new \RuntimeException('not a web address');
                }

                return $response->setRedirect($a->getPath());
            }
            $handle = $this->storage->open($a);
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('The file could not be opened.'));

            return $this->resultRedirectFactory->create()->setPath('*/*/');
        }
        $this->responder->prepare($a, $handle, 0, '', '', $response);
        $this->authSession->writeClose(); // other admin pages must not wait for a long download
        $this->responder->stream($handle, $response);

        return $response;
    }
}
