<?php
/**
 * SMCstylus_ProductAttachments – Settings reader.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const PREFIX = 'smc_attachments/';
    private const DEFAULT_TITLE = 'Documents';

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'general/enabled');
    }

    public function getDefaultMode(): string
    {
        return $this->value('general/default_mode') === 'inline' ? 'inline' : 'download';
    }

    /**
     * Customer group ids that see the tab; empty = all groups.
     *
     * @return int[]
     */
    public function getTabGroups(): array
    {
        $raw = $this->value('tab/groups');

        return array_values(array_map('intval', array_filter(array_map('trim', explode(',', $raw)), 'strlen')));
    }

    /**
     * The shipped default is translated for the store view language, an edited title is shown as typed.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getTabTitle(?int $storeId = null): string
    {
        $title = trim($this->value('tab/title', $storeId));

        return $title === '' || $title === self::DEFAULT_TITLE ? (string)__('Documents') : $title;
    }

    public function getTabPosition(): string
    {
        return $this->value('tab/position') ?: 'after description';
    }

    public function isShowIcon(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'tab/show_icon', ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function isShowSize(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'tab/show_size', ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * @return string[] lower-case extensions without the dot
     */
    public function getAllowedExtensions(): array
    {
        $list = array_map(
            static fn(string $e): string => strtolower(trim($e, " .\t")),
            explode(',', $this->value('files/allowed_ext'))
        );

        return array_values(array_unique(array_filter($list)));
    }

    public function getMaxMb(): int
    {
        return $this->positive('files/max_mb', 50);
    }

    public function getMaxBytes(): int
    {
        return $this->getMaxMb() * 1024 * 1024;
    }

    public function isShowOnOrder(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'orders/show_on_order');
    }

    public function isShowInEmail(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'orders/show_in_email');
    }

    public function getRawRetentionMonths(): int
    {
        $v = $this->value('analytics/raw_retention_months');

        return $v === '' ? 24 : max(0, (int)$v);   // 0 keeps the raw rows forever
    }

    public function isCountBots(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'analytics/count_bots');
    }

    public function isLimitEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'limits/enabled');
    }

    public function getLimitCount(): int
    {
        return max(0, (int)$this->value('limits/count'));
    }

    public function getLimitPeriodDays(): int
    {
        return $this->positive('limits/period_days', 30);
    }

    /** Simultaneous downloads per visitor (customer or device); 0 = no limit. */
    public function getDeviceLimit(): int
    {
        return min(50, max(0, (int)$this->value('protection/device_limit')));
    }

    /** Simultaneous downloads per network address; 0 = no limit. */
    public function getNetworkLimit(): int
    {
        return min(50, max(0, (int)$this->value('protection/network_limit')));
    }

    public function isRequireCookies(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'protection/require_cookies');
    }

    public function isRobotsAllowed(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PREFIX . 'protection/allow_robots');
    }

    /**
     * Rows of the robots table (name, ua, hosts, ranges, url, active), as stored (JSON).
     *
     * @return array<int, array<string, string>>
     */
    public function getRobotRows(): array
    {
        $rows = json_decode($this->value('protection/robots'), true);

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    private function value(string $path, ?int $storeId = null): string
    {
        return (string)$this->scopeConfig->getValue(self::PREFIX . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    private function positive(string $path, int $default): int
    {
        $v = (int)$this->value($path);

        return $v > 0 ? $v : $default;
    }
}
