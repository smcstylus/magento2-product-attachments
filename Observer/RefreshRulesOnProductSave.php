<?php
/**
 * SMCstylus_ProductAttachments – Rules after a product save.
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
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\RuleMaterializer;

/** catalog_product_save_after: the saved product is re-evaluated against the active rules. */
class RefreshRulesOnProductSave implements ObserverInterface
{
    public function __construct(private readonly RuleMaterializer $materializer, private readonly LoggerManager $loggers)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $this->materializer->refreshProducts([(int)$observer->getEvent()->getProduct()->getId()]);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh on product save failed: ' . $e->getMessage());
        }
    }
}
