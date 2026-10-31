<?php
/**
 * SMCstylus_ProductAttachments – Verified indexing robots.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Download;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\FlagManager;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\ProductAttachments\Model\Config;

/**
 * A request is a verified robot when its User-Agent matches an active row of the table AND its address is proven:
 * reverse DNS (confirmed by a forward lookup) ends in a listed domain, or the address is in the row's ranges or in
 * the list the operator publishes (downloaded daily). A spoofed User-Agent never passes.
 */
class Robots
{
    public const CACHE_TAG = 'smcatt_bots';
    private const TTL = 86400;
    private const NEGATIVE_TTL = 300;
    private const MAX_ROWS = 3;
    private const RDNS_PER_MINUTE = 5;
    private const MAX_BYTES = 1048576;
    private const MAX_CIDRS = 20000;

    public function __construct(
        private readonly Config $config,
        private readonly DnsResolver $dns,
        private readonly CacheInterface $cache,
        private readonly FlagManager $flags,
        private readonly LoggerManager $loggerManager,
        private readonly DeploymentConfig $deployment
    ) {
    }

    /**
     * Name of the matching row, or null (a normal visitor). Ranges and published lists are free; DNS is the last resort,
     * at most one reverse lookup per request, only for the first 3 matching rows, and rate limited per network.
     */
    public function verify(string $ip, string $userAgent): ?string
    {
        $ip = Cidr::unmap($ip);
        if ($ip === '' || $userAgent === '' || !$this->config->isRobotsAllowed()) {
            return null;
        }
        $rows = [];
        foreach ($this->config->getRobotRows() as $row) {
            if ($this->isActive($row) && $this->uaMatches($row, $userAgent)) {
                $rows[] = $row;
                if (count($rows) >= self::MAX_ROWS) {
                    break;
                }
            }
        }
        foreach ($rows as $row) {
            if (Cidr::containsAny(Cidr::split((string)($row['ranges'] ?? '')), $ip)
                || Cidr::containsAny($this->storedList((string)($row['url'] ?? '')), $ip)) {
                return (string)($row['name'] ?? '');
            }
        }
        $host = null;
        foreach ($rows as $row) {
            $domains = array_map('strtolower', Cidr::split((string)($row['hosts'] ?? '')));
            if ($domains === []) {
                continue;
            }
            $host ??= $this->verifiedHost($ip);
            if ($host === '') {
                return null;
            }
            foreach ($domains as $d) {
                if ($host === $d || str_ends_with($host, '.' . ltrim($d, '.'))) {
                    return (string)($row['name'] ?? '');
                }
            }
        }

        return null;
    }

    /** Cache keys must not let anyone with cache access recompute the hash of an address. */
    private function keyed(string $v): string
    {
        return sha1((string)$this->deployment->get('crypt/key') . '|' . $v);
    }

    /**
     * Reverse name of the address when a forward lookup confirms it, else ''. Cached 24 h when found, 5 min when not;
     * a network (IPv4 /24, IPv6 /64) gets 5 lookups a minute, beyond that the answer is "not verified" (not cached).
     */
    private function verifiedHost(string $ip): string
    {
        $key = 'smcatt_rdns_' . $this->keyed($ip);
        $hit = $this->cache->load($key);
        if ($hit !== false) {
            return (string)$hit;
        }
        // ponytail: non-atomic cache counter (a burst may slip a few extra lookups); a DB counter if that ever matters
        $rl = 'smcatt_rdnsrl_' . $this->keyed(Cidr::network($ip, 24)) . '_' . intdiv(time(), 60);
        $n = (int)$this->cache->load($rl);
        if ($n >= self::RDNS_PER_MINUTE) {
            return '';
        }
        $this->cache->save((string)($n + 1), $rl, [self::CACHE_TAG], 120);
        $host = '';
        $rev = $this->dns->reverse($ip);
        if ($rev !== null) {
            $bin = inet_pton($ip);
            foreach ($this->dns->forward($rev) as $fwd) {
                if (@inet_pton($fwd) === $bin) {
                    $host = $rev;
                    break;
                }
            }
        }
        $this->cache->save($host, $key, [self::CACHE_TAG], $host !== '' ? self::TTL : self::NEGATIVE_TTL);

        return $host;
    }

    private function isActive(array $row): bool
    {
        return (string)($row['active'] ?? '') === '1';
    }

    private function uaMatches(array $row, string $ua): bool
    {
        foreach (Cidr::split((string)($row['ua'] ?? '')) as $token) {
            if (stripos($ua, $token) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] */
    public function storedList(string $url): array
    {
        if ($url === '') {
            return [];
        }
        $d = $this->flags->getFlagData($this->flagCode($url));

        return is_array($d) ? (array)($d['cidrs'] ?? []) : [];
    }

    private function flagCode(string $url): string
    {
        return 'smcatt_botlist_' . substr(sha1($url), 0, 20);
    }

    /**
     * CIDRs from a published list: Google style {"prefixes":[{"ipv4Prefix"|"ipv6Prefix": ...}]} or a plain JSON array of CIDR strings.
     *
     * @return string[]
     */
    public function parseList(string $body): array
    {
        $j = json_decode($body, true);
        $items = is_array($j) && isset($j['prefixes']) && is_array($j['prefixes']) ? $j['prefixes'] : (is_array($j) ? $j : []);
        $out = [];
        foreach ($items as $it) {
            $v = is_array($it) ? ($it['ipv4Prefix'] ?? $it['ipv6Prefix'] ?? null) : $it;
            $c = is_string($v) ? Cidr::normalize($v) : null;
            if ($c !== null && !Cidr::isSane($c)) {
                $this->log('Robot list: range ' . $c . ' is too wide, skipped');
                $c = null;
            }
            if ($c !== null) {
                $out[$c] = true;
            }
            if (count($out) >= self::MAX_CIDRS) {
                break;
            }
        }

        return array_keys($out);
    }

    /**
     * https only, 10 s, at most 1 MB; null on any failure. Every host (also after a redirect, at most 3) must resolve only to
     * public addresses; the connection is pinned to the checked address so the name cannot change under us.
     */
    protected function fetch(string $url): ?string
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            // only plain RFC 3986 characters: no backslash, space or control character a parser could read differently
            $p = preg_match('#^https://[A-Za-z0-9\-._~:/?\#\[\]@!$&\'()*+,;=%]+$#', $url) ? parse_url($url) : false;
            if (!$p || !function_exists('curl_init') || empty($p['host']) || isset($p['user']) || isset($p['pass'])) {
                return null;
            }
            $host = trim(strtolower($p['host']), '[]');
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->dns->forward($host);
            if ($ips === []) {
                return null;
            }
            foreach ($ips as $a) {
                if (!self::isPublic($a)) {
                    $this->log('Robot list refused, ' . $host . ' resolves to a non-public address');

                    return null;
                }
            }
            // the URL curl sees is rebuilt from the parsed parts, so it cannot name another host than the one checked
            $port = (int)($p['port'] ?? 443);
            $clean = 'https://' . (str_contains($host, ':') ? '[' . $host . ']' : $host) . (isset($p['port']) ? ':' . $port : '')
                . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
            [$code, $body, $location] = $this->request($clean, $host, $port, $ips[0]);
            if ($code >= 300 && $code < 400 && $location !== '') {
                $url = $location;
                continue;
            }

            return $code === 200 ? $body : null;
        }

        return null;
    }

    /** A public unicast address; IPv6 forms that embed an IPv4 or reach a local network are refused outright. */
    public static function isPublic(string $ip): bool
    {
        $ip = Cidr::unmap($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        foreach (['::/96', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8'] as $net) {
            if (str_contains($ip, ':') && Cidr::contains($net, $ip)) {
                return false;
            }
        }

        return true;
    }

    /** One GET, no redirects followed. @return array{0: int, 1: string, 2: string} status, body, Location */
    protected function request(string $url, string $host, int $port, string $ip): array
    {
        $body = '';
        $loc = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip],
            CURLOPT_USERAGENT => 'SMCstylus-ProductAttachments',
            CURLOPT_HEADERFUNCTION => static function ($c, $line) use (&$loc, $url) {
                if (stripos($line, 'location:') === 0) {
                    $l = trim(substr($line, 9));
                    $loc = preg_match('#^https?://#i', $l) ? $l : (str_starts_with($l, '/') ? preg_replace('#^(https://[^/]+).*$#i', '$1', $url) . $l : '');
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($c, $chunk) use (&$body) {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $used = (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        curl_close($ch);
        if ($used !== '' && @inet_pton($used) !== @inet_pton($ip)) {
            return [0, '', ''];
        }

        return [$code, $body, $loc];
    }

    /**
     * Downloads the list of every active row that has an URL; a failed or empty download keeps the previous list.
     *
     * @return array<string, array{url: string, count: int, ok: bool}> by row name
     */
    public function refreshLists(): array
    {
        $report = [];
        $done = [];
        foreach ($this->config->getRobotRows() as $row) {
            $url = trim((string)($row['url'] ?? ''));
            if ($url === '' || !$this->isActive($row)) {
                continue;
            }
            if (!isset($done[$url])) {
                $cidrs = ($body = $this->fetch($url)) !== null ? $this->parseList($body) : [];
                if ($cidrs !== []) {
                    $this->flags->saveFlag($this->flagCode($url), ['cidrs' => $cidrs, 'at' => time()]);
                } else {
                    $this->log('Robot list not updated, previous list kept: ' . $url);
                }
                $done[$url] = ['count' => count($cidrs), 'ok' => $cidrs !== []];
            }
            $report[(string)($row['name'] ?? $url)] = ['url' => $url, 'count' => count($this->storedList($url)), 'ok' => $done[$url]['ok']];
        }
        $this->cache->clean([self::CACHE_TAG]);

        return $report;
    }

    private function log(string $msg): void
    {
        try {
            $this->loggerManager->getForModule('SMCstylus_ProductAttachments')->warning($msg);
        } catch (\Throwable $e) {
        }
    }
}
