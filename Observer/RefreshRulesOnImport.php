<?php
/**
 * SMCstylus_ProductAttachments – Rules after a product import.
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
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\RuleMaterializer;

/** catalog_product_import_bunch_save_after: the products of the imported bunch are re-evaluated. */
class RefreshRulesOnImport implements ObserverInterface
{
    public function __construct(private readonly RuleMaterializer $materializer, private readonly AttachmentRepository $repository, private readonly LoggerManager $loggers)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            $skus = [];
            foreach ((array)$observer->getEvent()->getData('bunch') as $row) {
                isset($row['sku']) && $skus[] = (string)$row['sku'];
            }
            $skus && $this->materializer->refreshProducts(array_values($this->repository->productIdsBySku($skus)['ids']));
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh on import failed: ' . $e->getMessage());
        }
    }
}
