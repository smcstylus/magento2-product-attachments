<?php
/**
 * SMCstylus_ProductAttachments – Attachment resource model.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\ResourceModel;

use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Attachment extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init('smcstylus_attachment', 'attachment_id');
    }

    protected function _beforeSave(AbstractModel $object)
    {
        // the database owns both timestamps
        $object->unsetData('created_at')->unsetData('updated_at');

        return parent::_beforeSave($object);
    }

    /**
     * Writes the child rows the repository queued in "pending_links" (replace-all), inside the save transaction.
     * Without that key the children are left alone.
     */
    protected function _afterSave(AbstractModel $object)
    {
        $links = $object->getData('pending_links');
        if (is_array($links)) {
            $db = $this->getConnection();
            $id = (int)$object->getId();
            foreach (['store' => 'stores', 'group' => 'groups', 'product' => 'products'] as $suffix => $key) {
                $table = $this->getTable('smcstylus_attachment_' . $suffix);
                $db->delete($table, ['attachment_id = ?' => $id]);
                $rows = $links[$key] ?? [];
                $rows && $db->insertMultiple($table, array_map(static fn(array $r) => ['attachment_id' => $id] + $r, $rows));
            }
            $object->unsetData('pending_links');
        }

        return parent::_afterSave($object);
    }

    protected function _afterLoad(AbstractModel $object)
    {
        $db = $this->getConnection();
        $id = (int)$object->getId();
        $stores = [];
        foreach ($db->fetchAll($db->select()->from($this->getTable('smcstylus_attachment_store'))->where('attachment_id = ?', $id)) as $r) {
            $stores[(int)$r['store_id']] = [
                'label' => $r['label'],
                'filename' => $r['filename'],
                'is_visible' => $r['is_visible'] === null ? null : (bool)$r['is_visible'],
            ];
        }
        ksort($stores);
        $object->setData('store_values', $stores);
        $object->setData('group_ids', array_map('intval', $db->fetchCol(
            $db->select()->from($this->getTable('smcstylus_attachment_group'), 'customer_group_id')
                ->where('attachment_id = ?', $id)->order('customer_group_id')
        )));
        $products = $links = [];
        foreach ($db->fetchAll(
            $db->select()->from($this->getTable('smcstylus_attachment_product'), ['product_id', 'store_id', 'position'])
                ->where('attachment_id = ?', $id)->order('position')->order('product_id')->order('store_id')
        ) as $r) {
            $links[(int)$r['product_id']][(int)$r['store_id']] = (int)$r['position'];
            $products[(int)$r['product_id']] ??= (int)$r['position'];
        }
        $object->setData('product_links', $links);
        $object->setData('product_positions', $products);

        return parent::_afterLoad($object);
    }
}
