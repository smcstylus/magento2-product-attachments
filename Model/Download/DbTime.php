<?php
/**
 * SMCstylus_ProductAttachments – UTC day boundaries for download queries.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\ResourceConnection;

/**
 * created_at is a TIMESTAMP: the instant is stored in UTC, but DATE(created_at), CURDATE() and date literals follow the MySQL
 * session time zone. Download days are UTC days, so every query that cuts days runs inside utc(). The previous zone is restored
 * afterwards (the connection is shared with the rest of the request). Writing needs no pinning: NOW() stores the same instant
 * in any zone.
 */
class DbTime
{
    private int $depth = 0;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function utc(callable $fn): mixed
    {
        if ($this->depth++ > 0) {
            try {
                return $fn();
            } finally {
                $this->depth--;
            }
        }
        $db = $this->resource->getConnection();
        $prev = (string)$db->fetchOne('SELECT @@session.time_zone');
        $db->query("SET time_zone = '+00:00'");
        try {
            return $fn();
        } finally {
            $this->depth--;
            $db->query('SET time_zone = ?', [$prev]);
        }
    }
}
