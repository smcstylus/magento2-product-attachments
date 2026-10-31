<?php
/**
 * SMCstylus_ProductAttachments – Robots table validation.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Config\Backend;

use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\ProductAttachments\Model\Download\Cidr;
use SMCstylus\ProductAttachments\Model\Download\Robots as RobotsModel;

/** Validates the robots table on save; a robot the table cannot verify would be a User-Agent anyone could fake. */
class Robots extends ArraySerialized
{
    public function beforeSave()
    {
        $rows = $this->getValue();
        $clean = [];
        $n = 0;
        foreach (is_array($rows) ? $rows : [] as $id => $row) {
            if ($id === '__empty' || !is_array($row)) {
                continue;
            }
            $clean['_' . ++$n] = $this->validRow($row); // fresh ids: whatever the browser sent is not stored
        }
        $this->setValue($clean);

        return parent::beforeSave();
    }

    public function afterSave()
    {
        $this->_cacheManager->clean([RobotsModel::CACHE_TAG]);

        return parent::afterSave();
    }

    /** @return array<string, string> */
    public function validRow(array $row): array
    {
        $r = [];
        foreach (['name', 'ua', 'hosts', 'ranges', 'url', 'active'] as $k) {
            $r[$k] = trim((string)($row[$k] ?? ''));
        }
        $name = $r['name'];
        if ($name === '' || preg_match('/[\x00-\x1F<>]/', $name)) {
            throw new LocalizedException(__('Robots: every row needs a name.'));
        }
        $tokens = Cidr::split($r['ua']);
        if ($tokens === [] || array_filter($tokens, static fn($t) => strlen($t) < 3 || preg_match('/[^\x21-\x7E]/', $t))) {
            throw new LocalizedException(__('Robots, "%1": the user-agent text is required (at least 3 characters per word, no spaces; separate several with commas).', $name));
        }
        $hosts = Cidr::split($r['hosts']);
        foreach ($hosts as $h) {
            if (!preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $h)) {
                throw new LocalizedException(__('Robots, "%1": "%2" is not a valid domain.', $name, $h));
            }
        }
        $ranges = Cidr::split($r['ranges']);
        foreach ($ranges as $c) {
            if (Cidr::normalize($c) === null) {
                throw new LocalizedException(__('Robots, "%1": "%2" is not a valid IP range.', $name, $c));
            }
            if (!Cidr::isSane($c)) {
                throw new LocalizedException(__('Robots, "%1": "%2" is too wide (at least /8 for IPv4, /16 for IPv6).', $name, $c));
            }
        }
        if ($r['url'] !== '' && (!preg_match('#^https://[^\s/]+\S*$#i', $r['url']) || !filter_var($r['url'], FILTER_VALIDATE_URL))) {
            throw new LocalizedException(__('Robots, "%1": the IP list address must be a valid https:// URL.', $name));
        }
        $r['active'] = $r['active'] === '1' ? '1' : '0';
        if ($r['active'] === '1' && $hosts === [] && $ranges === [] && $r['url'] === '') {
            throw new LocalizedException(__('Robots, "%1": an active row needs a domain, an IP range or an IP list address, otherwise anyone could pretend to be this robot.', $name));
        }
        $r['ua'] = implode(',', $tokens);
        $r['hosts'] = implode(',', array_map('strtolower', $hosts));
        $r['ranges'] = implode(',', array_map(static fn($c) => Cidr::normalize($c), $ranges));

        return $r;
    }
}
