<?php
/**
 * SMCstylus_ProductAttachments – Amasty reader (read only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Import\Amasty;

use Magento\Framework\App\ResourceConnection;

/** SELECTs on the Amasty tables. Nothing here ever writes to them. */
class Reader
{
    private const REQUIRED = ['amasty_file', 'amasty_file_store', 'amasty_file_store_product'];

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function isAvailable(): bool
    {
        foreach (self::REQUIRED as $t) {
            if (!$this->has($t)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{files: int, products: int, downloads: int} cheap COUNT queries, no file is touched */
    public function counts(): array
    {
        $db = $this->resource->getConnection();
        $n = fn(string $sql): int => $this->isAvailable() ? (int)$db->fetchOne($sql) : 0;
        $t = fn(string $name): string => $this->resource->getTableName($name);

        return [
            'files' => $n('SELECT COUNT(*) FROM ' . $t('amasty_file')),
            'products' => $n('SELECT COUNT(DISTINCT product_id) FROM ' . $t('amasty_file_store_product')),
            'downloads' => $this->downloadCount(),
        ];
    }

    /** @return array<int, array> file_id => row, optionally only some ids */
    public function files(array $ids = []): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('amasty_file'))->order('file_id');
        $ids && $select->where('file_id IN (?)', array_map('intval', $ids));
        $out = [];
        foreach ($db->fetchAll($select) as $r) {
            $out[(int)$r['file_id']] = $r;
        }

        return $out;
    }

    /** @return array<int, array<int, array>> file_id => store_id => row */
    public function storeRows(): array
    {
        $out = [];
        foreach ($this->rows('amasty_file_store', 'file_store_id') as $r) {
            $out[(int)$r['file_id']][(int)$r['store_id']] = $r;
        }

        return $out;
    }

    /** @return array[] product link rows, store 0 first */
    public function productLinks(): array
    {
        return $this->rows('amasty_file_store_product', 'store_id, file_store_product_id');
    }

    /** @return array<int, array<int, int[]>> file_id => store_id => customer group ids (NULL rows left out) */
    public function groups(): array
    {
        if (!$this->has('amasty_file_store_customer_group')) {
            return [];
        }
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['g' => $this->resource->getTableName('amasty_file_store_customer_group')], ['customer_group_id'])
            ->join(['s' => $this->resource->getTableName('amasty_file_store')], 's.file_store_id = g.file_store_id', ['file_id', 'store_id'])
            ->where('g.customer_group_id IS NOT NULL');
        $out = [];
        foreach ($db->fetchAll($select) as $r) {
            $out[(int)$r['file_id']][(int)$r['store_id']][] = (int)$r['customer_group_id'];
        }

        return $out;
    }

    /** @return array{rows: int, category0: int, products: int} category links, which are never imported */
    public function categoryLinks(): array
    {
        $db = $this->resource->getConnection();
        $count = function (string $table, string $where = '1 = 1') use ($db): int {
            return $this->has($table) ? (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $this->resource->getTableName($table) . ' WHERE ' . $where) : 0;
        };

        return [
            'rows' => $count('amasty_file_store_category'),
            'category0' => $count('amasty_file_store_category', 'category_id = 0'),
            'products' => $count('amasty_file_store_category_product'),
        ];
    }

    /** @return array[] active icons with their extensions: icon_id, filetype, image, extensions[] */
    public function icons(): array
    {
        if (!$this->has('amasty_file_icon') || !$this->has('amasty_file_icon_extension')) {
            return [];
        }
        $icons = [];
        foreach ($this->rows('amasty_file_icon', 'icon_id') as $r) {
            if ((int)$r['is_active']) {
                $icons[(int)$r['icon_id']] = $r + ['extensions' => []];
            }
        }
        foreach ($this->rows('amasty_file_icon_extension', 'extension_id') as $r) {
            if (isset($icons[(int)$r['icon_id']])) {
                $icons[(int)$r['icon_id']]['extensions'][] = (string)$r['extension'];
            }
        }

        return $icons;
    }

    public function downloadCount(array $fileIds = []): int
    {
        if (!$this->has('amasty_file_report')) {
            return 0;
        }
        $db = $this->resource->getConnection();
        $select = $db->select()->from($this->resource->getTableName('amasty_file_report'), 'COUNT(*)');
        $fileIds && $select->where('file_id IN (?)', array_map('intval', $fileIds));

        return (int)$db->fetchOne($select);
    }

    /** @return array<int, int> file_id => report rows */
    public function downloadCounts(): array
    {
        if (!$this->has('amasty_file_report')) {
            return [];
        }
        $db = $this->resource->getConnection();

        return array_map('intval', $db->fetchPairs('SELECT file_id, COUNT(*) FROM ' . $this->resource->getTableName('amasty_file_report') . ' GROUP BY file_id'));
    }

    /** @return array[] report rows of one file */
    public function downloads(int $fileId): array
    {
        if (!$this->has('amasty_file_report')) {
            return [];
        }
        $db = $this->resource->getConnection();

        return $db->fetchAll($db->select()->from($this->resource->getTableName('amasty_file_report'))
            ->where('file_id = ?', $fileId)->order('item_id'));
    }

    /** @return string[] every amasty_file* table that exists */
    public function tables(): array
    {
        $db = $this->resource->getConnection();
        $names = $db->fetchCol('SHOW TABLES LIKE ' . $db->quote('amasty\\_file%'));
        sort($names);

        return $names;
    }

    private function has(string $table): bool
    {
        return $this->resource->getConnection()->isTableExists($this->resource->getTableName($table));
    }

    private function rows(string $table, string $order): array
    {
        $db = $this->resource->getConnection();

        return $db->fetchAll('SELECT * FROM ' . $this->resource->getTableName($table) . ' ORDER BY ' . $order);
    }
}
