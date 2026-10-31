<?php
/**
 * SMCstylus_ProductAttachments – Files grid data provider.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Ui\DataProvider;

use Magento\Framework\Api\Filter;
use Magento\Ui\DataProvider\AbstractDataProvider;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment\Grid\CollectionFactory;

class FilesDataProvider extends AbstractDataProvider
{
    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        CollectionFactory $collectionFactory,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        $this->collection = $collectionFactory->create();
    }

    public function addFilter(Filter $filter)
    {
        // the grid sends text filters as "like" with %...% already around the value
        $this->collection->applyFilters([$filter->getField() => $filter->getValue()]);
    }

    public function getData()
    {
        return $this->rows($this->collection->toArray());
    }

    /** Display values the SQL does not give: readable size, "Everyone" for no group restriction. */
    public function rows(array $data): array
    {
        foreach ($data['items'] as &$row) {
            $row['size_h'] = $row['type'] === 'link' ? '' : $this->humanSize((int)$row['size']);
            $row['groups'] = (string)($row['groups'] ?? '') === '' ? (string)__('Everyone') : $row['groups'];
        }

        return $data;
    }

    private function humanSize(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB'] as $i => $unit) {
            if ($bytes < 1024 ** ($i + 1) || $unit === 'GB') {
                return ($i === 0 ? $bytes : round($bytes / 1024 ** $i, 1)) . ' ' . $unit;
            }
        }
        return '';
    }
}
