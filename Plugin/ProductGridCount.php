<?php
/**
 * SMCstylus_ProductAttachments – Product grid: attachments count.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Catalog\Ui\DataProvider\Product\ProductDataProvider;
use Magento\Framework\App\ResourceConnection;

/** Adds the number of files shown for each listed product (manual and rule links, a file counted once), one query per page. Only ACTIVE files are counted, as the tab shows only those. */
class ProductGridCount
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function afterGetData(ProductDataProvider $subject, array $result): array
    {
        $counts = $this->counts(array_column($result['items'] ?? [], 'entity_id'));
        foreach ($result['items'] ?? [] as $i => $item) {
            $result['items'][$i]['smc_attachments'] = $counts[(int)$item['entity_id']] ?? 0;
        }

        return $result;
    }

    /** @return array<int, int> product id => number of distinct active files (manual and rule links) */
    public function counts(array $ids): array
    {
        $ids = array_map('intval', $ids);
        if (!$ids) {
            return [];
        }
        $db = $this->resource->getConnection();
        $manual = $this->resource->getTableName('smcstylus_attachment_product');
        $rule = $this->resource->getTableName('smcstylus_attachment_rule_product');
        $in = $db->quoteInto('product_id IN (?)', $ids);

        $att = $this->resource->getTableName('smcstylus_attachment');

        return array_map('intval', $db->fetchPairs("SELECT u.product_id, COUNT(*) FROM (SELECT product_id, attachment_id FROM $manual WHERE $in"
            . " UNION SELECT product_id, attachment_id FROM $rule WHERE $in) u"
            . " JOIN $att a ON a.attachment_id = u.attachment_id AND a.is_active = 1 GROUP BY u.product_id"));
    }
}
