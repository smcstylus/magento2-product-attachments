<?php
/**
 * SMCstylus_ProductAttachments – CIDR ranges.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

/** IPv4/IPv6 address ranges in CIDR notation. */
class Cidr
{
    /** Normalised "address/bits" (a bare address becomes /32 or /128), or null when it is not a range. */
    public static function normalize(string $s): ?string
    {
        $s = trim($s);
        [$net, $bits] = array_pad(explode('/', $s, 2), 2, null);
        $bin = filter_var($net, FILTER_VALIDATE_IP) ? @inet_pton($net) : false;
        if ($bin === false) {
            return null;
        }
        $max = strlen($bin) * 8;
        if ($bits === null) {
            return $net . '/' . $max;
        }

        return ctype_digit($bits) && (int)$bits <= $max ? $net . '/' . (int)$bits : null;
    }

    /** The widest ranges a robot table may trust: /8 for IPv4, /16 for IPv6 (a /0 would "verify" everyone). */
    public static function isSane(string $cidr): bool
    {
        $c = self::normalize($cidr);
        if ($c === null) {
            return false;
        }
        [$net, $bits] = explode('/', $c);

        return (int)$bits >= (str_contains($net, ':') ? 16 : 8);
    }

    /** ::ffff:a.b.c.d becomes a.b.c.d; anything else is returned unchanged. */
    public static function unmap(string $ip): string
    {
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? @inet_pton($ip) : false;
        if ($bin !== false && strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
            return (string)inet_ntop(substr($bin, 12));
        }

        return $ip;
    }

    /** The "network" of an address: IPv4 masked to $v4Bits (default the whole address), IPv6 always its /64. */
    public static function network(string $ip, int $v4Bits = 32): string
    {
        $ip = self::unmap($ip);
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? @inet_pton($ip) : false;
        if ($bin === false) {
            return $ip;
        }
        if (strlen($bin) === 4) {
            $mask = $v4Bits >= 32 ? 0xFFFFFFFF : (0xFFFFFFFF << (32 - $v4Bits)) & 0xFFFFFFFF;

            return (string)inet_ntop(pack('N', unpack('N', $bin)[1] & $mask));
        }

        return bin2hex(substr($bin, 0, 8)) . '::/64';
    }

    public static function contains(string $cidr, string $ip): bool
    {
        $cidr = self::normalize($cidr);
        $ipBin = filter_var($ip, FILTER_VALIDATE_IP) ? @inet_pton($ip) : false;
        if ($cidr === null || $ipBin === false) {
            return false;
        }
        [$net, $bits] = explode('/', $cidr);
        $netBin = inet_pton($net);
        // an IPv4-mapped IPv6 address is the IPv4 address
        if (strlen($ipBin) === 16 && strlen($netBin) === 4 && str_starts_with($ipBin, str_repeat("\0", 10) . "\xff\xff")) {
            $ipBin = substr($ipBin, 12);
        }
        if (strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $bits = (int)$bits;
        $bytes = intdiv($bits, 8);
        if (strncmp($ipBin, $netBin, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;

        return $rest === 0 || ((ord($ipBin[$bytes]) ^ ord($netBin[$bytes])) & ((0xFF << (8 - $rest)) & 0xFF)) === 0;
    }

    /** @param string[] $list */
    public static function containsAny(array $list, string $ip): bool
    {
        foreach ($list as $c) {
            if (self::contains($c, $ip)) {
                return true;
            }
        }

        return false;
    }

    /** Splits a comma / newline / space separated list into tokens. @return string[] */
    public static function split(string $s): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', trim($s)) ?: [], 'strlen'));
    }
}
