<?php
/**
 * SMCstylus_ProductAttachments – Rules after a mass attribute update.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Catalog\Model\Product\Action;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\RuleMaterializer;

/** The mass "Update attributes" (also run by the queue consumer) changes values without a product save event. */
class RefreshRulesOnMassUpdate
{
    public function __construct(private readonly RuleMaterializer $materializer, private readonly LoggerManager $loggers)
    {
    }

    public function afterUpdateAttributes(Action $subject, $result, $productIds)
    {
        try {
            $this->materializer->refreshProducts((array)$productIds);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Rule refresh on mass update failed: ' . $e->getMessage());
        }

        return $result;
    }
}
