<?php
/**
 * SMCstylus_ProductAttachments – Download token.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class Token
{
    private ResourceConnection $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    public static function isValid(string $token): bool
    {
        return (bool)preg_match('/^[0-9a-f]{32}$/', $token);
    }

    /**
     * 32 random hex characters not used by any attachment yet (a few retries; the unique index is the last word).
     */
    public function generate(): string
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_attachment');
        for ($i = 0; $i < 5; $i++) {
            $token = bin2hex(random_bytes(16));
            if (!$db->fetchOne("SELECT 1 FROM $table WHERE token = ?", [$token])) {
                return $token;
            }
        }
        throw new LocalizedException(__('Could not generate a unique attachment token.'));
    }
}
