<?php
/**
 * SMCstylus_ProductAttachments – Store views a product link can be set for.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Store\Model\StoreManagerInterface;

/** A product link is for all store views (0) or for one store view. */
class LinkStores
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /** @return array<int, string> store id => name, 0 (all store views) first */
    public function options(): array
    {
        $out = [0 => (string)__('All Store Views')];
        foreach ($this->storeManager->getStores() as $s) {
            $out[(int)$s->getId()] = $s->getWebsite()->getName() . ' / ' . $s->getName();
        }

        return $out;
    }
}
