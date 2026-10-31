<?php
/**
 * SMCstylus_ProductAttachments – Upload a file from the product form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\ProductAttachments\Model\Config;
use SMCstylus\ProductAttachments\Model\FileSaver;
use SMCstylus\ProductAttachments\Model\ProductFiles;

/**
 * Stores an uploaded file as a new active attachment with no product (the product form links it when the product is saved).
 * Same validation and no-orphan-file rules as the Files form: FileSaver.
 */
class Upload extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_ProductAttachments::files';

    public function __construct(Context $context, private readonly JsonFactory $json, private readonly FileSaver $saver, private readonly Config $config)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->json->create();
        try {
            $saved = $this->saver->save(['type' => 'file', 'mode' => $this->config->getDefaultMode(), 'is_active' => 1], $_FILES['file'] ?? null)['attachment'];
            $label = (string)($saved->resolve('label', 0) ?: $saved->getCode());

            return $result->setData(['id' => (int)$saved->getId(), 'label' => $label, 'ext' => $saved->getExt(),
                'size' => ProductFiles::humanSize($saved->getSize()), 'active' => true, 'position' => 0]);
        } catch (\Exception $e) {
            return $result->setHttpResponseCode(400)->setData(['error' => $e->getMessage()]);
        }
    }
}
