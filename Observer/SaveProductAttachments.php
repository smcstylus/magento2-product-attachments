<?php
/**
 * SMCstylus_ProductAttachments – Save the product form section.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Observer;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;

/**
 * catalog_product_save_after (admin): applies the "Attachments" section of the product form, only when it was changed
 * (the field carries a JSON payload then, nothing otherwise) and the admin may edit files. A failure here never
 * fails the product save: it is logged and reported as a warning.
 */
class SaveProductAttachments implements ObserverInterface
{
    public function __construct(
        private readonly AttachmentRepository $repository,
        private readonly AuthorizationInterface $authorization,
        private readonly ManagerInterface $messages,
        private readonly LoggerManager $loggers
    ) {
    }

    public function execute(Observer $observer): void
    {
        $product = $observer->getEvent()->getProduct();
        $raw = $product->getData('smc_attachments');
        if (!is_string($raw) || trim($raw) === '' || !$this->authorization->isAllowed('SMCstylus_ProductAttachments::files')) {
            return;
        }
        try {
            $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            $items = [];
            foreach ((array)($payload['items'] ?? []) as $row) {
                $id = (int)($row['id'] ?? 0);
                // one row per file and store view (0 = all); a repeated pair keeps its last position
                $id > 0 && $items[$id][max(0, (int)($row['store'] ?? 0))] = (int)($row['position'] ?? 0);
            }
            $this->repository->syncProduct((int)$product->getId(), $items);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Product attachments not saved: ' . $e->getMessage(), ['product_id' => $product->getId()]);
            $this->messages->addWarningMessage(__('The product was saved, but its attachments were not.'));
        }
    }
}
