<?php
/**
 * SMCstylus_ProductAttachments – File form block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\File;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Session;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use SMCstylus\ProductAttachments\Model\Attachment;
use SMCstylus\ProductAttachments\Model\AttachmentFactory;
use SMCstylus\ProductAttachments\Model\AttachmentRepository;
use SMCstylus\ProductAttachments\Model\Config;

/** Data for the file form. After a failed save the posted values (kept in the session) win over the stored ones. */
class Edit extends Template
{
    private ?Attachment $attachment = null;
    private array $posted;

    public function __construct(
        Context $context,
        private readonly AttachmentRepository $repository,
        private readonly AttachmentFactory $factory,
        private readonly ProductCollectionFactory $products,
        private readonly GroupCollectionFactory $groups,
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        Session $session,
        array $data = []
    ) {
        parent::__construct($context, $data);
        // posted values belong to one form (id 0 = new); another form never sees them, and they are used once
        $posted = (array)$session->getData('smcatt_form', true);
        $postedId = (int)$session->getData('smcatt_form_id', true);
        $this->posted = $postedId === (int)$this->getRequest()->getParam('id') ? $posted : [];
    }

    public function attachment(): Attachment
    {
        if ($this->attachment === null) {
            try {
                $this->attachment = $this->repository->get((int)$this->getRequest()->getParam('id'));
            } catch (NoSuchEntityException $e) {
                $this->attachment = $this->factory->create();
            }
        }

        return $this->attachment;
    }

    public function isNew(): bool
    {
        return !$this->attachment()->getId();
    }

    /** Posted value if the last save failed, else the stored one. */
    public function value(string $key, $stored)
    {
        return array_key_exists($key, $this->posted) ? $this->posted[$key] : $stored;
    }

    public function wasPosted(): bool
    {
        return $this->posted !== [];
    }

    public function canManage(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_ProductAttachments::manage');
    }

    /** @return array<int, string> store id => name, 0 first */
    public function stores(): array
    {
        $out = [0 => (string)__('All store views (default values)')];
        foreach ($this->_storeManager->getStores() as $s) {
            $out[(int)$s->getId()] = $s->getWebsite()->getName() . ' / ' . $s->getName();
        }

        return $out;
    }

    /** @return array{label: ?string, filename: ?string, is_visible: ?bool} */
    public function storeValues(int $storeId): array
    {
        $posted = $this->posted['stores'][$storeId] ?? null;
        if ($posted !== null) {
            $vis = $posted['is_visible'] ?? '';

            return [
                'label' => !empty($posted['default_label']) ? null : (string)($posted['label'] ?? ''),
                'filename' => !empty($posted['default_filename']) ? null : (string)($posted['filename'] ?? ''),
                'is_visible' => !empty($posted['default_is_visible']) || $vis === '' ? null : (bool)$vis,
            ];
        }

        return $this->attachment()->getStoreValues()[$storeId] ?? ['label' => null, 'filename' => null, 'is_visible' => null];
    }

    /** @return array<int, string> customer group id => code */
    public function customerGroups(): array
    {
        $out = [];
        foreach ($this->groups->create() as $g) {
            $out[(int)$g->getId()] = (string)$g->getCode();
        }

        return $out;
    }

    /** @return int[] */
    public function selectedGroups(): array
    {
        return array_map('intval', (array)$this->value('groups', $this->attachment()->getGroupIds()));
    }

    /** @return array<int, string> section id => title (default view) or code */
    public function sections(): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from(['s' => $this->resource->getTableName('smcstylus_attachment_section')], ['section_id'])
            ->joinLeft(['t' => $this->resource->getTableName('smcstylus_attachment_section_store')], 't.section_id = s.section_id AND t.store_id = 0', [])
            ->columns(['title' => 'COALESCE(t.title, s.code)'])->order('s.position')->order('s.section_id');

        return array_map('strval', $db->fetchPairs($select));
    }

    /** @return array<int, string> store id => name for a product link, 0 = all store views */
    public function linkStores(): array
    {
        return [0 => (string)__('All Store Views')] + $this->stores();
    }

    /** @return list<array{id: int, sku: string, name: string, store: int, position: int}> one row per product and store view */
    public function linkedProducts(): array
    {
        if ($this->wasPosted()) {
            // an empty post means every product was removed
            $links = array_map(static fn($v) => is_array($v) ? array_map('intval', $v) : [0 => (int)$v], (array)($this->posted['products'] ?? []));
        } else {
            $links = $this->attachment()->getProductLinks();
        }
        if (!$links) {
            return [];
        }
        $out = [];
        foreach ($this->products->create()->addAttributeToSelect('name')->addIdFilter(array_keys($links)) as $p) {
            foreach ($links[(int)$p->getId()] as $sid => $pos) {
                $out[] = ['id' => (int)$p->getId(), 'sku' => (string)$p->getSku(), 'name' => (string)$p->getName(), 'store' => (int)$sid, 'position' => (int)$pos];
            }
        }
        usort($out, static fn(array $a, array $b) => [$a['position'], $a['sku'], $a['store']] <=> [$b['position'], $b['sku'], $b['store']]);

        return $out;
    }

    /** The public link a visitor would use; the file name part is cosmetic. */
    public function downloadUrl(): string
    {
        $a = $this->attachment();
        $store = $this->_storeManager->getDefaultStoreView() ?: $this->_storeManager->getStore();

        return rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_WEB), '/') . '/smcfile/get/' . $a->getToken() . '/' . rawurlencode($a->getCode() . '.' . $a->getExt());
    }

    /** Admin preview: opens the stored file with no visibility check and no statistics. */
    public function previewUrl(): string
    {
        return $this->getUrl('smcattachments/file/download', ['id' => (int)$this->attachment()->getId()]);
    }

    public function humanSize(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
    }

    public function maxMb(): int
    {
        return $this->config->getMaxMb();
    }

    /** Largest file the browser should even try to send: the smaller of the setting and the PHP limits. */
    public function uploadLimitBytes(): int
    {
        $ini = static function (string $k): int {
            $v = trim((string)ini_get($k));
            $n = (int)$v;
            $u = strtolower(substr($v, -1));

            return $n * ($u === 'g' ? 1073741824 : ($u === 'm' ? 1048576 : ($u === 'k' ? 1024 : 1)));
        };
        $limits = array_filter([$this->maxMb() * 1048576, $ini('upload_max_filesize'), $ini('post_max_size')], static fn(int $n) => $n > 0);

        return (int)min($limits);
    }

    public function allowedExtensions(): string
    {
        return implode(', ', $this->config->getAllowedExtensions());
    }

    /** Texts and URLs for the form script. */
    public function jsConfig(): array
    {
        return [
            'searchUrl' => $this->getUrl('smcattachments/file/search'),
            'maxBytes' => $this->uploadLimitBytes(),
            'texts' => [
                'tooBig' => (string)__('The file is larger than %1 MB.', round($this->uploadLimitBytes() / 1048576, 2)),
                'remove' => (string)__('Remove'),
                'deleteTitle' => (string)__('Delete file'),
                'deleteMessage' => (string)__('Delete this file and its stored copy? Product pages will stop showing it.'),
            ],
        ];
    }
}
