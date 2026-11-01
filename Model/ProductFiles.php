<?php
/**
 * SMCstylus_ProductAttachments – Files shown for products (tab, order page, emails).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use SMCstylus\ProductAttachments\Model\Download\Responder;

/**
 * Everything a visitor may see for a set of products, in a fixed number of queries (no matter how many files):
 * links (manual + rule-sourced), store values, groups, sections. Visibility is Access::allows, nothing duplicated.
 */
class ProductFiles
{
    /** Cache tag of the module; every shown file also adds smcatt_<attachment id>. */
    public const TAG = 'smcatt';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AttachmentFactory $factory,
        private readonly Access $access,
        private readonly Responder $responder
    ) {
    }

    /**
     * @param int[] $productIds
     * @return array<int, list<array{title: ?string, items: list<array>}>> product id => sections. Unsectioned files come
     *         first (title null), then the sections by position. Inside a section: manual position, manual before
     *         rule-sourced, then label. A file linked both ways shows once, as manual.
     */
    public function forProducts(array $productIds, int $storeId, int $groupId): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (!$productIds) {
            return [];
        }
        $db = $this->resource->getConnection();
        $t = fn(string $n): string => $this->resource->getTableName($n);
        $base = fn(string $link, string $position, int $rule, string $store) => $db->select()
            ->from(['a' => $t('smcstylus_attachment')])
            ->join(['l' => $t($link)], 'l.attachment_id = a.attachment_id', ['product_id', 'position' => new Expression($position),
                'is_rule' => new Expression((string)$rule), 'link_store' => new Expression($store)])
            ->where('l.product_id IN (?)', $productIds)->where('a.is_active = 1');
        $rows = $db->fetchAll($db->select()->union([
            // a hand-made link is for all store views (0) or for one store view
            $base('smcstylus_attachment_product', 'l.position', 0, 'l.store_id')->where('l.store_id IN (?)', [0, $storeId]),
            // a rule's priority orders its files (lower first) among the rule-sourced ones
            $base('smcstylus_attachment_rule_product', '(SELECT r.priority FROM ' . $t('smcstylus_attachment_rule') . ' r WHERE r.rule_id = l.rule_id)', 1, '0'),
        ], Select::SQL_UNION_ALL));

        return $this->assemble($rows, $storeId, $groupId);
    }

    /**
     * Files picked by code and/or section code (the CMS widget), same shape and rules as forProducts under product 0.
     *
     * @param string[] $codes listed order is kept
     * @return list<array{title: ?string, items: list<array>}>
     */
    public function forCodes(array $codes, string $sectionCode, int $storeId, int $groupId): array
    {
        // codes compare case-insensitively (MySQL collation too); max 100 codes, listed order kept, duplicates once
        $codes = array_slice(array_values(array_unique(array_filter(array_map(
            static fn($c) => strtolower(trim((string)$c)), $codes), 'strlen'))), 0, 100);
        $sectionCode = trim($sectionCode);
        if (!$codes && $sectionCode === '') {
            return [];
        }
        $db = $this->resource->getConnection();
        $t = fn(string $n): string => $this->resource->getTableName($n);
        $select = $db->select()->from(['a' => $t('smcstylus_attachment')])->where('a.is_active = 1');
        $conds = [];
        $codes && $conds[] = $db->quoteInto('a.code IN (?)', $codes);
        $sectionCode !== '' && $conds[] = $db->quoteInto('a.section_id = (SELECT section_id FROM ' . $t('smcstylus_attachment_section') . ' WHERE code = ?)', $sectionCode);
        $rows = [];
        foreach ($db->fetchAll($select->where(implode(' OR ', $conds))) as $r) {
            $pos = array_search(strtolower((string)$r['code']), $codes, true);
            // listed codes first, in the listed order; section-only files after them
            $rows[] = $r + ['product_id' => 0, 'position' => $pos === false ? 1000 : $pos, 'is_rule' => 0, 'link_store' => 0];
        }

        return $this->assemble($rows, $storeId, $groupId)[0] ?? [];
    }

    private function assemble(array $rows, int $storeId, int $groupId): array
    {
        if (!$rows) {
            return [];
        }
        $db = $this->resource->getConnection();
        $t = fn(string $n): string => $this->resource->getTableName($n);

        $ids = array_values(array_unique(array_map(static fn($r) => (int)$r['attachment_id'], $rows)));
        $stores = [];
        foreach ($db->fetchAll($db->select()->from($t('smcstylus_attachment_store'))
            ->where('attachment_id IN (?)', $ids)->where('store_id IN (?)', [0, $storeId])) as $r) {
            $stores[(int)$r['attachment_id']][(int)$r['store_id']] = [
                'label' => $r['label'], 'filename' => $r['filename'],
                'is_visible' => $r['is_visible'] === null ? null : (bool)$r['is_visible'],
            ];
        }
        $groups = [];
        foreach ($db->fetchAll($db->select()->from($t('smcstylus_attachment_group'))->where('attachment_id IN (?)', $ids)) as $r) {
            $groups[(int)$r['attachment_id']][] = (int)$r['customer_group_id'];
        }
        $sectionIds = array_values(array_unique(array_filter(array_map(static fn($r) => (int)$r['section_id'], $rows))));
        $sections = [];
        if ($sectionIds) {
            foreach ($db->fetchAll($db->select()->from(['s' => $t('smcstylus_attachment_section')])
                ->joinLeft(['t' => $t('smcstylus_attachment_section_store')], 't.section_id = s.section_id AND t.store_id IN (' . (int)$storeId . ', 0)', ['store_id', 'title'])
                ->where('s.section_id IN (?)', $sectionIds)) as $r) {
                $sid = (int)$r['section_id'];
                $sections[$sid] ??= ['position' => (int)$r['position'], 'title' => (string)$r['code'], 'rank' => -1];
                // the store's own title beats the default one, the default beats the code
                $rank = $r['title'] === null ? -1 : ((int)$r['store_id'] === $storeId ? 2 : 1);
                if ($rank > $sections[$sid]['rank']) {
                    $sections[$sid]['title'] = (string)$r['title'];
                    $sections[$sid]['rank'] = $rank;
                }
            }
        }

        $visible = [];
        $out = [];
        $seen = [];
        // manual first, so it wins the duplicate, and the store view link before the all store views one;
        // between two rule rows of one file the lowest priority wins
        usort($rows, static fn($a, $b) => [$a['is_rule'], -(int)$a['link_store'], $a['is_rule'] ? (int)$a['position'] : 0]
            <=> [$b['is_rule'], -(int)$b['link_store'], $b['is_rule'] ? (int)$b['position'] : 0]);
        foreach ($rows as $r) {
            $aid = (int)$r['attachment_id'];
            $pid = (int)$r['product_id'];
            if (isset($seen[$pid][$aid])) {
                continue;
            }
            $seen[$pid][$aid] = true;
            if (!isset($visible[$aid])) {
                $a = $this->factory->create();
                $a->setData($r);
                $a->setData('store_values', $stores[$aid] ?? []);
                $a->setData('group_ids', $groups[$aid] ?? []);
                $visible[$aid] = $this->access->allows($a, $storeId, $groupId) ? $a : false;
            }
            if (!$visible[$aid]) {
                continue;
            }
            $a = $visible[$aid];
            $sid = $r['section_id'] === null ? 0 : (int)$r['section_id'];
            $out[$pid][$sid][] = [
                'attachment_id' => $aid,
                'token' => $a->getToken(),
                'label' => (string)($a->resolve('label', $storeId) ?: $a->getCode()),
                'name' => $this->responder->downloadName($a, $storeId),
                'type' => $a->getType(),
                'ext' => $a->getType() === 'link' ? 'link' : $a->getExt(),
                'size' => $a->getSize(),
                'mode' => $a->getMode(),
                'position' => (int)$r['position'],
                'rule' => (bool)$r['is_rule'],
            ];
        }

        $result = [];
        foreach ($out as $pid => $bySection) {
            uksort($bySection, static fn($x, $y) => $x === 0 ? ($y === 0 ? 0 : -1) : ($y === 0 ? 1
                : [$sections[$x]['position'] ?? 0, $x] <=> [$sections[$y]['position'] ?? 0, $y]));
            foreach ($bySection as $sid => $items) {
                usort($items, static fn($a, $b) => [$a['rule'], $a['position'], mb_strtolower($a['label'])]
                    <=> [$b['rule'], $b['position'], mb_strtolower($b['label'])]);
                $result[$pid][] = ['title' => $sid ? ($sections[$sid]['title'] ?? null) : null, 'items' => $items];
            }
        }

        return $result;
    }

    /**
     * For the product form: the files linked by hand (one row per store view link, with position) and those a rule
     * adds, whatever their state.
     *
     * @return array{manual: list<array>, rule: list<array>}
     */
    public function adminLists(int $productId): array
    {
        $out = ['manual' => [], 'rule' => []];
        if (!$productId) {
            return $out;
        }
        $db = $this->resource->getConnection();
        $t = fn(string $n): string => $this->resource->getTableName($n);
        $select = fn(string $link, $pos, $store) => $db->select()->from(['a' => $t('smcstylus_attachment')],
            ['id' => 'attachment_id', 'code', 'type', 'ext', 'size', 'is_active'])
            ->join(['l' => $t($link)], 'l.attachment_id = a.attachment_id', ['position' => $pos, 'store' => $store])
            ->joinLeft(['s' => $t('smcstylus_attachment_store')], 's.attachment_id = a.attachment_id AND s.store_id = 0', ['label'])
            ->where('l.product_id = ?', $productId)->order('position')->order('a.attachment_id')->order('store');
        $manual = $select('smcstylus_attachment_product', 'l.position', 'l.store_id');
        foreach (['manual' => $manual, 'rule' => $select('smcstylus_attachment_rule_product', new Expression('0'), new Expression('0'))] as $key => $sel) {
            foreach ($db->fetchAll($sel) as $r) {
                // two rules can add the same file, and a hand-linked file is not repeated as rule-sourced
                if ($key === 'rule' && in_array((int)$r['id'], array_column(array_merge($out['manual'], $out['rule']), 'id'), true)) {
                    continue;
                }
                $out[$key][] = [
                    'id' => (int)$r['id'],
                    'label' => (string)($r['label'] ?: $r['code']),
                    'ext' => $r['type'] === 'link' ? 'link' : (string)$r['ext'],
                    'size' => $r['type'] === 'link' ? '' : self::humanSize((int)$r['size']),
                    'active' => (bool)$r['is_active'],
                    'position' => (int)$r['position'],
                    'store' => (string)(int)$r['store'],
                ];
            }
        }

        return $out;
    }

    /** Public link: /smcfile/get/<token>/<name>?p=<product id>. The name is cosmetic, the token decides. */
    public function url(string $baseUrl, array $item, int $productId): string
    {
        return rtrim($baseUrl, '/') . '/smcfile/get/' . $item['token'] . '/' . rawurlencode($item['name']) . ($productId ? '?p=' . $productId : '');
    }

    public static function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
    }
}
