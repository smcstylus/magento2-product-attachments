<?php
/**
 * SMCstylus_ProductAttachments – Order page and email.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Order;

use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\OrderFiles;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/**
 * Files of one ordered item, shown under the item (child of the item renderer's additional.product.info block).
 * data "mode": order (customer account page, gated by show_on_order) or email (gated by show_in_email).
 */
class Attachments extends Template
{
    protected $_template = 'SMCstylus_ProductAttachments::order/attachments.phtml';

    public function __construct(
        Context $context,
        private readonly OrderFiles $orderFiles,
        private readonly Config $config,
        private readonly HttpContext $httpContext,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /** @return list<array{title: ?string, items: list<array>}> */
    public function sections(): array
    {
        $isEmail = $this->getData('mode') === 'email';
        $item = $this->getParentBlock() ? $this->getParentBlock()->getItem() : null;
        if (!$item || !$this->config->isEnabled() || !($isEmail ? $this->config->isShowInEmail() : $this->config->isShowOnOrder())) {
            return [];
        }
        $order = $item->getOrder();
        // an email is for the buyer's group, the account page for whoever is looking at it; the order's store for both
        $group = $isEmail ? (int)$order->getCustomerGroupId() : (int)$this->httpContext->getValue(CustomerContext::CONTEXT_GROUP);
        $store = (int)$order->getStoreId();
        $tabGroups = $this->config->getTabGroups();
        if ($tabGroups !== [] && !in_array($group, $tabGroups, true)) {
            return [];
        }

        return $this->orderFiles->forItem($item, $group, $store);
    }

    public function link(array $item): string
    {
        $parent = $this->getParentBlock()->getItem();
        $url = $this->_storeManager->getStore((int)$parent->getOrder()->getStoreId())->getBaseUrl();

        return $this->orderFiles->url($url, $item, (int)$parent->getProductId());
    }

    public function size(array $item): string
    {
        return ProductFiles::humanSize((int)$item['size']);
    }

    public function showSize(): bool
    {
        return $this->config->isShowSize((int)$this->getParentBlock()->getItem()->getOrder()->getStoreId());
    }
}
