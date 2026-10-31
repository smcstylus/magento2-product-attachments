<?php
/**
 * SMCstylus_ProductAttachments – Mass delete.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

class MassDelete extends AbstractMass
{
    public function execute()
    {
        $done = 0;
        foreach ($this->ids() as $id) {
            try {
                $this->repository->delete($id);
                $done++;
            } catch (\Exception $e) {
                $this->messageManager->addErrorMessage($e->getMessage());
            }
        }
        $done ? $this->messageManager->addSuccessMessage(__('%1 file(s) deleted.', $done))
            : $this->messageManager->addNoticeMessage(__('Nothing deleted.'));

        return $this->back();
    }
}
