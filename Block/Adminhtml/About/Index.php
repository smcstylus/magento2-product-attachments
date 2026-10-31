<?php
/**
 * SMCstylus_ProductAttachments – About page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */

declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;

class Index extends AbstractAbout
{
    /**
     * @inheritdoc
     */
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_ProductAttachments';
    }

    /**
     * @inheritdoc
     */
    public function getIconClass(): string
    {
        return 'ri-attachment-2';
    }

    /**
     * @inheritdoc
     */
    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcattachments/help/index');
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_attachments']);
    }

    /**
     * @inheritdoc
     */
    public function getCapabilityGroups(): array
    {
        return [
            [
                'label' => (string)__('What it does'),
                'items' => [
                    ['icon' => 'ri-attachment-2', 'title' => (string)__('Datasheets on the product page'), 'text' => (string)__('Shows the PDF datasheets and other documents of a product in a tab, with a label, icon and size for each store view.')],
                    ['icon' => 'ri-lock-line', 'title' => (string)__('Secure downloads'), 'text' => (string)__('Files are kept outside the public folder and served only through a private link that checks the store view, the customer group and the file type.')],
                    ['icon' => 'ri-bar-chart-line', 'title' => (string)__('Download statistics'), 'text' => (string)__('Counts the downloads per file, product and store view, without storing any IP address.')],
                ],
            ],
        ];
    }
}
