<?php
/**
 * SMCstylus_ProductAttachments – icon markup for the storefront.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Icon\RemixSvg;

/**
 * The icon of a file extension as ready-to-print HTML, the same on the product tab, the widget and the account order
 * page: an uploaded image, else the picked Remix icon, else the default Remix icon of the type. Remix icons are
 * inline SVG (no icon font reaches the visitor) colored through fill; the markup is rebuilt from a checked shape, so
 * nothing stored is printed as it is.
 */
class IconRenderer
{
    /** The only SVG shape printed: what MainCore's RemixSvg returns. */
    private const SVG = '#^<svg xmlns="http://www\.w3\.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="[MmLlHhVvCcSsQqTtAaZz0-9eE.,+\s-]{1,4096}"/></svg>$#D';

    public function __construct(
        private readonly IconRepository $icons,
        private readonly RemixSvg $remixSvg,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Icon, then the extension as visually hidden text (a screen reader gets "pdf Datasheet", the picture is hidden).
     * The values are safe to print as they are: an escaped URL or a checked SVG and color.
     */
    public function html(string $ext): string
    {
        $ext = strtolower($ext);
        $hidden = $ext === IconDefaults::LINK ? '' : '<span class="smcatt-sr">' . htmlspecialchars($ext, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        $row = $this->icons->getRows()[$ext] ?? null;
        if ($row !== null && $row['path'] !== null) {
            $base = rtrim($this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/';
            $url = htmlspecialchars($base . $row['path'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            return '<img class="smcatt-icon-img" src="' . $url . '" alt="" width="24" height="24" loading="lazy">' . $hidden;
        }
        [$name, $color] = IconDefaults::for($ext);
        $svg = null;
        if ($row !== null && $row['remix'] !== null && $row['color'] !== null && $row['svg'] !== null && preg_match(self::SVG, $row['svg'])) {
            $svg = $row['svg'];
            $color = $row['color'];
        }
        $svg ??= $this->remixSvg->get($name);
        if ($svg === null) {
            return '';
        }

        return '<span class="smcatt-icon" data-ext="' . htmlspecialchars($ext, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">'
            . str_replace('fill="currentColor"', 'fill="' . $color . '"', $svg) . '</span>' . $hidden;
    }
}
