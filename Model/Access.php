<?php
/**
 * SMCstylus_ProductAttachments – Download access.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;

class Access
{
    public function __construct(private readonly Config $config, private readonly ResourceConnection $resource)
    {
    }

    /** One yes/no for every reason, so a refused download never says why. */
    public function allows(Attachment $a, int $storeId, int $groupId, ?int $customerId = null): bool
    {
        if (!$this->config->isEnabled() || !$a->isActive() || !in_array($a->getType(), ['file', 'link'], true)
            || ($a->getType() === 'link' && !self::isWebUrl($a->getPath()))) {
            return false;
        }
        if (!(bool)($a->resolve('is_visible', $storeId) ?? true)) {
            return false;
        }
        $own = $a->getGroupIds();
        $global = $this->config->getTabGroups();
        if (($own !== [] && !in_array($groupId, $own, true)) || ($global !== [] && !in_array($groupId, $global, true))) {
            return false;
        }

        return !$this->limitExceeded($a, $customerId);
    }

    /** The only addresses a link may have, checked at save and again at serve time: http(s), no spaces or control characters. */
    public static function isWebUrl(string $url): bool
    {
        return strlen($url) <= 1024 && preg_match('#^https?://[^\s\x00-\x1F\x7F]+$#iD', $url) === 1;
    }

    /** The limit applies to logged-in customers only, when it is on and at least 1. */
    private function limitApplies(?int $customerId): bool
    {
        return $customerId && $this->config->isLimitEnabled() && $this->config->getLimitCount() >= 1;
    }

    /**
     * Every served download of this file by this customer inside the period, whatever the agent class (the
     * User-Agent is client-controlled, so it can never exempt a download).
     * created_at is a TIMESTAMP column: it is written (Recorder) and compared here with NOW(), so both sides go
     * through the same session time zone conversion and agree whatever that zone is.
     */
    private function limitExceeded(Attachment $a, ?int $customerId): bool
    {
        if (!$this->limitApplies($customerId)) {
            return false;
        }
        $used = (int)$this->resource->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->resource->getTableName('smcstylus_attachment_download')
            . ' WHERE customer_id = ? AND attachment_id = ? AND created_at >= NOW() - INTERVAL ? DAY',
            [$customerId, (int)$a->getId(), $this->config->getLimitPeriodDays()]
        );

        return $used >= $this->config->getLimitCount();
    }

    /**
     * Counts again and records the download in one critical section (MySQL named lock per customer and file), so
     * parallel requests cannot all pass the check. Without a limit it just records. False = refuse (limit reached
     * or lock not obtained within 5 s); the caller answers the usual 404 then.
     *
     * @param callable():void $record
     */
    public function recordWithinLimit(Attachment $a, ?int $customerId, callable $record): bool
    {
        if (!$this->limitApplies($customerId)) {
            $record();
            return true;
        }
        $db = $this->resource->getConnection();
        $lock = 'smcatt_lim_' . (int)$customerId . '_' . (int)$a->getId();
        if ((int)$db->fetchOne('SELECT GET_LOCK(?, 5)', [$lock]) !== 1) {
            return false;
        }
        try {
            if ($this->limitExceeded($a, $customerId)) {
                return false;
            }
            $record();

            return true;
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
