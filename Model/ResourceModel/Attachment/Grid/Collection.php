<?php
/**
 * SMCstylus_ProductAttachments – Files grid collection.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Grid;

use Magento\Framework\App\ObjectManager;
use SMCstylus\ProductAttachments\Model\Download\DbTime;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Collection as Base;

/**
 * Files grid rows: label (default store view), customer groups, product count and download total come from
 * subselects in the one query, so the page never runs a query per row.
 */
class Collection extends Base
{
    private const LABEL = "COALESCE(NULLIF(s0.label, ''), main_table.code)";

    protected function _initSelect()
    {
        parent::_initSelect();
        $r = $this->getResource();
        $label = self::LABEL;
        $products = '(SELECT COUNT(DISTINCT p.product_id) FROM ' . $r->getTable('smcstylus_attachment_product') . ' p WHERE p.attachment_id = main_table.attachment_id)';
        $downloads = '((SELECT IFNULL(SUM(dd.`count`), 0) FROM ' . $r->getTable('smcstylus_attachment_download_daily') . ' dd WHERE dd.attachment_id = main_table.attachment_id)'
            . ' + (SELECT COUNT(*) FROM ' . $r->getTable('smcstylus_attachment_download') . ' d WHERE d.attachment_id = main_table.attachment_id'
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $r->getTable('smcstylus_attachment_download_daily') . ' dx'
            . ' WHERE dx.attachment_id = d.attachment_id AND dx.day = DATE(d.created_at))))';   // raw rows of days not aggregated yet
        $groups = '(SELECT GROUP_CONCAT(cg.customer_group_code ORDER BY cg.customer_group_id SEPARATOR \', \') FROM '
            . $r->getTable('smcstylus_attachment_group') . ' g JOIN ' . $r->getTable('customer_group') . ' cg ON cg.customer_group_id = g.customer_group_id'
            . ' WHERE g.attachment_id = main_table.attachment_id)';
        $this->getSelect()
            ->joinLeft(['s0' => $r->getTable('smcstylus_attachment_store')], 's0.attachment_id = main_table.attachment_id AND s0.store_id = 0', [])
            ->columns(['label' => new \Zend_Db_Expr($label), 'products_count' => new \Zend_Db_Expr($products),
                'downloads' => new \Zend_Db_Expr($downloads), 'groups' => new \Zend_Db_Expr($groups)]);
        $this->addFilterToMap('label', new \Zend_Db_Expr($label));
        $this->addFilterToMap('products_count', new \Zend_Db_Expr($products));
        $this->addFilterToMap('downloads', new \Zend_Db_Expr($downloads));
        $this->addFilterToMap('attachment_id', 'main_table.attachment_id');
        $this->addFilterToMap('code', 'main_table.code');
        $this->addFilterToMap('type', 'main_table.type');
        $this->addFilterToMap('ext', 'main_table.ext');
        $this->addFilterToMap('is_active', 'main_table.is_active');
        $this->addFilterToMap('needs_review', 'main_table.needs_review');

        return $this;
    }

    /** The downloads subselect cuts UTC days: both queries run inside the pinned session zone. */
    public function load($printQuery = false, $logQuery = false)
    {
        if (!$this->isLoaded()) {
            $this->utc(fn() => parent::load($printQuery, $logQuery));
        }

        return $this;
    }

    public function getSize()
    {
        return $this->_totalRecords === null ? $this->utc(fn() => parent::getSize()) : (int)$this->_totalRecords;
    }

    // ponytail: ObjectManager lookup, a collection constructor is the framework's to change
    private function utc(callable $fn): mixed
    {
        return ObjectManager::getInstance()->get(DbTime::class)->utc($fn);
    }

    /** Full-text box: code or label contains the text. */
    public function searchText(string $text): self
    {
        $like = '%' . addcslashes(trim($text, " \t%"), '%_\\') . '%';
        $db = $this->getConnection();
        $this->getSelect()->where($db->quoteInto('main_table.code LIKE ?', $like) . ' OR ' . $db->quoteInto(self::LABEL . ' LIKE ?', $like));

        return $this;
    }

    /**
     * The grid's own filters (also used to resolve "select all" in mass actions).
     *
     * @param array<string, mixed> $filters
     */
    public function applyFilters(array $filters): self
    {
        foreach ($filters as $field => $value) {
            if (!is_scalar($value) || $value === '') {
                continue;
            }
            if ($field === 'fulltext') {
                $this->searchText((string)$value);
            } elseif (in_array($field, ['code', 'label', 'ext'], true)) {
                $this->addFieldToFilter($field, ['like' => '%' . addcslashes(trim((string)$value, '%'), '%_\\') . '%']);
            } elseif (in_array($field, ['type', 'is_active', 'needs_review'], true)) {
                $this->addFieldToFilter($field, ['eq' => $value]);
            }
        }

        return $this;
    }
}
