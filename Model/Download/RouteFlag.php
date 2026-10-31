<?php
/**
 * SMCstylus_ProductAttachments – Router flag.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

/** Set only by this module's router, one instance per request, so a download cannot be forged through the standard route. */
class RouteFlag
{
    private bool $matched = false;

    public function mark(): void
    {
        $this->matched = true;
    }

    public function isMarked(): bool
    {
        return $this->matched;
    }
}
