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
     * Every extension with a default icon plus every extension set by hand, defaults first as listed.
     *
     * @return list<array{extension: string, source: string, remix: string, color: string, html: string, custom: bool, updated: string}>
     */
    public function rows(): array
    {
        $set = $this->icons->getRows();
        $exts = array_unique(array_merge(array_keys(IconDefaults::MAP), array_keys($set)));
        $rows = [];
        foreach ($exts as $ext) {
            $r = $set[$ext] ?? null;
            [$name, $color] = IconDefaults::for($ext);
            $source = $r === null ? 'default' : ($r['path'] !== null ? 'image' : 'icon');
            $updated = 0;
            foreach ($this->icons->getList() as $l) {
                $l['extension'] === $ext && $updated = $l['updated'];
            }
            $rows[] = [
                'extension' => $ext,
                'source' => $source,
                'remix' => $source === 'icon' ? (string)$r['remix'] : ($source === 'default' ? $name : ''),
                'color' => $source === 'icon' ? (string)$r['color'] : ($source === 'default' ? $color : ''),
                'html' => $this->renderer->html($ext),
                'custom' => $r !== null,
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
