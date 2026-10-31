<?php
/**
 * SMCstylus_ProductAttachments – Nightly download aggregation and purge.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Cron;

use SMCstylus\ProductAttachments\Model\Download\Aggregator;

class AggregateDownloads
{
    public function __construct(private readonly Aggregator $aggregator)
    {
    }

    public function execute(): void
    {
        $this->aggregator->nightly();
    }
}
