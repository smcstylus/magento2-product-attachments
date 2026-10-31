<?php
/**
 * SMCstylus_ProductAttachments – Analytics block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-product-attachments
 */
declare(strict_types=1);

namespace SMCstylus\ProductAttachments\Block\Adminhtml\Analytics;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use SMCstylus\ProductAttachments\Model\Analytics\Report;

class Index extends Template
{
    private ?array $filter = null;
    private ?array $result = null;

    public function __construct(Context $context, private readonly Report $report, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function filter(): array
    {
        return $this->filter ??= $this->report->filter($this->getRequest());
    }

    public function result(): array
    {
        return $this->result ??= $this->report->run($this->filter());
    }

    public function stores(): array
    {
        return $this->report->stores();
    }

    public function groups(): array
    {
        return $this->report->groups();
    }

    /** Export link and form action keep the filter. */
    public function query(): array
    {
        $f = $this->filter();

        return ['f' => 1, 'preset' => $f['preset'], 'from' => $f['from'], 'to' => $f['to'], 'store' => $f['store'],
            'group' => $f['group'] < 0 ? '' : $f['group'], 'bots' => (int)$f['bots'], 'gran' => $f['gran']];
    }

    public function title(): \Magento\Framework\Phrase
    {
        $unit = ['day' => __('day'), 'week' => __('week'), 'month' => __('month')][$this->result()['bucket']];

        return __('Downloads per %1', $unit);
    }

    /** Accessible line chart: role=img with title and desc, one titled dot per point (the data table is the text alternative). */
    public function chart(): string
    {
        $e = $this->_escaper;
        $s = $this->result()['series'];
        $w = 900;
        $h = 280;
        [$l, $r, $t, $b] = [52, 16, 16, 34];
        $max = max(1, ...array_column($s, 'n'));
        $step = 10 ** (strlen((string)$max) - 1);
        $top = (int)(ceil($max / $step) * $step);
        $n = count($s);
        $x = static fn(int $i) => $n > 1 ? $l + ($w - $l - $r) * $i / ($n - 1) : $l + ($w - $l - $r) / 2;
        $y = static fn(int $v) => $t + ($h - $t - $b) * (1 - $v / $top);
        $svg = '<svg class="smcan-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-labelledby="smcan-t smcan-d" focusable="false">'
            . '<title id="smcan-t">' . $e->escapeHtml($this->title()) . '</title>'
            . '<desc id="smcan-d">' . $e->escapeHtml(__('%1 downloads from %2 to %3. The same numbers are in the table below the chart.', $this->result()['total'], $this->filter()['from'], $this->filter()['to'])) . '</desc>';
        for ($g = 0; $g <= 4; $g++) {
            $v = (int)round($top * $g / 4);
            $svg .= '<line class="smcan-grid" x1="' . $l . '" x2="' . ($w - $r) . '" y1="' . round($y($v), 1) . '" y2="' . round($y($v), 1) . '"/>'
                . '<text class="smcan-tick" x="' . ($l - 6) . '" y="' . round($y($v) + 4, 1) . '" text-anchor="end">' . $e->escapeHtml(number_format($v)) . '</text>';
        }
        $every = max(1, (int)ceil($n / 8));
        $pts = [];
        foreach ($s as $i => $p) {
            $pts[] = round($x($i), 1) . ',' . round($y($p['n']), 1);
            if ($i % $every === 0) {
                $svg .= '<text class="smcan-tick" x="' . round($x($i), 1) . '" y="' . ($h - 10) . '" text-anchor="' . ($x($i) > $w - 60 ? 'end' : 'middle') . '">' . $e->escapeHtml($p['label']) . '</text>';
            }
        }
        $base = round($y(0), 1);
        $svg .= '<polygon class="smcan-area" points="' . round($x(0), 1) . ',' . $base . ' ' . implode(' ', $pts) . ' ' . round($x($n - 1), 1) . ',' . $base . '"/>'
            . '<polyline class="smcan-line" points="' . implode(' ', $pts) . '"/>';
        if ($n <= 90) {
            foreach ($s as $i => $p) {
                $svg .= '<circle class="smcan-dot" cx="' . round($x($i), 1) . '" cy="' . round($y($p['n']), 1) . '" r="3"><title>'
                    . $e->escapeHtml($p['label'] . ': ' . $p['n']) . '</title></circle>';
            }
        }

        return $svg . '</svg>';
    }
}
