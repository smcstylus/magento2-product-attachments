<?php
/**
 * SMCstylus_ProductAttachments – Amasty import page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Import;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\ProductAttachments\Model\Transfer\Exporter;
use SMCstylus\ProductAttachments\Model\Transfer\Importer;

/**
 * GET: counts only. POST (form key checked by the admin): runs the dry run and shows its report; writes nothing.
 * The import itself is CLI only (138 MB of files).
 */
class Index extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::import';

    public function __construct(
        Context $context,
        private readonly PageFactory $pages,
        private readonly Importer $importer,
        private readonly Exporter $exporter
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        // cheap housekeeping: staged uploads and export leftovers older than a day
        try {
            $this->importer->purgeOld();
            $this->exporter->purgeOld();
        } catch (\Throwable $e) {
            // never block the page
        }

        $page = $this->pages->create();
        $page->setActiveMenu('SMCstylus_ProductAttachments::import');
        $page->getConfig()->getTitle()->prepend(__('Product Attachments - Import / Export'));

        return $page;
    }
}
