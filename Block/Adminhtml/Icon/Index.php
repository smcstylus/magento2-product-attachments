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
use SMCstylus\ProductAttachments\Model\IconRepository;

class Index extends Template
{
    public function __construct(Context $context, private readonly IconRepository $icons, array $data = [])
    {
        parent::__construct($context, $data);
    }

    /** @return list<array{extension: string, url: string, updated: string}> */
    public function rows(): array
    {
        $map = $this->icons->getMap();
        $rows = [];
        foreach ($this->icons->getList() as $r) {
            $rows[] = [
                'extension' => $r['extension'],
                'url' => $map[$r['extension']],
                'updated' => $r['updated'] ? $this->formatDate((new \DateTime('@' . $r['updated']))->format('Y-m-d H:i:s'), \IntlDateFormatter::MEDIUM, true) : '',
            ];
        }

        return $rows;
    }
}
