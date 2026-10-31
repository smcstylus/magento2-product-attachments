<?php
/**
 * SMCstylus_ProductAttachments – Product page tab.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Product;

use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\IconRepository;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/**
 * The files of the product being viewed. Used as a layout tab (detailed_info group) and as a content directive
 * ({{block class="SMCstylus\ProductAttachments\Block\Product\Attachments" heading="..."}}). Renders nothing without files.
 * The customer group comes from the HTTP context, the same value the full page cache varies on.
 */
class Attachments extends Template implements IdentityInterface
{
    protected $_template = 'SMCstylus_ProductAttachments::product/attachments.phtml';

    private ?array $sections = null;

    public function __construct(
        Context $context,
        private readonly Registry $registry,
        protected readonly ProductFiles $files,
        protected readonly Config $config,
        protected readonly HttpContext $httpContext,
        private readonly IconRepository $icons,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $storeId = (int)$this->_storeManager->getStore()->getId();
        // the theme reads the tab label and order from the block data
        $this->hasData('title') || $this->setData('title', $this->config->getTabTitle($storeId));
        $this->hasData('priority') || $this->setData('priority', $this->config->getTabPosition() === 'last' ? '99' : '1.5');
    }

    /** @return list<array{title: ?string, items: list<array>}> */
    public function sections(): array
    {
        if ($this->sections === null) {
            $this->sections = [];
            $pid = $this->productId();
            $group = (int)$this->httpContext->getValue(CustomerContext::CONTEXT_GROUP);
            $tabGroups = $this->config->getTabGroups();
            if ($pid && $this->config->isEnabled() && ($tabGroups === [] || in_array($group, $tabGroups, true))) {
                $this->sections = $this->files->forProducts([$pid], (int)$this->_storeManager->getStore()->getId(), $group)[$pid] ?? [];
            }
        }

        return $this->sections;
    }

    public function productId(): int
    {
        $product = $this->registry->registry('current_product');

        return $product instanceof Product ? (int)$product->getId() : 0;
    }

    public function link(array $item): string
    {
        return $this->files->url($this->_storeManager->getStore()->getBaseUrl(), $item, $this->productId());
    }

    public function size(array $item): string
    {
        return ProductFiles::humanSize((int)$item['size']);
    }

    public function showIcon(): bool
    {
        return $this->config->isShowIcon((int)$this->_storeManager->getStore()->getId());
    }

    /** Uploaded icon of the extension, or '' (the template then shows the CSS badge). One query per request. */
    public function iconUrl(string $ext): string
    {
        return $this->icons->getMap()[strtolower($ext)] ?? '';
    }

    public function showSize(): bool
    {
        return $this->config->isShowSize((int)$this->_storeManager->getStore()->getId());
    }

    /** Store, customer group and product: the block stays correct even if a cached parent (block_html) ever holds it. */
    public function getCacheKeyInfo(): array
    {
        return array_merge(parent::getCacheKeyInfo(), [
            'store_' . (int)$this->_storeManager->getStore()->getId(),
            'group_' . (int)$this->httpContext->getValue(CustomerContext::CONTEXT_GROUP),
            'product_' . $this->productId(),
        ]);
    }

    /** The product page (cat_p_<id>), the module tag and one tag per shown file: a change to any of them rebuilds the page. */
    public function getIdentities(): array
    {
        $tags = [ProductFiles::TAG];
        if ($this->productId()) {
            $tags[] = Product::CACHE_TAG . '_' . $this->productId();
        }
        foreach ($this->sections() as $section) {
            foreach ($section['items'] as $item) {
                $tags[] = ProductFiles::TAG . '_' . $item['attachment_id'];
            }
        }

        return $tags;
    }
}
