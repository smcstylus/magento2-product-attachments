<?php
/**
 * SMCstylus_ProductAttachments – Sections.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

/** Sections of the product tab: code, position and a title per store view (store 0 = default, required). */
class SectionRepository
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** @return list<array{id: int, code: string, position: int, titles: array<int, string>}> by position */
    public function getList(): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        foreach ($db->fetchAll($db->select()->from($this->t('smcstylus_attachment_section'))->order('position')->order('section_id')) as $r) {
            $out[(int)$r['section_id']] = ['id' => (int)$r['section_id'], 'code' => $r['code'], 'position' => (int)$r['position'], 'titles' => []];
        }
        foreach ($db->fetchAll($db->select()->from($this->t('smcstylus_attachment_section_store'))->order('store_id')) as $r) {
            $out[(int)$r['section_id']]['titles'][(int)$r['store_id']] = $r['title'];
        }

        return array_values($out);
    }

    public function get(int $id): ?array
    {
        foreach ($this->getList() as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<int, ?string> $titles store id => title; an empty one means "use default"; store 0 is required
     * @return int the section id
     */
    public function save(?int $id, string $code, int $position, array $titles): int
    {
        $code = trim($code);
        if (!preg_match('/^[a-z0-9_-]{1,64}$/', $code)) {
            throw new LocalizedException(__('The code may only contain a-z, 0-9, "_" and "-" (up to 64 characters).'));
        }
        $clean = [];
        foreach ($titles as $store => $title) {
            $title = trim((string)$title);
            if ($title !== '') {
                $clean[(int)$store] = mb_substr($title, 0, 255);
            }
        }
        if (!isset($clean[0])) {
            throw new LocalizedException(__('The default title is required.'));
        }
        $db = $this->resource->getConnection();
        $section = $this->t('smcstylus_attachment_section');
        $dup = $db->fetchOne("SELECT section_id FROM $section WHERE code = ?", [$code]);
        if ($dup !== false && (int)$dup !== (int)$id) {
            throw new LocalizedException(__('A section with this code already exists.'));
        }
        if ($id !== null && !$db->fetchOne("SELECT 1 FROM $section WHERE section_id = ?", [$id])) {
            throw new LocalizedException(__('This section no longer exists.'));
        }
        $stores = array_map('intval', $db->fetchCol('SELECT store_id FROM ' . $this->t('store')));
        $db->beginTransaction();
        try {
            if ($id === null) {
                $db->insert($section, ['code' => $code, 'position' => $position]);
                $id = (int)$db->lastInsertId($section);
            } else {
                $db->update($section, ['code' => $code, 'position' => $position], ['section_id = ?' => $id]);
            }
            $db->delete($this->t('smcstylus_attachment_section_store'), ['section_id = ?' => $id]);
            foreach ($clean as $store => $title) {
                if (in_array($store, $stores, true)) {
                    $db->insert($this->t('smcstylus_attachment_section_store'), ['section_id' => $id, 'store_id' => $store, 'title' => $title]);
                }
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return $id;
    }

    /** Titles go with it (cascade); its files become unsectioned (set null). */
    public function delete(int $id): void
    {
        $this->resource->getConnection()->delete($this->t('smcstylus_attachment_section'), ['section_id = ?' => $id]);
    }

    private function t(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
