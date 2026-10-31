<?php
/**
 * SMCstylus_ProductAttachments – Mass deactivate.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

class MassDeactivate extends AbstractMass
{
    public function execute()
    {
        $ids = $this->ids();
        $this->repository->setActive($ids, false);
        $ids ? $this->messageManager->addSuccessMessage(__('%1 file(s) deactivated.', count($ids)))
            : $this->messageManager->addNoticeMessage(__('Nothing selected.'));

        return $this->back();
    }
}
