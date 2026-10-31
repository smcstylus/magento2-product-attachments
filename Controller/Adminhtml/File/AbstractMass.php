<?php
/**
 * SMCstylus_ProductAttachments – Mass action base.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\File;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Grid\CollectionFactory;

/** Selected rows, or "select all" resolved through the grid's own filters minus the excluded rows. */
abstract class AbstractMass extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::manage';

    public function __construct(
        Context $context,
        protected readonly AttachmentRepository $repository,
        private readonly CollectionFactory $collections
    ) {
        parent::__construct($context);
    }

    /** @return int[] */
    protected function ids(): array
    {
        $req = $this->getRequest();
        $selected = $req->getParam('selected');
        $filters = $req->getParam('filters', []);

        return $this->resolve(is_array($selected) ? $selected : null, $req->getParam('excluded'), is_array($filters) ? $filters : [], (string)$req->getParam('search', ''));
    }

    /**
     * "Selected" ids, or select-all: the grid's filters plus its keyword search, minus the excluded ids.
     *
     * @param mixed $excluded 'false' (nothing excluded) or an array of ids
     * @return int[]
     */
    public function resolve(?array $selected, $excluded, array $filters, string $search): array
    {
        if ($selected !== null) {
            return array_values(array_unique(array_map('intval', $selected)));
        }
        if ($excluded !== 'false' && !is_array($excluded)) {
            return [];
        }
        $collection = $this->collections->create()->applyFilters($filters);
        if (trim($search) !== '') {
            $collection->searchText($search);
        }
        $all = array_map('intval', $collection->getAllIds());

        return array_values(array_diff($all, array_map('intval', is_array($excluded) ? $excluded : [])));
    }

    protected function back()
    {
        return $this->resultRedirectFactory->create()->setPath('*/*/');
    }
}
