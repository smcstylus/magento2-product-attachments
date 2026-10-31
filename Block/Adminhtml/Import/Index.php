<?php
/**
 * SMCstylus_ProductAttachments – Amasty import page block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Import;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Session;
use SMCstylus\ProductAttachments\Controller\Adminhtml\Import\Apply;
use SMCstylus\ProductAttachments\Controller\Adminhtml\Import\Preview;
use SMCstylus\ProductAttachments\Model\Transfer\Importer as CsvImporter;
use SMCstylus\ProductAttachments\Model\Import\Amasty\Importer;
use SMCstylus\ProductAttachments\Model\Import\Amasty\Reader;

class Index extends Template
{
    public function __construct(
        Context $context,
        private readonly Importer $importer,
        private readonly Reader $reader,
        private readonly CsvImporter $csv,
        private readonly Session $session,
        array $data = []
    )
    {
        parent::__construct($context, $data);
    }

    public function counts(): array
    {
        $c = $this->reader->counts();
        $c['imported'] = $this->importer->importedCount();
        $c['available'] = (int)$this->reader->isAvailable();

        return $c;
    }

    /** Token of the preview to show: the one in the URL when this session staged it, else the newest staged one. */
    public function csvToken(): string
    {
        $tokens = array_values((array)$this->session->getData(Preview::SESSION_KEY));
        $want = (string)$this->getRequest()->getParam('token');

        return in_array($want, $tokens, true) ? $want : (string)end($tokens);
    }

    /** @return array{name: string, kind: string, notes: string[], rows: array}|null the staged upload's preview */
    public function csvPreview(): ?array
    {
        $token = $this->csvToken();
        try {
            return $token === '' ? null : $this->csv->preview($token);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Exporting needs the import/export right and the right to see the files. */
    public function canExport(): bool
    {
        return $this->_authorization->isAllowed('SMCstylus_ProductAttachments::import') && $this->_authorization->isAllowed('SMCstylus_ProductAttachments::files');
    }

    /** @return array{rows: array, notes: string[]}|null result of the last apply, shown once */
    public function csvReport(): ?array
    {
        $r = $this->session->getData(Apply::REPORT_KEY, true);

        return is_array($r) ? $r : null;
    }

    /** Errors first, then changes, then rows with nothing to do. */
    public function sortRows(array $rows): array
    {
        $rank = ['error' => 0, 'create' => 1, 'update' => 1, 'created' => 1, 'updated' => 1, 'skip' => 2];
        usort($rows, static fn($a, $b) => [$rank[$a['action']] ?? 3, $a['line']] <=> [$rank[$b['action']] ?? 3, $b['line']]);

        return $rows;
    }

    public function isDryRunRequested(): bool
    {
        return $this->getRequest()->isPost();
    }

    public function actionUrl(): string
    {
        return $this->getUrl('*/*/index');
    }

    /** Dry run only (POST); no checksum pass here, the command does that. */
    public function report(): string
    {
        try {
            return $this->importer->run(true, [], false)->text();
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }
}
