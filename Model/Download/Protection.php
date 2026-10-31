<?php
/**
 * SMCstylus_ProductAttachments – Download protection.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use SMCstylus\ProductAttachments\Model\Config;

/**
 * The device cookie flow and the simultaneous-download slots. A slot is a MySQL named lock held while the file streams;
 * the lock disappears with the connection, so a dead PHP process frees it. Visitor and address are hashed with the
 * installation's key and never stored.
 */
class Protection
{
    public const COOKIE = 'smcatt_dev';
    public const COOKIE_OK = 'ok';
    public const COOKIE_REDIRECT = 'redirect';
    public const COOKIE_DENY = 'deny';

    public function __construct(
        private readonly Config $config,
        private readonly Robots $robots,
        private readonly ResourceConnection $resource,
        private readonly DeploymentConfig $deployment
    ) {
    }

    /** Signed device cookie: 32 hex random + "." + 32 hex of HMAC-SHA256(random, key derived from the crypt key). */
    public function validCookie(?string $v): bool
    {
        return $v !== null && preg_match('/^([0-9a-f]{32})\.([0-9a-f]{32})$/', $v, $m) === 1 && hash_equals($this->sign($m[1]), $m[2]);
    }

    public function newCookie(): string
    {
        $r = bin2hex(random_bytes(16));

        return $r . '.' . $this->sign($r);
    }

    private function sign(string $random): string
    {
        return substr(hash_hmac('sha256', $random, hash_hmac('sha256', 'smcatt_dev_cookie', (string)$this->deployment->get('crypt/key'))), 0, 32);
    }

    /**
     * What to do with a file request: ok, redirect (set the cookie and come back with ck=1) or deny (cookies are off).
     * Verified robots never need the cookie; $isRobot is only asked when it matters.
     */
    public function cookieStep(?string $cookie, bool $retry, callable $isRobot): string
    {
        if (!$this->config->isRequireCookies() || $this->validCookie($cookie) || $isRobot()) {
            return self::COOKIE_OK;
        }

        return $retry ? self::COOKIE_DENY : self::COOKIE_REDIRECT;
    }

    public function robot(string $ip, string $userAgent): ?string
    {
        return $this->robots->verify($ip, $userAgent);
    }

    /** Lock name for a key and slot number; at most 64 characters. */
    public function lockName(string $key, int $n): string
    {
        return 'smcatt_dl_' . substr(sha1((string)$this->deployment->get('crypt/key') . '|' . $key), 0, 32) . '_' . $n;
    }

    /**
     * Takes one slot per applicable limit. Returns the held lock names, or null when a limit is full (nothing stays held).
     *
     * @param int|null $customerId logged-in customer
     * @param string|null $cookie valid device cookie of a guest
     * @param bool $robot verified robot: only the network limit applies
     * @return string[]|null
     */
    public function acquire(?int $customerId, ?string $cookie, string $ip, bool $robot): ?array
    {
        $keys = [];
        $visitor = $customerId ? 'c:' . $customerId : ($this->validCookie($cookie) ? 'd:' . $cookie : null);
        if (!$robot && $visitor !== null && $this->config->getDeviceLimit() > 0) {
            $keys[$visitor] = $this->config->getDeviceLimit();
        }
        if ($ip !== '' && $this->config->getNetworkLimit() > 0) {
            $keys['n:' . Cidr::network($ip)] = $this->config->getNetworkLimit();
        }
        $db = $this->resource->getConnection();
        $held = [];
        foreach ($keys as $key => $limit) {
            $got = false;
            for ($n = 1; $n <= $limit && !$got; $n++) {
                $name = $this->lockName($key, $n);
                if ((int)$db->fetchOne('SELECT GET_LOCK(?, 0)', [$name]) === 1) {
                    $held[] = $name;
                    $got = true;
                }
            }
            if (!$got) {
                $this->release($held);

                return null;
            }
        }

        return $held;
    }

    /** @param string[] $held */
    public function release(array $held): void
    {
        $db = $this->resource->getConnection();
        foreach ($held as $name) {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }
}
