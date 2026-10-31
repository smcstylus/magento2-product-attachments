<?php
/**
 * SMCstylus_ProductAttachments – Simultaneous download limit validation.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/** A whole number from 0 to 50 (each slot is a MySQL lock tried in turn). */
class Limit extends Value
{
    public function beforeSave()
    {
        $v = trim((string)$this->getValue());
        if (!ctype_digit($v) || (int)$v > 50) {
            throw new LocalizedException(__('Simultaneous downloads must be a whole number from 0 to 50.'));
        }

        return parent::beforeSave();
    }
}
