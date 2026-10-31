<?php
/**
 * SMCstylus_ProductAttachments – settings changed: rebuild the pages that show attachments.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use SMCstylus\ProductAttachments\Model\PageCleaner;

class CleanPagesOnConfig implements ObserverInterface
{
    public function __construct(private readonly PageCleaner $cleaner)
    {
    }

    public function execute(Observer $observer): void
    {
        $this->cleaner->cleanAll();
    }
}
