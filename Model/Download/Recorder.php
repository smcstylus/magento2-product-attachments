<?php
/**
 * SMCstylus_ProductAttachments – Download log.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Attachment;

/** One row per served download; no IP, never throws. */
class Recorder
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AgentClassifier $classifier,
        private readonly LoggerManager $loggerManager
    ) {
    }

    public function record(Attachment $a, ?int $productId, int $storeId, int $groupId, ?int $customerId, string $userAgent): void
    {
        try {
            $db = $this->resource->getConnection();
            $id = (int)$a->getId();
            $linked = $productId !== null && (bool)$db->fetchOne(
                'SELECT 1 FROM ' . $this->resource->getTableName('smcstylus_attachment_product') . ' WHERE attachment_id = ? AND product_id = ?'
                . ' UNION SELECT 1 FROM ' . $this->resource->getTableName('smcstylus_attachment_rule_product') . ' WHERE attachment_id = ? AND product_id = ?',
                [$id, $productId, $id, $productId]
            );
            $db->insert($this->resource->getTableName('smcstylus_attachment_download'), [
                'attachment_id' => $id,
                'product_id' => $linked ? $productId : null,
                'store_id' => $storeId,
                'customer_group_id' => $groupId,
                'customer_id' => $customerId,
                'agent_class' => $this->classifier->classify($userAgent),
                'created_at' => new \Zend_Db_Expr('NOW()'), // TIMESTAMP: the instant is zone-independent (day cuts are pinned to UTC on read, see DbTime)
            ]);
        } catch (\Throwable $e) {
            try {
                $this->loggerManager->getForModule('SMCstylus_ProductAttachments')->error('Download not recorded: ' . $e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }
    }
}
