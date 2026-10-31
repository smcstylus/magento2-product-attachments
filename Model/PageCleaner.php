<?php
/**
 * SMCstylus_ProductAttachments – Page cache cleaner.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContextFactory;
use SMCstylus\MainCore\Logger\LoggerManager;

/**
 * Cleans the full page cache (and Varnish, through clean_cache_by_tags) of the pages that show attachments.
 */
class PageCleaner
{
    public function __construct(
        private readonly CacheContextFactory $cacheContextFactory,
        private readonly ManagerInterface $events,
        private readonly LoggerManager $loggers
    ) {
    }

    /** Every page that shows any attachment (settings or sections changed). */
    public function cleanAll(): void
    {
        $this->clean([], [], [ProductFiles::TAG]);
    }

    /**
     * @param int[]    $productIds    product pages (cat_p_<id>)
     * @param int[]    $attachmentIds smcatt_<id>
     * @param string[] $tags          plain tags, e.g. smcatt
     */
    public function clean(array $productIds, array $attachmentIds = [], array $tags = []): void
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        // widget pages list files by code or section, so a changed file may belong on them without a smcatt_<id> yet
        $attachmentIds && $tags[] = ProductFiles::TAG . '_widget';
        if (!$productIds && !$attachmentIds && !$tags) {
            return;
        }
        try {
            $context = $this->cacheContextFactory->create();
            $productIds && $context->registerEntities(Product::CACHE_TAG, $productIds);
            $attachmentIds && $context->registerEntities(ProductFiles::TAG, array_map('intval', $attachmentIds));
            $tags && $context->registerTags($tags);
            $this->events->dispatch('clean_cache_by_tags', ['object' => $context]);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_ProductAttachments')->error('Page cache not cleaned: ' . $e->getMessage());
        }
    }
}
