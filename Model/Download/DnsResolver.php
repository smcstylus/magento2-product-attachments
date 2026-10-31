<?php
/**
 * SMCstylus_ProductAttachments – DNS lookups.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

/** Reverse and forward DNS; a separate class so checks can replace it. */
class DnsResolver
{
    // ponytail: PHP has no per-call DNS timeout (the resolver's own applies); results are cached 24 h and only asked for robot-looking requests without a cookie
    public function reverse(string $ip): ?string
    {
        $h = @gethostbyaddr($ip);

        return is_string($h) && $h !== $ip ? strtolower(rtrim($h, '.')) : null;
    }

    /** @return string[] A and AAAA addresses of a host */
    public function forward(string $host): array
    {
        $out = (array)(@gethostbynamel($host) ?: []);
        foreach ((array)(@dns_get_record($host, DNS_AAAA) ?: []) as $r) {
            $out[] = (string)($r['ipv6'] ?? '');
        }

        return array_values(array_filter($out));
    }
}
