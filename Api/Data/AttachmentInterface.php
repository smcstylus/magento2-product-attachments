<?php
/**
 * SMCstylus_ProductAttachments – Attachment contract.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Api\Data;

interface AttachmentInterface
{
    public const TYPES = ['file', 'link'];
    public const MODES = ['download', 'inline'];

    public function getId();

    public function getCode(): string;

    public function getType(): string;

    /** Relative storage path ("ab/<token>.<ext>") for a file, the URL for a link. */
    public function getPath(): string;

    public function getExt(): string;

    public function getMime(): string;

    public function getSize(): int;

    public function getSha256(): string;

    public function getToken(): string;

    public function getMode(): string;

    public function getSectionId(): ?int;

    public function isActive(): bool;

    public function needsReview(): bool;

    public function getSource(): ?string;

    public function getSourceId(): ?int;

    /** @return array<int, array{label: ?string, filename: ?string, is_visible: ?bool}> store id => values, null = use default */
    public function getStoreValues(): array;

    /** @return int[] customer group ids; empty = every group */
    public function getGroupIds(): array;

    /** @return array<int, int> product id => position (the first link of each product, whatever its store view) */
    public function getProductPositions(): array;

    /** @return array<int, array<int, int>> product id => store id (0 = all store views) => position */
    public function getProductLinks(): array;

    /** Store value, else the default (store 0) value, else null. */
    public function resolve(string $field, int $storeId);
}
