<?php
/**
 * SMCstylus_ProductAttachments – Attachment collection.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\ResourceModel\Attachment;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use SMCstylus\ProductAttachments\Model\Attachment;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment as AttachmentResource;

/**
 * Items carry the main row only; stores, groups and products are loaded by AttachmentRepository::get().
 */
class Collection extends AbstractCollection
{
    protected $_idFieldName = 'attachment_id';

    protected function _construct(): void
    {
        $this->_init(Attachment::class, AttachmentResource::class);
    }
}
