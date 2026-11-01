<?php
/**
 * SMCstylus_ProductAttachments – Attachment.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\Model\AbstractModel;
use SMCstylus\ProductAttachments\Api\Data\AttachmentInterface;
use SMCstylus\ProductAttachments\Model\ResourceModel\Attachment as AttachmentResource;

class Attachment extends AbstractModel implements AttachmentInterface
{
    protected function _construct(): void
    {
        $this->_init(AttachmentResource::class);
    }

    public function getCode(): string
    {
        return (string)$this->getData('code');
    }

    public function getType(): string
    {
        return (string)$this->getData('type');
    }

    public function getPath(): string
    {
        return (string)$this->getData('path');
    }

    public function getExt(): string
    {
        return (string)$this->getData('ext');
    }

    public function getMime(): string
    {
        return (string)$this->getData('mime');
    }

    public function getSize(): int
    {
        return (int)$this->getData('size');
    }

    public function getSha256(): string
    {
        return (string)$this->getData('sha256');
    }

    public function getToken(): string
    {
        return (string)$this->getData('token');
    }

    public function getMode(): string
    {
        return (string)($this->getData('mode') ?? 'download');
    }

    public function getSectionId(): ?int
    {
        $v = $this->getData('section_id');

        return $v === null || $v === '' ? null : (int)$v;
    }

    public function isActive(): bool
    {
        return (bool)($this->getData('is_active') ?? true);
    }

    public function needsReview(): bool
    {
        return (bool)$this->getData('needs_review');
    }

    public function getSource(): ?string
    {
        return $this->getData('source') ?: null;
    }

    public function getSourceId(): ?int
    {
        $v = $this->getData('source_id');

        return $v === null || $v === '' ? null : (int)$v;
    }

    public function getStoreValues(): array
    {
        return (array)$this->getData('store_values');
    }

    public function getGroupIds(): array
    {
        return (array)$this->getData('group_ids');
    }

    public function getProductPositions(): array
    {
        return (array)$this->getData('product_positions');
    }

    public function getProductLinks(): array
    {
        return (array)$this->getData('product_links');
    }

    public function resolve(string $field, int $storeId)
    {
        $all = $this->getStoreValues();

        return $all[$storeId][$field] ?? $all[0][$field] ?? null;
    }
}
