<?php
/**
 * SMCstylus_ProductAttachments – Daily download totals and raw-row retention.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductAttachments\Model\Config;

/**
 * Raw rows -> one daily row per (day, file, product, store, group, agent class). A day is a UTC day (DbTime pins the session
 * zone around every query that cuts days). Today is never aggregated (still filling), and a day is recomputed from its raw rows
 * with an upsert, so running it again changes nothing. Purge deletes whole days only, and only after aggregating them, so a
 * later recount of a day that still has raw rows can never lower a total.
 */
class Aggregator
{
    private const PURGE_BATCH = 10000;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly DbTime $time
    ) {
    }

    /**
     * Runs month by month so the first full aggregation of a big table stays in small statements.
     *
     * @param string|null $from first day (YYYY-MM-DD), default the oldest raw row
     * @param string|null $to last day, default yesterday; never later than yesterday
     * @param int[]|null $attachmentIds restrict to these files
     * @return int MySQL affected rows: inserted rows plus changed rows (updated rows count twice, unchanged rows 0)
     */
    public function aggregate(?string $from = null, ?string $to = null, ?array $attachmentIds = null): int
    {
        if ($attachmentIds !== null && !$attachmentIds) {
            return 0;
        }

        return $this->time->utc(function () use ($from, $to, $attachmentIds): int {
            $db = $this->resource->getConnection();
            $d = $this->resource->getTableName('smcstylus_attachment_download');
            $scope = $attachmentIds !== null ? ' AND attachment_id IN (' . implode(',', array_map('intval', $attachmentIds)) . ')' : '';
            $yesterday = (string)$db->fetchOne('SELECT DATE_SUB(CURDATE(), INTERVAL 1 DAY)');
            $to = $to === null ? $yesterday : min($to, $yesterday);
            $from ??= (string)$db->fetchOne("SELECT DATE(MIN(created_at)) FROM $d WHERE 1=1$scope");
            $rows = 0;
            for ($start = $from; $start !== '' && $start <= $to; $start = $end) {
                $end = (string)$db->fetchOne('SELECT DATE_ADD(?, INTERVAL 1 MONTH)', [$start]);   // exclusive
                $rows += $db->query("INSERT INTO {$this->resource->getTableName('smcstylus_attachment_download_daily')}
                    (day, attachment_id, product_id, store_id, customer_group_id, agent_class, `count`)
                    SELECT DATE(created_at), attachment_id, IFNULL(product_id, 0), store_id, customer_group_id, agent_class, COUNT(*)
                    FROM $d WHERE created_at >= ? AND created_at < LEAST(CURDATE(), ?, DATE_ADD(?, INTERVAL 1 DAY))$scope
                    GROUP BY DATE(created_at), attachment_id, IFNULL(product_id, 0), store_id, customer_group_id, agent_class
                    ON DUPLICATE KEY UPDATE `count` = VALUES(`count`)", [$start, $end, $to])->rowCount();
            }

            return $rows;
        });
    }

    /**
     * Nightly: aggregates from the oldest past day that has raw rows but no daily row for the file (the grid's own test), so a
     * missed night, or a gap followed by newer days, is caught up; then purges. Optionally limited to some files (tests).
     */
    public function nightly(?array $attachmentIds = null): void
    {
        $only = $attachmentIds !== null ? ' AND r.attachment_id IN (' . implode(',', array_map('intval', $attachmentIds) ?: [0]) . ')' : '';
        $gap = $this->time->utc(function () use ($only): ?string {
            $d = $this->resource->getTableName('smcstylus_attachment_download');
            $dy = $this->resource->getTableName('smcstylus_attachment_download_daily');

            return $this->resource->getConnection()->fetchOne("SELECT DATE(MIN(r.created_at)) FROM $d r WHERE r.created_at < CURDATE()
                AND NOT EXISTS (SELECT 1 FROM $dy x WHERE x.day = DATE(r.created_at) AND x.attachment_id = r.attachment_id)" . $only) ?: null;
        });
        if ($gap !== null) {
            $this->aggregate($gap, null, $attachmentIds);
        }
        $this->purge(null, $attachmentIds);
    }

    /**
     * Deletes raw rows of whole days older than the retention, after aggregating those days.
     * @param int|null $months default: setting; 0 keeps everything
     * @param int[]|null $attachmentIds restrict to these files
     * @return int raw rows deleted
     */
    public function purge(?int $months = null, ?array $attachmentIds = null): int
    {
        $months ??= $this->config->getRawRetentionMonths();
        if ($months <= 0 || ($attachmentIds !== null && !$attachmentIds)) {
            return 0;
        }

        return $this->time->utc(function () use ($months, $attachmentIds): int {
            $db = $this->resource->getConnection();
            $cutoff = (string)$db->fetchOne('SELECT DATE_SUB(CURDATE(), INTERVAL ? MONTH)', [$months]);   // first day that is kept
            $this->aggregate(null, (string)$db->fetchOne('SELECT DATE_SUB(?, INTERVAL 1 DAY)', [$cutoff]), $attachmentIds);
            $sql = 'DELETE FROM ' . $this->resource->getTableName('smcstylus_attachment_download') . ' WHERE created_at < ?'
                . ($attachmentIds !== null ? ' AND attachment_id IN (' . implode(',', array_map('intval', $attachmentIds)) . ')' : '')
                . ' LIMIT ' . self::PURGE_BATCH;
            $deleted = 0;
            do {
                $n = $db->query($sql, [$cutoff])->rowCount();
                $deleted += $n;
            } while ($n > 0);

            return $deleted;
        });
    }
}
