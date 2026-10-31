<?php
/**
 * SMCstylus_ProductAttachments – Mass activate.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

class MassActivate extends AbstractMass
{
    public function execute()
    {
        $ids = $this->ids();
        $this->repository->setActive($ids, true);
        $ids ? $this->messageManager->addSuccessMessage(__('%1 file(s) activated.', count($ids)))
            : $this->messageManager->addNoticeMessage(__('Nothing selected.'));

        return $this->back();
    }
}
