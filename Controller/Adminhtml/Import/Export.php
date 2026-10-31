<?php
/**
 * SMCstylus_ProductAttachments – Export.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Import;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Escaper;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Controller\Adminhtml\File\AbstractMass;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Grid\CollectionFactory;
use SMCstylus\ProductAttachments\Model\Transfer\Exporter;

/**
 * Everything (all=1) or the grid selection (same resolution as the mass actions), as CSV or, with with_files=1, a ZIP.
 */
class Export extends AbstractMass
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::import';

    public function __construct(
        Context $context,
        AttachmentRepository $repository,
        CollectionFactory $collections,
        private readonly Exporter $exporter,
        private readonly FileFactory $files,
        private readonly Escaper $escaper,
        private readonly LoggerManager $loggers
    ) {
        parent::__construct($context, $repository, $collections);
    }

    /** Exporting reads every file's data: it needs the import/export right and the right to see the files. */
    protected function _isAllowed()
    {
        return $this->_authorization->isAllowed(self::ADMIN_RESOURCE) && $this->_authorization->isAllowed('SMCstylus_ProductAttachments::files');
    }

    public function execute()
    {
        try {
            $file = $this->exporter->export($this->getRequest()->getParam('all') ? null : $this->ids(), (bool)$this->getRequest()->getParam('with_files'));

            return $this->files->create($file['name'], ['type' => 'filename', 'value' => $file['value'], 'rm' => true], DirectoryList::VAR_DIR);
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($this->escaper->escapeHtml($e->getMessage()));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('CSV export failed: ' . $e->getMessage());
            $this->messageManager->addErrorMessage(__('The export failed.'));
        }

        return $this->resultRedirectFactory->create()->setRefererOrBaseUrl();
    }
}
