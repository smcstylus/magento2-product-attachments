<?php
/**
 * SMCstylus_ProductAttachments – Rules after products move in or out of a category.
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

/** catalog_category_change_products: the category page's "Products in Category" grid saves links without saving the products. */
class RefreshRulesOnCategoryProducts implements ObserverInterface
{
    public function __construct(private readonly RuleMaterializer $materializer, private readonly LoggerManager $loggers)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $this->materializer->refreshProducts((array)$observer->getEvent()->getData('product_ids'));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh on category products failed: ' . $e->getMessage());
        }
    }
}
