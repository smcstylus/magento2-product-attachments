<?php
/**
 * SMCstylus_ProductAttachments – Robots list download.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Cron;

use SMCstylus\ProductAttachments\Model\Download\Robots;

/** Daily: downloads the IP lists the robots table points to. A failed download keeps the previous list. */
class RefreshRobotLists
{
    public function __construct(private readonly Robots $robots)
    {
    }

    public function execute(): void
    {
        $this->robots->refreshLists();
    }
}
