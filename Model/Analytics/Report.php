<?php
/**
 * SMCstylus_ProductAttachments – Analytics queries.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Analytics;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\Download\DbTime;
use SMCstylus\ProductAttachments\Model\Transfer\Exporter;

/**
 * Download numbers for the Analytics page and its CSV. Totals come from the daily table; raw rows are added only for days
 * that have no daily row for that file yet (today, or a night not aggregated), so a purge of old raw rows never lowers them.
 * Days are the UTC calendar days the aggregation writes.
 */
class Report
{
    public const PRESETS = ['7', '30', '90', 'year', 'all', 'custom'];
    private const MAX_DAYS = 3660;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly DbTime $time
    ) {
    }

    /** Filter from the request; unknown or broken values fall back to the defaults (last 30 days, all stores and groups). */
    public function filter(RequestInterface $request): array
    {
        return $this->time->utc(fn() => $this->doFilter($request));
    }

    private function doFilter(RequestInterface $request): array
    {
        $db = $this->resource->getConnection();
        $today = (string)$db->fetchOne('SELECT CURDATE()');
        $preset = (string)$request->getParam('preset', '30');
        $preset = in_array($preset, self::PRESETS, true) ? $preset : '30';
        $from = $to = $today;
        if ($preset === 'custom') {
            $from = $this->date($request->getParam('from')) ?? $this->shift($today, -29);
            $to = $this->date($request->getParam('to')) ?? $today;
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            if ($this->diff($from, $to) > self::MAX_DAYS) {
                $from = $this->shift($to, -self::MAX_DAYS);
            }
        } elseif ($preset === 'year') {
            $from = substr($today, 0, 4) . '-01-01';
        } elseif ($preset === 'all') {
            $first = (string)$db->fetchOne(
                'SELECT LEAST(IFNULL((SELECT MIN(day) FROM ' . $this->t('smcstylus_attachment_download_daily') . "), '9999-12-31'),
                IFNULL((SELECT DATE(MIN(created_at)) FROM " . $this->t('smcstylus_attachment_download') . "), '9999-12-31'))"
            );
            $from = $first ?: $today;
            $from = min($from, $today);
        } else {
            $from = $this->shift($today, 1 - (int)$preset);
        }
        $gran = (string)$request->getParam('gran', 'auto');
        $submitted = (bool)$request->getParam('f');

        return [
            'preset' => $preset, 'from' => $from, 'to' => $to, 'today' => $today,
            'store' => max(0, (int)$request->getParam('store', 0)),
            'group' => (string)$request->getParam('group', '') === '' ? -1 : max(0, (int)$request->getParam('group')),
            'bots' => $submitted ? (bool)$request->getParam('bots') : $this->config->isCountBots(),
            'gran' => in_array($gran, ['day', 'week', 'month'], true) ? $gran : 'auto',
        ];
    }

    /** @return array{series: array, total: int, files: int, bucket: string, tops: array<string, array>} */
    public function run(array $f, int $limit = 20): array
    {
        return $this->time->utc(fn() => $this->doRun($f, $limit));
    }

    private function doRun(array $f, int $limit): array
    {
        $db = $this->resource->getConnection();
        [$src, $bind] = $this->source($f);
        $total = 0;
        $perDay = [];
        foreach ($db->fetchPairs("SELECT day, SUM(cnt) FROM $src s GROUP BY day", $bind) as $day => $n) {
            $perDay[$day] = (int)$n;
            $total += (int)$n;
        }
        $bucket = $this->bucket($f);
        $a = $this->t('smcstylus_attachment');
        $as = $this->t('smcstylus_attachment_store');
        $limit = max(1, $limit);
        $name = (int)$db->fetchOne('SELECT attribute_id FROM ' . $this->t('eav_attribute') . " WHERE attribute_code = 'name' AND entity_type_id =
            (SELECT entity_type_id FROM " . $this->t('eav_entity_type') . " WHERE entity_type_code = 'catalog_product')");
        $pv = $this->t('catalog_product_entity_varchar');

        return [
            'series' => $this->fill($perDay, $f, $bucket),
            'total' => $total,
            'bucket' => $bucket,
            'files' => (int)$db->fetchOne("SELECT COUNT(DISTINCT attachment_id) FROM $src s", $bind),
            'tops' => array_map(static fn(array $rows) => array_map(static fn(array $x) => ['n' => (int)$x['n']] + $x, $rows), [
                'files' => $db->fetchAll("SELECT a.attachment_id, a.code, IFNULL(NULLIF(st.label, ''), a.code) AS label, SUM(s.cnt) AS n
                    FROM $src s JOIN $a a ON a.attachment_id = s.attachment_id
                    LEFT JOIN $as st ON st.attachment_id = a.attachment_id AND st.store_id = 0
                    GROUP BY a.attachment_id, a.code, st.label ORDER BY n DESC, a.code LIMIT $limit", $bind),
                'products' => $db->fetchAll("SELECT p.entity_id, p.sku, IFNULL(v.value, '') AS label, SUM(s.cnt) AS n
                    FROM $src s JOIN {$this->t('catalog_product_entity')} p ON p.entity_id = s.product_id
                    LEFT JOIN $pv v ON v.entity_id = p.entity_id AND v.attribute_id = $name AND v.store_id = 0
                    WHERE s.product_id > 0 GROUP BY p.entity_id, p.sku, v.value ORDER BY n DESC, p.sku LIMIT $limit", $bind),
                'stores' => $db->fetchAll("SELECT s.store_id AS id, IFNULL(st.name, '') AS label, SUM(s.cnt) AS n FROM $src s
                    LEFT JOIN {$this->t('store')} st ON st.store_id = s.store_id GROUP BY s.store_id, st.name ORDER BY n DESC, s.store_id", $bind),
                'groups' => $db->fetchAll("SELECT s.customer_group_id AS id, IFNULL(g.customer_group_code, '') AS label, SUM(s.cnt) AS n FROM $src s
                    LEFT JOIN {$this->t('customer_group')} g ON g.customer_group_id = s.customer_group_id
                    GROUP BY s.customer_group_id, g.customer_group_code ORDER BY n DESC, s.customer_group_id", $bind),
            ]),
        ];
    }

    /** One table: section, name, code or SKU, downloads. Every text cell goes through the formula guard. */
    public function csv(array $f, array $r): string
    {
        $h = fopen('php://temp', 'r+');
        fputcsv($h, ['section', 'name', 'code_or_sku', 'downloads'], ',', '"', '');
        $row = static fn(string $s, string $n, string $c, int $d) => fputcsv($h, [$s, Exporter::safe($n), Exporter::safe($c), $d], ',', '"', '');
        $row('period', $f['from'] . ' / ' . $f['to'] . ($f['bots'] ? ' ' . __('(with robots)') : ''), '', (int)$r['total']);
        foreach ($r['series'] as $p) {
            $row($r['bucket'], $p['label'], '', $p['n']);
        }
        foreach ($r['tops']['files'] as $x) {
            $row('file', (string)$x['label'], (string)$x['code'], (int)$x['n']);
        }
        foreach ($r['tops']['products'] as $x) {
            $row('product', (string)$x['label'], (string)$x['sku'], (int)$x['n']);
        }
        foreach ($r['tops']['stores'] as $x) {
            $row('store', (string)$x['label'], (string)$x['id'], (int)$x['n']);
        }
        foreach ($r['tops']['groups'] as $x) {
            $row('group', (string)$x['label'], (string)$x['id'], (int)$x['n']);
        }
        rewind($h);

        return "\xEF\xBB\xBF" . stream_get_contents($h);
    }

    /** @return array<int, string> id => name, for the filter */
    public function stores(): array
    {
        return $this->resource->getConnection()->fetchPairs('SELECT store_id, name FROM ' . $this->t('store') . ' WHERE store_id > 0 ORDER BY sort_order, store_id');
    }

    /** @return array<int, string> */
    public function groups(): array
    {
        return $this->resource->getConnection()->fetchPairs('SELECT customer_group_id, customer_group_code FROM ' . $this->t('customer_group') . ' ORDER BY customer_group_id');
    }

    /** day / week / month: chosen, or from the length of the range (up to 45 days / 200 days / more). */
    public function bucket(array $f): string
    {
        if ($f['gran'] !== 'auto') {
            return $f['gran'];
        }
        $days = $this->diff($f['from'], $f['to']) + 1;

        return $days <= 45 ? 'day' : ($days <= 200 ? 'week' : 'month');
    }

    /** Derived table: daily rows + raw rows of days without a daily row for the file, both filtered the same way. */
    private function source(array $f): array
    {
        $dl = $this->t('smcstylus_attachment_download');
        $dy = $this->t('smcstylus_attachment_download_daily');
        $w = [];
        $bind = [];
        if (!$f['bots']) {
            $w[] = "agent_class <> 'bot'";
        }
        if ($f['store'] > 0) {
            $w[] = 'store_id = ?';
            $bind[] = $f['store'];
        }
        if ($f['group'] >= 0) {
            $w[] = 'customer_group_id = ?';
            $bind[] = $f['group'];
        }
        $extra = $w ? ' AND ' . implode(' AND ', $w) : '';
        $extraRaw = $w ? ' AND ' . implode(' AND ', array_map(static fn($c) => 'r.' . $c, $w)) : '';
        $sql = "(SELECT day, attachment_id, product_id, store_id, customer_group_id, `count` AS cnt FROM $dy
                WHERE day BETWEEN ? AND ?$extra
            UNION ALL
            SELECT DATE(r.created_at), r.attachment_id, IFNULL(r.product_id, 0), r.store_id, r.customer_group_id, COUNT(*)
                FROM $dl r WHERE r.created_at >= ? AND r.created_at < DATE_ADD(?, INTERVAL 1 DAY)$extraRaw
                AND NOT EXISTS (SELECT 1 FROM $dy d WHERE d.day = DATE(r.created_at) AND d.attachment_id = r.attachment_id)
                GROUP BY DATE(r.created_at), r.attachment_id, IFNULL(r.product_id, 0), r.store_id, r.customer_group_id)";

        return [$sql, array_merge([$f['from'], $f['to']], $bind, [$f['from'], $f['to']], $bind)];
    }

    /** @return array<int, array{key: string, label: string, n: int}> one point per bucket, empty buckets as 0 */
    private function fill(array $perDay, array $f, string $bucket): array
    {
        $out = [];
        for ($d = $f['from']; $d <= $f['to']; $d = $this->shift($d, 1)) {
            $k = $bucket === 'month' ? substr($d, 0, 7) : ($bucket === 'week' ? $this->shift($d, -((int)date('N', strtotime($d)) - 1)) : $d);
            $out[$k] ??= ['key' => $k, 'label' => $k, 'n' => 0];
            $out[$k]['n'] += $perDay[$d] ?? 0;
        }

        return array_values($out);
    }

    private function date(mixed $v): ?string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$v, new \DateTimeZone('UTC'));

        return $d && $d->format('Y-m-d') === (string)$v ? (string)$v : null;
    }

    private function shift(string $day, int $n): string
    {
        return gmdate('Y-m-d', strtotime($day . ' UTC') + $n * 86400);
    }

    private function diff(string $a, string $b): int
    {
        return (int)round((strtotime($b . ' UTC') - strtotime($a . ' UTC')) / 86400);
    }

    private function t(string $table): string
    {
        return $this->resource->getTableName($table);
    }
}
