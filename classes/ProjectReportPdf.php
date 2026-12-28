<?php
/**
 * Project report PDF (Αναφορά Έργου), A4.
 * The caller must load TCPDF and helpers/greek_weekday.php first.
 *
 * Page breaks are handled here (not by TCPDF) so that rows never split
 * and table headers repeat on every page.
 */
class ProjectReportPdf extends TCPDF {
    private const DARK   = [31, 42, 55];
    private const GREEN  = [90, 158, 47];
    private const ORANGE = [238, 125, 0];
    private const INK    = [31, 42, 55];
    private const GREY   = [100, 116, 139];
    private const LINE   = [226, 232, 240];
    private const ZEBRA  = [248, 250, 252];
    private const TOTAL  = [238, 246, 233];
    private const DAY    = [255, 246, 214];
    private const WHITE  = [255, 255, 255];
    private const FACE   = 'freesans'; // DejaVu draws a spike on top of Δ in browser PDF viewers
    private const LEFT   = 14;
    private const WIDTH  = 182;
    private const BOTTOM = 278;

    private array $company = [];
    private string $reportName = '';
    private string $period = '';

    /**
     * @param array $d project report data: settings, customer, reportName, fromDate, toDate, tasks,
     *                 techByTask, materials, labor, totals, hideLaborPrices, hideMaterialsPrices,
     *                 reportNotes, showTasks, showTechnicianNames, projectTotal, pricesIncludeVat
     */
    public static function build(array $d): self {
        $pdf = new self('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->company = array_map([self::class, 'plain'], $d['settings']);
        $pdf->reportName = self::plain($d['reportName']);
        $pdf->period = ($d['fromDate'] && $d['toDate'])
            ? date('d/m/Y', strtotime($d['fromDate'])) . ' – ' . date('d/m/Y', strtotime($d['toDate']))
            : 'Όλη η περίοδος έργου';

        $pdf->SetCreator('HandyCRM');
        $pdf->SetAuthor($pdf->company['company_name'] ?? 'HandyCRM');
        $pdf->SetTitle('Αναφορά Έργου - ' . $pdf->reportName);
        $pdf->SetMargins(self::LEFT, 22, self::LEFT);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(14);
        $pdf->SetAutoPageBreak(false, 297 - self::BOTTOM);
        $pdf->setCellPaddings(2, 0, 2, 0);
        $pdf->AddPage();

        $pdf->cover($d);
        if (!empty($d['labor'])) {
            $pdf->indicators($d);
        }
        if ($d['showTasks'] && !empty($d['tasks'])) {
            $pdf->tasksTable($d);
        }
        if (!$d['showTasks'] && $d['showTechnicianNames'] && !empty($d['labor']) && !empty($d['tasks'])) {
            $pdf->techniciansPerDay($d);
        }
        if (!empty($d['materials'])) {
            $pdf->materialsTable($d);
        }
        if (!empty($d['labor'])) {
            $pdf->laborTable($d);
        }
        $pdf->summary($d);
        $pdf->notes(self::plain($d['reportNotes'] ?? ''));

        return $pdf;
    }

    /** Running header on page 2 onwards; page 1 has its own cover block. */
    public function Header() {
        if ($this->getPage() === 1) {
            return;
        }
        $this->Rect(0, 0, 210, 14, 'F', [], self::DARK);
        $this->Rect(0, 14, 210, 1.2, 'F', [], self::ORANGE);
        $this->put(self::LEFT - 2, 4.5, 130, 'Αναφορά Έργου · ' . $this->reportName, 10, 'B', self::WHITE);
        $this->put(130, 4.5, 68, $this->period, 9, '', self::WHITE, 'R');
    }

    public function Footer() {
        $y = 283;
        $this->Line(self::LEFT, $y, self::LEFT + self::WIDTH, $y, ['width' => 0.2, 'color' => self::LINE]);
        $line = implode(' · ', array_filter([
            $this->company['company_name'] ?? '',
            $this->company['company_phone'] ?? '',
            $this->company['company_email'] ?? '',
        ]));
        $this->put(self::LEFT - 2, $y + 2, 140, $line, 7.5, '', self::GREY);
        $this->put(150, $y + 2, 48, 'Σελίδα ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 7.5, '', self::GREY, 'R');
        $this->put(150, $y + 6, 48, date('d/m/Y H:i'), 7, '', self::GREY, 'R');
    }

    // ── Blocks ──────────────────────────────────────────────────────────

    private function cover(array $d): void {
        $logo = !empty($this->company['company_logo']) ? __DIR__ . '/../' . $this->company['company_logo'] : null;
        $lines = [];
        if ($logo !== null && is_file($logo)) {
            $this->Image($logo, self::LEFT, 9, 62, 18, '', '', '', false, 300, '', false, false, 0, 'LM');
        } else {
            $lines[] = $this->company['company_name'] ?? '';
        }
        $lines[] = $this->company['company_address'] ?? '';
        $lines[] = !empty($this->company['company_phone']) ? 'Τηλ. ' . $this->company['company_phone'] : '';
        $lines[] = $this->company['company_email'] ?? '';
        $lines[] = !empty($this->company['company_tax_id']) ? 'ΑΦΜ ' . $this->company['company_tax_id'] : '';
        $y = 9;
        foreach (array_filter($lines) as $line) {
            $y = $this->put(96, $y, 102, $line, 8.5, '', self::GREY, 'R');
        }

        // Title band
        $top = max(33, $y + 3);
        $this->setFontFor(15, 'B');
        $nameHeight = $this->getStringHeight(122, $this->reportName);
        $band = max(19, $nameHeight + 11);
        $this->Rect(0, $top, 210, $band, 'F', [], self::DARK);
        $this->Rect(0, $top + $band, 210, 1.5, 'F', [], self::ORANGE);
        $this->put(self::LEFT - 2, $top + 3.5, 122, 'ΑΝΑΦΟΡΑ ΕΡΓΟΥ', 8, '', self::LINE);
        $this->put(self::LEFT - 2, $top + 8, 122, $this->reportName, 15, 'B', self::WHITE);
        $this->put(134, $top + 3.5, 64, 'ΠΕΡΙΟΔΟΣ', 8, '', self::LINE, 'R');
        $this->put(134, $top + 8.5, 64, $this->period, 11.5, 'B', self::WHITE, 'R');

        // Customer and report date
        $c = array_map([self::class, 'plain'], $d['customer'] ?: []);
        $person = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
        $company = $c['company_name'] ?? '';
        $start = $top + $band + 5;
        $y = $this->put(self::LEFT - 2, $start, 130, 'ΠΕΛΑΤΗΣ', 8, '', self::GREY);
        $y = $this->put(self::LEFT - 2, $y + 0.5, 130, $company !== '' ? $company : $person, 11, 'B', self::INK);
        $details = [
            $company !== '' ? $person : '',
            $c['address'] ?? '',
            implode(', ', array_filter([$c['postal_code'] ?? '', $c['city'] ?? ''])),
            !empty($c['tax_id']) ? 'ΑΦΜ ' . $c['tax_id'] : '',
            !empty($c['phone']) ? 'Τηλ. ' . $c['phone'] : '',
            $c['email'] ?? '',
        ];
        foreach (array_filter($details) as $line) {
            $y = $this->put(self::LEFT - 2, $y, 130, $line, 9, '', self::INK);
        }
        $this->put(148, $start, 50, 'ΗΜΕΡΟΜΗΝΙΑ ΑΝΑΦΟΡΑΣ', 8, '', self::GREY, 'R');
        $this->put(148, $start + 4.5, 50, date('d/m/Y'), 10, 'B', self::INK, 'R');
        $this->SetY($y + 4);
    }

    private function indicators(array $d): void {
        $dates = [];
        foreach ($d['tasks'] as $task) {
            $isRange = ($task['task_type'] ?? '') === 'date_range';
            $from = strtotime((string)($isRange ? $task['date_from'] : $task['display_date']));
            $to = $isRange ? strtotime((string)$task['date_to']) : $from;
            if ($from === false || $to === false) {
                continue;
            }
            // Count only the days inside the selected period
            if ($d['fromDate'] && $d['toDate']) {
                $from = max($from, strtotime($d['fromDate']));
                $to = min($to, strtotime($d['toDate']));
            }
            for ($day = $from; $day <= $to; $day = strtotime('+1 day', $day)) {
                $dates[date('Y-m-d', $day)] = true;
            }
        }
        $this->boxes([
            ['value' => (string)count($dates), 'label' => 'ημέρες εργασίας', 'valueFirst' => true],
            ['value' => (string)$d['totals']['total_workers'], 'label' => 'τεχνικοί', 'valueFirst' => true],
            ['value' => self::days($d['totals']['total_days']), 'label' => 'ημερομίσθια', 'valueFirst' => true],
            ['value' => self::days($d['totals']['total_hours']), 'label' => 'ώρες', 'valueFirst' => true],
        ]);
    }

    private function tasksTable(array $d): void {
        $hasLabor = !empty($d['labor']);
        $withNames = $hasLabor && $d['showTechnicianNames'];
        if ($withNames) {
            $cols = [['Ημερομηνία', 25, 'L'], ['Περιγραφή', 95, 'L'], ['Τεχνικοί', 45, 'L'], ['Ημ/θια', 17, 'C']];
        } elseif ($hasLabor) {
            $cols = [['Ημερομηνία', 28, 'L'], ['Περιγραφή', 116, 'L'], ['Ημερομίσθια', 38, 'C']];
        } else {
            $cols = [['Ημερομηνία', 30, 'L'], ['Περιγραφή', 152, 'L']];
        }

        $rows = [];
        foreach ($d['tasks'] as $task) {
            $days = (float)($task['task_total_hours'] ?? 0) / 8;
            $cells = [
                $this->dateCell($task),
                ['t' => self::plain($task['description'] ?? ''), 'sub' => self::plain($task['notes'] ?? '')],
            ];
            if ($withNames) {
                $names = array_filter(explode('||', (string)($task['tech_names'] ?? '')), 'strlen');
                $cells[] = ['t' => $names ? implode("\n", array_map([self::class, 'plain'], $names)) : '-', 'size' => 8.5];
                $cells[] = $days > 0 ? ['t' => self::days($days), 'pill' => true] : ['t' => '-'];
            } elseif ($hasLabor) {
                $count = (int)($task['tech_count'] ?? 0);
                $cells[] = $count > 0
                    ? ['t' => 'Τεχνικοί: ' . $count, 'sub' => 'Ημερομίσθια: ' . self::days($days) . ' (8ωρα)']
                    : ['t' => 'Τεχνικοί: -'];
            }
            $rows[] = ['cells' => $cells];
        }
        $this->table('ΕΡΓΑΣΙΕΣ', '', $cols, $rows);
    }

    private function techniciansPerDay(array $d): void {
        $rows = [];
        foreach ($d['tasks'] as $task) {
            foreach ($d['techByTask'][(int)$task['id']] ?? [] as $i => $tech) {
                $hours = (float)$tech['hours'];
                $rows[] = [
                    // The first row of each day (the one carrying the date) is highlighted
                    'fill' => $i === 0 ? self::DAY : self::WHITE,
                    'cells' => [
                        $i === 0 ? $this->dateCell($task) : '',
                        self::plain($tech['technician_name']),
                        number_format($hours, 2, ',', '.') . 'h',
                        self::days($hours / 8),
                    ],
                ];
            }
        }
        $cols = [['Ημερομηνία', 32, 'L'], ['Τεχνικός', 90, 'L'], ['Ώρες', 28, 'R'], ['Ημερομίσθια', 32, 'R']];
        $this->table('ΤΕΧΝΙΚΟΙ ΑΝΑ ΗΜΕΡΑ', '', $cols, $rows);
    }

    private function materialsTable(array $d): void {
        $hide = $d['hideMaterialsPrices'];
        $cols = $hide
            ? [['Υλικό', 142, 'L'], ['Ποσότητα', 40, 'R']]
            : [['Υλικό', 88, 'L'], ['Ποσότητα', 34, 'R'], ['Τιμή μον.', 28, 'R'], ['Σύνολο', 32, 'R']];
        $rows = [];
        foreach ($d['materials'] as $m) {
            $cells = [
                self::plain($m['material_name']),
                number_format((float)$m['total_quantity'], 2, ',', '.') . ' ' . self::plain($m['unit']),
            ];
            if (!$hide) {
                $cells[] = self::money($m['unit_cost']);
                $cells[] = ['t' => self::money($m['total_cost']), 'b' => true];
            }
            $rows[] = ['cells' => $cells];
        }
        $total = $hide ? null : ['Σύνολο υλικών', '', '', self::money($d['totals']['materials_cost'])];
        $this->table('ΥΛΙΚΑ (ΣΥΓΚΕΝΤΡΩΤΙΚΑ)', $hide ? '' : self::vatNote($d), $cols, $rows, $total);
    }

    private function laborTable(array $d): void {
        $hide = $d['hideLaborPrices'];
        $cols = $hide
            ? [['Τεχνικός', 112, 'L'], ['Ημερομίσθια', 38, 'R'], ['Ώρες', 32, 'R']]
            : [['Τεχνικός', 70, 'L'], ['Ημερομίσθια', 30, 'R'], ['Ώρες', 22, 'R'], ['Ωρομίσθιο', 28, 'R'], ['Σύνολο', 32, 'R']];
        $rows = [];
        foreach ($d['labor'] as $worker) {
            $cells = [
                self::plain($worker['worker_name']),
                self::days($worker['total_hours'] / 8),
                number_format((float)$worker['total_hours'], 2, ',', '.') . 'h',
            ];
            if (!$hide) {
                $cells[] = self::money($worker['hourly_rate']) . '/h';
                $cells[] = ['t' => self::money($worker['total_cost']), 'b' => true];
            }
            $rows[] = ['cells' => $cells];
        }
        $total = [
            'Σύνολο',
            self::days($d['totals']['total_days']),
            number_format((float)$d['totals']['total_hours'], 2, ',', '.') . 'h',
        ];
        if (!$hide) {
            $total[] = '';
            $total[] = self::money($d['totals']['labor_cost']);
        }
        $this->table('ΗΜΕΡΟΜΙΣΘΙΑ ΑΝΑ ΤΕΧΝΙΚΟ', $hide ? '' : self::vatNote($d), $cols, $rows, $total);
    }

    private function summary(array $d): void {
        $totals = $d['totals'];
        $hasMaterials = !empty($d['materials']);
        $hasLabor = !empty($d['labor']);
        $boxes = [];
        if ($hasMaterials) {
            $boxes[] = $d['hideMaterialsPrices']
                ? ['label' => 'ΕΙΔΗ ΥΛΙΚΩΝ', 'value' => (string)$totals['total_materials']]
                : ['label' => 'ΣΥΝΟΛΟ ΥΛΙΚΩΝ', 'value' => self::money($totals['materials_cost'])];
        }
        if ($hasLabor) {
            $boxes[] = $d['hideLaborPrices']
                ? ['label' => 'ΣΥΝΟΛΟ ΕΡΓΑΣΙΑΣ', 'value' => number_format((float)$totals['total_hours'], 2, ',', '.') . ' ώρες']
                : ['label' => 'ΣΥΝΟΛΟ ΕΡΓΑΣΙΑΣ', 'value' => self::money($totals['labor_cost'])];
        }
        // Grand total only when both sections exist and at least one of them shows prices
        if ($hasMaterials && $hasLabor && !($d['hideLaborPrices'] && $d['hideMaterialsPrices'])) {
            $boxes[] = ['label' => 'ΓΕΝΙΚΟ ΣΥΝΟΛΟ (' . mb_strtoupper(self::vatNote($d, false), 'UTF-8') . ')',
                        'value' => self::money($totals['total_cost']), 'dark' => true];
        }
        if ($boxes) {
            $this->boxes($boxes);
        }

        if ($d['projectTotal'] !== null && $d['projectTotal'] > 0) {
            $vatRate = (float)($d['vatRate'] ?? $d['settings']['default_vat_rate'] ?? 24);
            $vatLabel = rtrim(rtrim(number_format($vatRate, 2, ',', ''), '0'), ',');
            $this->boxes([[
                'label' => 'ΣΥΝΟΛΟ ΕΡΓΟΥ (ΧΩΡΙΣ ΦΠΑ)',
                'value' => self::money($d['projectTotal']),
                'sub'   => 'Με ΦΠΑ ' . $vatLabel . '%: ' . self::money($d['projectTotal'] * (1 + $vatRate / 100)),
                'dark'  => true,
            ]]);
        }
    }

    private function notes(string $notes): void {
        if ($notes === '') {
            return;
        }
        $this->ensureSpace(24);
        $this->sectionTitle('ΠΑΡΑΤΗΡΗΣΕΙΣ');
        // Free text may be longer than a page, so let TCPDF break it
        $this->SetAutoPageBreak(true, 297 - self::BOTTOM);
        $this->setFontFor(9.5);
        $this->SetTextColor(...self::INK);
        $this->SetFillColor(...self::ZEBRA);
        $this->setCellPaddings(3, 2, 3, 2);
        $this->MultiCell(self::WIDTH, 0, $notes, 0, 'L', true, 1, self::LEFT);
    }

    // ── Building blocks ─────────────────────────────────────────────────

    /**
     * @param array $cols  [label, width in mm, align]
     * @param array $rows  ['cells' => [string|array], 'fill' => ?rgb]
     * @param array|null $total  plain strings for a closing total row
     */
    private function table(string $title, string $note, array $cols, array $rows, ?array $total = null): void {
        if (!$rows) {
            return;
        }
        // Keep the title, the column header and the first row together
        $this->ensureSpace(17 + $this->rowHeight($cols, $rows[0]['cells']));
        $this->sectionTitle($title, $note);
        $this->tableHeader($cols);

        foreach ($rows as $i => $row) {
            $height = $this->rowHeight($cols, $row['cells']);
            if ($this->GetY() + $height > self::BOTTOM) {
                $this->AddPage();
                $this->tableHeader($cols);
            }
            $this->row($cols, $row['cells'], $height, $row['fill'] ?? ($i % 2 ? self::WHITE : self::ZEBRA));
        }

        if ($total !== null) {
            $cells = array_map(fn($t) => ['t' => $t, 'b' => true], $total);
            $height = $this->rowHeight($cols, $cells);
            $this->ensureSpace($height);
            $this->Line(self::LEFT, $this->GetY(), self::LEFT + self::WIDTH, $this->GetY(), ['width' => 0.5, 'color' => self::GREEN]);
            $this->row($cols, $cells, $height, self::TOTAL);
        }
        $this->SetY($this->GetY() + 5);
    }

    private function sectionTitle(string $title, string $note = ''): void {
        $y = $this->GetY();
        $this->Rect(self::LEFT, $y, 1.2, 5.5, 'F', [], self::ORANGE);
        $this->put(self::LEFT + 1, $y + 0.5, 130, $title, 10.5, 'B', self::INK);
        if ($note !== '') {
            $this->put(146, $y + 1.2, 52, 'Τιμές σε €, ' . $note, 7.5, '', self::GREY, 'R');
        }
        $this->SetY($y + 8);
    }

    private function tableHeader(array $cols): void {
        $x = self::LEFT;
        $y = $this->GetY();
        $this->Rect(self::LEFT, $y, self::WIDTH, 7.5, 'F', [], self::DARK);
        foreach ($cols as [$label, $width, $align]) {
            $this->put($x, $y + 1.8, $width, $label, 8.5, 'B', self::WHITE, $align);
            $x += $width;
        }
        $this->SetY($y + 7.5);
    }

    private function row(array $cols, array $cells, float $height, array $fill): void {
        $x = self::LEFT;
        $y = $this->GetY();
        $this->Rect(self::LEFT, $y, self::WIDTH, $height, 'F', [], $fill);
        foreach ($cols as $i => [, $width, $align]) {
            $cell = $this->cellData($cells[$i] ?? '');
            if ($cell['pill']) {
                $this->RoundedRect($x + ($width - 11) / 2, $y + 1.3, 11, 5, 2.5, '1111', 'F', [], self::GREEN);
                $this->put($x, $y + 1.9, $width, $cell['t'], 8.5, 'B', self::WHITE, 'C');
            } elseif ($cell['t'] !== '') {
                $bottom = $this->put($x, $y + 1.8, $width, $cell['t'], $cell['size'], $cell['b'] ? 'B' : '', self::INK, $align);
                if ($cell['sub'] !== '') {
                    $this->put($x, $bottom, $width, $cell['sub'], 8, '', self::GREY, $align);
                }
            }
            $x += $width;
        }
        $this->Line(self::LEFT, $y + $height, self::LEFT + self::WIDTH, $y + $height, ['width' => 0.2, 'color' => self::LINE]);
        $this->SetY($y + $height);
    }

    private function rowHeight(array $cols, array $cells): float {
        $height = 4;
        foreach ($cols as $i => [, $width]) {
            $cell = $this->cellData($cells[$i] ?? '');
            $this->setFontFor($cell['size'], $cell['b'] ? 'B' : '');
            $h = $cell['t'] !== '' ? $this->getStringHeight($width, $cell['t']) : 0;
            if ($cell['sub'] !== '') {
                $this->setFontFor(8);
                $h += $this->getStringHeight($width, $cell['sub']);
            }
            $height = max($height, $h);
        }
        return $height + 3.4;
    }

    private function cellData($cell): array {
        return (is_array($cell) ? $cell : ['t' => (string)$cell]) + ['t' => '', 'sub' => '', 'b' => false, 'size' => 9, 'pill' => false];
    }

    /** Row of equal boxes; a dark (total) box is wider. */
    private function boxes(array $boxes): void {
        $hasSub = !empty(array_column($boxes, 'sub'));
        $height = $hasSub ? 22 : 16;
        $this->ensureSpace($height + 4);
        $gap = 2.5;
        $weights = array_map(fn($b) => !empty($b['dark']) ? 1.5 : 1, $boxes);
        $unit = (self::WIDTH - $gap * (count($boxes) - 1)) / array_sum($weights);
        $x = self::LEFT;
        $y = $this->GetY();
        foreach ($boxes as $i => $box) {
            $width = $unit * $weights[$i];
            $dark = !empty($box['dark']);
            $this->Rect($x, $y, $width, $height, 'DF', ['all' => ['width' => 0.2, 'color' => self::LINE]], $dark ? self::DARK : self::WHITE);
            $this->Rect($x, $y, $width, 0.9, 'F', [], $dark ? self::ORANGE : self::GREEN);
            $first = !empty($box['valueFirst']); // indicators: number above its caption
            $this->put($x, $y + ($first ? 10 : 3), $width, $box['label'], 7.5, '', $dark ? self::LINE : self::GREY, 'C');
            $this->put($x, $y + ($first ? 3 : 7.5), $width, $box['value'], 14, 'B', $dark ? self::WHITE : self::INK, 'C');
            if (!empty($box['sub'])) {
                $this->put($x, $y + 15, $width, $box['sub'], 8.5, '', $dark ? self::LINE : self::GREY, 'C');
            }
            $x += $width + $gap;
        }
        $this->SetY($y + $height + 5);
    }

    private function ensureSpace(float $height): void {
        if ($this->GetY() + $height > self::BOTTOM) {
            $this->AddPage();
        }
    }

    private function setFontFor(float $size, string $style = ''): void {
        $this->SetFont(self::FACE, $style, $size);
    }

    /** Writes wrapped text at a position and returns the Y below it. */
    private function put(float $x, float $y, float $width, string $text, float $size, string $style, array $color, string $align = 'L'): float {
        $this->setFontFor($size, $style);
        $this->SetTextColor(...$color);
        $this->MultiCell($width, 0, $text, 0, $align, false, 1, $x, $y);
        return $this->GetY();
    }

    private function dateCell(array $task): array {
        if (($task['task_type'] ?? 'single_day') === 'date_range' && !empty($task['date_from']) && !empty($task['date_to'])) {
            $from = strtotime($task['date_from']);
            $to = strtotime($task['date_to']);
            return ['t' => date('d/m/Y', $from), 'b' => true,
                    'sub' => getGreekWeekday($from) . "\nέως " . date('d/m/Y', $to) . "\n" . getGreekWeekday($to)];
        }
        $ts = strtotime((string)($task['display_date'] ?? $task['task_date'] ?? $task['date_from'] ?? ''));
        return $ts === false ? ['t' => '-'] : ['t' => date('d/m/Y', $ts), 'b' => true, 'sub' => getGreekWeekday($ts)];
    }

    /** Some stored values are HTML-escaped (e.g. "&amp;"); a PDF needs the plain text. */
    private static function plain($value): string {
        return trim(html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Ημερομίσθια are fractional (hours / 8); max 2 decimals, trailing zeros trimmed. */
    private static function days($value): string {
        return rtrim(rtrim(number_format((float)$value, 2, ',', '.'), '0'), ',');
    }

    private static function money($value): string {
        return number_format((float)$value, 2, ',', '.') . ' €';
    }

    private static function vatNote(array $d, bool $lower = true): string {
        $note = !empty($d['pricesIncludeVat']) ? 'με ΦΠΑ' : 'χωρίς ΦΠΑ';
        // Greek capitals carry no accent
        return $lower ? $note : str_replace('χωρίς', 'χωρις', $note);
    }
}
