<?php
/**
 * SMCstylus_ProductAttachments – Files grid row actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Ui\Component\Listing\Column;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

class Actions extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly UrlInterface $urlBuilder,
        private readonly AuthorizationInterface $authorization,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    public function prepareDataSource(array $dataSource)
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }
        foreach ($dataSource['data']['items'] as &$item) {
            $id = (int)$item['attachment_id'];
            $item[$this->getData('name')] = ['edit' => ['href' => $this->urlBuilder->getUrl('smcattachments/file/edit', ['id' => $id]), 'label' => __('Edit')]];
            if ($this->authorization->isAllowed('SMCstylus_ProductAttachments::manage')) {
                $item[$this->getData('name')]['delete'] = [
                    'href' => $this->urlBuilder->getUrl('smcattachments/file/delete', ['id' => $id]),
                    'label' => __('Delete'),
                    'post' => true,
                    'confirm' => ['title' => __('Delete file'), 'message' => __('Delete "%1" and its stored file? Product pages will stop showing it.', htmlspecialchars((string)$item['label']))],
                ];
            }
        }

        return $dataSource;
    }
}
