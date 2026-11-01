<?php
/**
 * SMCstylus_ProductAttachments – default file icons.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use SMCstylus\MainCore\Model\Icon\IconMarkup;

/**
 * The Remix icon (fill variant) and color an extension shows when nobody set its icon by hand. Only names and
 * colors live here; the drawing comes from MainCore's RemixSvg when the page is built.
 */
class IconDefaults
{
    /** A stored or posted color: lower-case #rrggbb. */
    public const COLOR = IconMarkup::COLOR;

    /** Key of the icon for every extension not listed, and for external links. */
    public const OTHER = 'other';
    public const LINK = 'link';

    private const PDF = ['file-pdf-2-fill', '#d93a2f'];
    private const WORD = ['file-word-2-fill', '#2b6cb0'];
    private const EXCEL = ['file-excel-2-fill', '#2f855a'];
    private const PPT = ['file-ppt-2-fill', '#dd6b20'];
    private const IMAGE = ['file-image-fill', '#805ad5'];

    /** @var array<string, array{0: string, 1: string}> extension => [Remix icon, color] */
    public const MAP = [
        'pdf' => self::PDF,
        'doc' => self::WORD, 'docx' => self::WORD, 'odt' => self::WORD,
        'xls' => self::EXCEL, 'xlsx' => self::EXCEL, 'ods' => self::EXCEL, 'csv' => self::EXCEL,
        'ppt' => self::PPT, 'pptx' => self::PPT,
        'txt' => ['file-text-fill', '#64748b'],
        'jpg' => self::IMAGE, 'jpeg' => self::IMAGE, 'png' => self::IMAGE, 'webp' => self::IMAGE,
        'zip' => ['file-zip-fill', '#6b7280'],
        self::LINK => ['external-link-fill', '#4b5563'],
        self::OTHER => ['file-3-fill', '#6b7280'],
    ];

    /** @return array{0: string, 1: string} [Remix icon, color] */
    public static function for(string $ext): array
    {
        return self::MAP[$ext] ?? self::MAP[self::OTHER];
    }
}
