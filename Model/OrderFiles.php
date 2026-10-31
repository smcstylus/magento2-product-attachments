<?php
/**
 * SMCstylus_ProductAttachments – Files of an order.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

/**
 * The files for every item of an order, fetched once per order (the item renderer asks once per item).
 */
class OrderFiles
{
    /** Only the last order/group/store is kept, so a long-running process never grows. @var array<string, array> */
    private array $memo = [];

    public function __construct(private readonly ProductFiles $files)
    {
    }

    /**
     * @param \Magento\Sales\Model\Order\Item $item
     * @return list<array{title: ?string, items: list<array>}>
     */
    public function forItem($item, int $groupId, int $storeId): array
    {
        $order = $item->getOrder();
        $key = $order->getId() . '|' . $groupId . '|' . $storeId;
        isset($this->memo[$key]) || $this->memo = [];
        $this->memo[$key] ??= $this->files->forProducts(
            array_map(static fn($i) => (int)$i->getProductId(), $order->getAllItems()),
            $storeId,
            $groupId
        );

        return $this->memo[$key][(int)$item->getProductId()] ?? [];
    }

    public function url(string $baseUrl, array $item, int $productId): string
    {
        return $this->files->url($baseUrl, $item, $productId);
    }
}
