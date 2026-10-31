<?php
/**
 * SMCstylus_ProductAttachments – Amasty import report.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Model\Import\Amasty;

class Report
{
    /** @var bool false when the Amasty tables are not there */
    public bool $available = true;
    public bool $dryRun = false;
    /** @var array<string, int> */
    public array $count = [
        'files' => 0, 'created' => 0, 'already' => 0, 'products' => 0, 'store_rows' => 0, 'amasty_store_rows' => 0,
        'downloads' => 0, 'downloads_orphan' => 0, 'icons' => 0, 'category_links_skipped' => 0,
    ];
    /** @var string[] */
    public array $dedupes = [];
    /** @var array<int, string[]> amasty file id => reasons (imported inactive, needs_review) */
    public array $invalid = [];
    /** @var array<int, string> amasty file id => path */
    public array $missing = [];
    /** @var array<int, string> amasty file id => error */
    public array $failed = [];
    /** @var string[] */
    public array $notes = [];
    /** @var string[] lost information (mixed link scopes, dropped per store values) */
    public array $warnings = [];
    /** @var array<int, string[]> amasty file id => why it is (or would be) imported with needs_review */
    public array $review = [];
    /** @var array<int, string> amasty file id => download row count that does not match the Amasty report */
    public array $mismatch = [];
    /** @var string[] */
    public array $iconErrors = [];
    /** @var ?bool null = not checked */
    public ?bool $readOnly = null;
    /** @var string[] */
    public array $readOnlyDetail = [];

    /** true when something needs attention: the command exits non-zero */
    public function hasProblems(): bool
    {
        return !$this->available || $this->readOnly === false || $this->failed || $this->missing || $this->iconErrors || $this->mismatch;
    }

    public function text(): string
    {
        if (!$this->available) {
            return "The Amasty tables are not there; nothing to import.\n";
        }
        $c = $this->count;
        $l = [$this->dryRun ? 'DRY RUN - nothing was written.' : 'IMPORT DONE.', ''];
        $l[] = sprintf('Files:            %d read, %d %s, %d already imported earlier', $c['files'], $c['created'], $this->dryRun ? 'to import' : 'imported', $c['already']);
        $l[] = sprintf('Products linked:  %d', $c['products']);
        $l[] = sprintf('Store rows:       %d in Amasty -> %d explicit values in the module (store 0 + differences only)', $c['amasty_store_rows'], $c['store_rows']);
        $l[] = sprintf('Downloads:        %d %s (%d without a file, skipped)', $c['downloads'], $this->dryRun ? 'to import' : 'imported', $c['downloads_orphan']);
        $l[] = sprintf('Icons:            %d %s', $c['icons'], $this->dryRun ? 'to import' : 'imported');
        $l[] = sprintf('Skipped:          %d category links (category 0 or unused, never imported)', $c['category_links_skipped']);
        $l[] = sprintf('Dedupes:          %s', $this->dedupes ? implode('; ', $this->dedupes) : 'none');
        $l[] = sprintf('Validation:       %d file(s) imported INACTIVE with needs_review', count($this->invalid));
        foreach ($this->invalid as $id => $reasons) {
            $l[] = sprintf('  file %d: %s', $id, implode(' | ', $reasons));
        }
        $l[] = sprintf('Missing sources:  %d', count($this->missing));
        foreach ($this->missing as $id => $path) {
            $l[] = sprintf('  file %d: %s', $id, $path);
        }
        $l[] = sprintf('Failed:           %d', count($this->failed));
        foreach ($this->failed as $id => $e) {
            $l[] = sprintf('  file %d: %s', $id, $e);
        }
        if (!$this->dryRun && isset($this->count['daily_rebuilt'])) {
            $l[] = sprintf('Daily totals:     rebuilt for %d attachment(s)', $this->count['daily_rebuilt']);
        }
        $l[] = sprintf('Needs review:     %d file(s) with mixed link scopes or dropped per product values', count($this->review));
        foreach ($this->review as $id => $reasons) {
            $l[] = sprintf('  file %d: %s', $id, implode(' | ', $reasons));
        }
        $l[] = sprintf('Download mismatch: %d file(s)', count($this->mismatch));
        foreach ($this->mismatch as $id => $m) {
            $l[] = sprintf('  file %d: %s', $id, $m);
        }
        foreach ($this->warnings as $w) {
            $l[] = 'Warning: ' . $w;
        }
        foreach ($this->iconErrors as $e) {
            $l[] = 'Icon not imported: ' . $e;
        }
        foreach ($this->notes as $n) {
            $l[] = 'Note: ' . $n;
        }
        if ($this->readOnly !== null) {
            $l[] = 'Amasty read only: ' . ($this->readOnly ? 'YES, tables and files unchanged' : 'NO - CHANGED');
            foreach ($this->readOnlyDetail as $d) {
                $l[] = '  ' . $d;
            }
        }

        return implode("\n", $l) . "\n";
    }
}
