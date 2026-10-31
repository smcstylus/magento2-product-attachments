<?php
/**
 * SMCstylus_ProductAttachments – Product form section.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Ui\DataProvider\Product\Form\Modifier;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\AbstractModifier;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Ui\Component\Form\Fieldset;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/**
 * "Attachments" fieldset in the product form: the files linked by hand (position, remove, add existing, upload new)
 * and the rule-sourced ones, read-only. The field value stays empty until the admin changes something, so a product
 * saved with the section untouched never reaches the save hook with data.
 */
class Attachments extends AbstractModifier
{
    public const RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(
        private readonly LocatorInterface $locator,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urlBuilder,
        private readonly ProductFiles $files,
        private readonly Config $config
    ) {
    }

    public function modifyData(array $data)
    {
        return $data;
    }

    public function modifyMeta(array $meta)
    {
        if (!$this->authorization->isAllowed(self::RESOURCE)) {
            return $meta;
        }
        $lists = $this->files->adminLists((int)$this->locator->getProduct()->getId());
        $meta['smc_attachments'] = [
            'arguments' => ['data' => ['config' => [
                'label' => __('Attachments'),
                'collapsible' => true,
                'opened' => false,
                'componentType' => Fieldset::NAME,
                'dataScope' => self::DATA_SCOPE_PRODUCT,
                'sortOrder' => 140,
            ]]],
            'children' => ['smc_attachments_field' => ['arguments' => ['data' => ['config' => [
                'componentType' => 'field',
                'formElement' => 'input',
                'dataType' => 'text',
                'component' => 'SMCstylus_ProductAttachments/js/product-attachments',
                'elementTmpl' => 'SMCstylus_ProductAttachments/product-attachments',
                'dataScope' => 'smc_attachments',
                'label' => '',
                'items' => $lists['manual'],
                'ruleItems' => $lists['rule'],
                'findUrl' => $this->urlBuilder->getUrl('smcattachments/product/find'),
                'uploadUrl' => $this->urlBuilder->getUrl('smcattachments/product/upload'),
                'filesUrl' => $this->urlBuilder->getUrl('smcattachments/file/index'),
                'maxBytes' => $this->config->getMaxBytes(),
                'texts' => [
                    'none' => __('No files are linked to this product by hand.'),
                    'file' => __('File'),
                    'size' => __('Size'),
                    'position' => __('Position'),
                    'remove' => __('Remove'),
                    'search' => __('Add an existing file: type a label or code'),
                    'noResults' => __('No matching files.'),
                    'upload' => __('Upload a new file'),
                    'uploading' => __('Uploading...'),
                    'tooBig' => __('The file is larger than %1 MB.', $this->config->getMaxMb()),
                    'failed' => __('The upload failed.'),
                    'ruleTitle' => __('Added by rules (read-only)'),
                    'hint' => __('Changes are saved with the product. A newly uploaded file is stored at once and appears in the Files list even if the product is not saved.'),
                ],
            ]]]]],
        ];

        return $meta;
    }
}
