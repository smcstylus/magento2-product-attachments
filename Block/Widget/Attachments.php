<?php
/**
 * SMCstylus_ProductAttachments – Widget: files by code or section.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Widget;

use Magento\Customer\Model\Context as CustomerContext;
use Magento\Widget\Block\BlockInterface;
use SMCstylus\ProductAttachments\Block\Product\Attachments as ProductAttachments;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/**
 * Files picked by code list and/or section code, same template and rules as the product tab (no product involved).
 */
class Attachments extends ProductAttachments implements BlockInterface
{
    private ?array $list = null;

    public function sections(): array
    {
        return $this->list ??= $this->load();
    }

    private function load(): array
    {
        $group = (int)$this->httpContext->getValue(CustomerContext::CONTEXT_GROUP);
        $tabGroups = $this->config->getTabGroups();

        return $this->config->isEnabled() && ($tabGroups === [] || in_array($group, $tabGroups, true))
            ? $this->files->forCodes(explode(',', mb_substr((string)$this->getData('codes'), 0, 1000)), (string)$this->getData('section'),
                (int)$this->_storeManager->getStore()->getId(), $group)
            : [];
    }

    public function productId(): int
    {
        return 0;
    }

    public function getCacheKeyInfo(): array
    {
        return array_merge(parent::getCacheKeyInfo(), ['codes_' . mb_substr((string)$this->getData('codes'), 0, 1000), 'section_' . $this->getData('section')]);
    }

    public function getIdentities(): array
    {
        return array_merge(parent::getIdentities(), [ProductFiles::TAG . '_widget']);
    }
}
