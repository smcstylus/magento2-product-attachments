<?php
/**
 * SMCstylus_ProductAttachments – Analytics CSV export.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Analytics;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RawFactory;
use SMCstylus\ProductAttachments\Model\Analytics\Report;

/** The numbers of the current filter as one CSV (read only, so GET is fine). */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::analytics';

    public function __construct(Context $context, private readonly Report $report, private readonly RawFactory $raw)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $f = $this->report->filter($this->getRequest());

        // sent from memory: no file is written to var/
        return $this->raw->create()
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8', true)
            ->setHeader('Content-Disposition', sprintf('attachment; filename="attachments-analytics-%s_%s.csv"', $f['from'], $f['to']), true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setContents($this->report->csv($f, $this->report->run($f, 1000)));
    }
}
