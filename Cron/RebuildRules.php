<?php
/**
 * SMCstylus_ProductAttachments – Daily rule rebuild.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Cron;

use SMCstylus\ProductAttachments\Model\RuleMaterializer;

/** Catches what no event sees: direct database changes, changes made by other code without these events, and attribute values saved in another scope. */
class RebuildRules
{
    public function __construct(private readonly RuleMaterializer $materializer)
    {
    }

    public function execute(): void
    {
        $this->materializer->rebuildAll();
    }
}
