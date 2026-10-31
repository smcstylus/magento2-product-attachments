<?php
/**
 * SMCstylus_ProductAttachments – Files that would become public when their only customer group is deleted.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Plugin;

use Magento\Customer\Model\ResourceModel\Group;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Model\AbstractModel;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;

/**
 * The group row cascades away and an empty group list means "all groups", so a file restricted to the deleted group
 * would turn public. Such files are deactivated and flagged for review first. Every delete path (repository, admin)
 * ends in this resource model.
 */
class ProtectGroupDelete
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly AttachmentRepository $repository,
        private readonly LoggerManager $loggers
    ) {
    }

    public function beforeDelete(Group $subject, AbstractModel $group): array
    {
        try {
            $db = $this->resource->getConnection();
            $t = $this->resource->getTableName('smcstylus_attachment_group');
            $gid = (int)$group->getId();
            $ids = array_map('intval', $db->fetchCol(
                "SELECT attachment_id FROM $t WHERE customer_group_id = ? AND attachment_id NOT IN (SELECT attachment_id FROM $t WHERE customer_group_id <> ?)",
                [$gid, $gid]
            ));
            if ($ids) {
                $db->update($this->resource->getTableName('smcstylus_attachment'), ['needs_review' => 1], ['attachment_id IN (?)' => $ids]);
                $this->repository->setActive($ids, false);
                $this->loggers->getForModule('SMCstylus_ProductAttachments')
                    ->warning('Customer group ' . $gid . ' deleted: attachments deactivated for review: ' . implode(',', $ids));
            }
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Group delete guard failed: ' . $e->getMessage());
        }

        return [$group];
    }
}
