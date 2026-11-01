<?php
/**
 * SMCstylus_ProductAttachments – Copy manual links when a product is duplicated.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Copier;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\PageCleaner;

/** The copy gets the same hand-made links (with store views and positions); rule links are recomputed when the copy is saved. */
class CopyLinksOnDuplicate
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly PageCleaner $pages,
        private readonly LoggerManager $loggerManager
    ) {
    }

    /** Never breaks the product copy: a failure is logged and the copy simply has no attachment links. */
    public function afterCopy(Copier $subject, Product $result, Product $product): Product
    {
        try {
            $table = $this->resource->getTableName('smcstylus_attachment_product');
            $this->resource->getConnection()->query(
                "INSERT IGNORE INTO $table (attachment_id, product_id, store_id, position) SELECT attachment_id, ?, store_id, position FROM $table WHERE product_id = ?",
                [(int)$result->getId(), (int)$product->getId()]
            );
            $this->pages->clean([(int)$result->getId()]);
        } catch (\Throwable $e) {
            try {
                $this->loggerManager->getForModule('SMCstylus_ProductAttachments')->error('Attachment links not copied: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }

        return $result;
    }
}
