<?php
/**
 * SMCstylus_ProductAttachments – Sections admin block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Section;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\ProductAttachments\Model\SectionRepository;

class Index extends Template
{
    public function __construct(Context $context, private readonly SectionRepository $sections, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function rows(): array
    {
        return $this->sections->getList();
    }

    /** The section being edited (?id=), or an empty one. */
    public function current(): array
    {
        return $this->sections->get((int)$this->getRequest()->getParam('id')) ?? ['id' => 0, 'code' => '', 'position' => 0, 'titles' => []];
    }

    /** @return array<int, string> store id => "Website / Store / View" for every store view */
    public function stores(): array
    {
        $out = [];
        foreach ($this->_storeManager->getStores() as $store) {
            $out[(int)$store->getId()] = $store->getWebsite()->getName() . ' / ' . $store->getName();
        }

        return $out;
    }
}
