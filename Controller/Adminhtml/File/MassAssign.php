<?php
/**
 * SMCstylus_ProductAttachments – Mass assign to products by SKU.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

use Magento\Backend\App\Action\Context;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Grid\CollectionFactory;

/**
 * The grid posts the selection here without SKUs: the page shows a textarea and posts the resolved ids back
 * with "sku_list", which assigns them.
 */
class MassAssign extends AbstractMass
{
    public function __construct(Context $context, AttachmentRepository $repository, CollectionFactory $collections, private readonly PageFactory $pages)
    {
        parent::__construct($context, $repository, $collections);
    }

    public function execute()
    {
        $ids = $this->ids();
        if (!$ids) {
            $this->messageManager->addNoticeMessage(__('Nothing selected.'));

            return $this->back();
        }
        $list = $this->getRequest()->getParam('sku_list');
        if ($list === null) {
            $page = $this->pages->create();
            $page->setActiveMenu('SMCstylus_ProductAttachments::files');
            $page->getConfig()->getTitle()->prepend(__('Assign files to products'));
            $page->getLayout()->getBlock('smcattachments_assign')->setData('ids', $ids);

            return $page;
        }
        $found = $this->repository->productIdsBySku(preg_split('/[\s,;]+/', (string)$list, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if ($found['ids']) {
            $this->repository->addProducts($ids, array_values($found['ids']));
            $this->messageManager->addSuccessMessage(__('%1 file(s) assigned to %2 product(s).', count($ids), count($found['ids'])));
        }
        if ($found['unknown']) {
            $this->messageManager->addWarningMessage(__('These SKUs do not exist and were skipped: %1', implode(', ', $found['unknown'])));
        } elseif (!$found['ids']) {
            $this->messageManager->addNoticeMessage(__('No SKU was given.'));
        }

        return $this->back();
    }
}
