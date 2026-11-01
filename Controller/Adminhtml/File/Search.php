<?php
/**
 * SMCstylus_ProductAttachments – Product search for the picker.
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
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\MainCore\Model\Db\LikeEscape;

class Search extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(Context $context, private readonly JsonFactory $json, private readonly CollectionFactory $products)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $q = trim((string)$this->getRequest()->getParam('q'));
        $rows = [];
        if (mb_strlen($q) >= 2) {
            $like = LikeEscape::contains($q);
            $c = $this->products->create()->addAttributeToSelect('name')->setPageSize(15)->setOrder('entity_id', 'DESC');
            $c->addAttributeToFilter([['attribute' => 'sku', 'like' => $like], ['attribute' => 'name', 'like' => $like]]);
            foreach ($c as $p) {
                $rows[] = ['id' => (int)$p->getId(), 'sku' => (string)$p->getSku(), 'name' => (string)$p->getName()];
            }
        }

        return $this->json->create()->setData($rows);
    }
}
