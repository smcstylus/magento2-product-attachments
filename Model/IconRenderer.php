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

use SMCstylus\MainCore\Model\Icon\IconMarkup;
use SMCstylus\MainCore\Model\Icon\RemixSvg;

/**
 * The icon of a file extension as ready-to-print HTML, the same on the product tab, the widget and the account order
 * page: an uploaded image, else the picked Remix icon, else the default Remix icon of the type. Remix icons are
 * inline SVG (no icon font reaches the visitor) colored through fill, printed through MainCore's IconMarkup: only the
 * Remix shape (IconMarkup::REMIX_SHAPE) of a stored SVG is accepted, so nothing stored is printed as it is.
 */
class IconRenderer
{
    public function __construct(
        private readonly IconRepository $icons,
        private readonly RemixSvg $remixSvg,
        private readonly IconMarkup $markup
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
        if ($row !== null && $row['path'] !== null && $row['use_image']) {
            return $this->imageHtml($ext) . $hidden;
        }
        $parts = $this->remix($ext);
        if ($parts === null) {
            return '';
        }

        return '<span class="smcatt-icon" data-ext="' . htmlspecialchars($ext, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $parts['svg'] . '</span>' . $hidden;
    }

    /** The stored image of the extension as an img tag, whatever the image setting ('' without one). */
    public function imageHtml(string $ext): string
    {
        $row = $this->icons->getRows()[strtolower($ext)] ?? null;
        if ($row === null || $row['path'] === null) {
            return '';
        }
        return $this->markup->imgHtml($row['path'], 24, 'smcatt-icon-img');
    }

    /**
     * The Remix icon of the extension whatever the image setting: the picked one, else the default.
     *
     * @return array{name: string, color: string, svg: string}|null svg is the checked markup with the color as its fill
     */
    public function remix(string $ext): ?array
    {
        $ext = strtolower($ext);
        $row = $this->icons->getRows()[$ext] ?? null;
        [$name, $color] = IconDefaults::for($ext);
        $svg = null;
        if ($row !== null && $row['remix'] !== null && $row['color'] !== null && $row['svg'] !== null && preg_match(IconMarkup::REMIX_SHAPE, $row['svg'])) {
            $svg = $row['svg'];
            $color = $row['color'];
        }
        $svg ??= $this->remixSvg->get($name);
        if ($svg === null) {
            return null;
        }
        if ($row !== null && $row['remix'] !== null && $svg === $row['svg']) {
            $name = $row['remix'];
        }

        $html = $this->markup->svgHtml($svg, $color);

        return $html === null ? null : ['name' => $name, 'color' => $color, 'svg' => $html];
    }
}
