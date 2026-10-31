<?php
/**
 * SMCstylus_ProductAttachments – Icons page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Icon;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\MainCore\Block\Adminhtml\FormWidgets;
use SMCstylus\MainCore\Model\IconFontProvider;
use SMCstylus\ProductAttachments\Model\IconDefaults;
use SMCstylus\ProductAttachments\Model\IconRenderer;
use SMCstylus\ProductAttachments\Model\IconRepository;

class Index extends Template
{
    public function __construct(
        Context $context,
        private readonly IconRepository $icons,
        private readonly IconRenderer $renderer,
        private readonly IconFontProvider $iconProvider,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Every extension with a default icon plus every extension set by hand, defaults first as listed. source is what
     * the storefront prints (image, icon or default); remix, color and svg are always the Remix choice (picked or default).
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $set = $this->icons->getRows();
        $times = array_column($this->icons->getList(), 'updated', 'extension');
        $rows = [];
        foreach (array_unique(array_merge(array_keys(IconDefaults::MAP), array_keys($set))) as $ext) {
            $r = $set[$ext] ?? null;
            $parts = $this->renderer->remix($ext);
            $image = $r !== null && $r['path'] !== null;
            // compared by value: a stored copy of the default still counts as the default
            $same = $parts !== null && [$parts['name'], $parts['color']] === IconDefaults::for($ext);
            $updated = (int)($times[$ext] ?? 0);
            $rows[] = [
                'extension' => $ext,
                'source' => $image && $r['use_image'] ? 'image' : ($r !== null && $r['remix'] !== null && !$same ? 'icon' : 'default'),
                'remix' => $parts['name'] ?? '',
                'color' => $parts['color'] ?? '',
                'svg' => $parts['svg'] ?? '',
                'remixDefault' => $same,
                'html' => $this->renderer->html($ext),
                'custom' => $r !== null && ($image || !$same),
                'hasImage' => $image,
                'imageHtml' => $image ? $this->renderer->imageHtml($ext) : '',
                'updated' => $updated ? $this->formatDate((new \DateTime('@' . $updated))->format('Y-m-d H:i:s'), \IntlDateFormatter::MEDIUM, true) : '',
            ];
        }

        return $rows;
    }

    /** MainCore's icon browser config, limited to Remix Icon (the only set with an inline sprite). */
    public function pickerJson(): string
    {
        $config = json_decode($this->getLayout()->createBlock(FormWidgets::class)->getJsConfigJson(), true) ?: [];
        $config['fontLibraries'] = array_values(array_filter($this->iconProvider->getLibraries(), static fn(array $l) => $l['id'] === 'remix'));
        unset($config['attributes']);

        return (string)json_encode($config);
    }
}
