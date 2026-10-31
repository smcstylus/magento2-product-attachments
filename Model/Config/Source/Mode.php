<?php
/**
 * SMCstylus_ProductAttachments – Default mode options.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Mode implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'download', 'label' => __('Download')],
            ['value' => 'inline', 'label' => __('Preview in the browser')],
        ];
    }
}
