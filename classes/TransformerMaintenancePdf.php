<?php
/**
 * Exact Excel-layout PDF of a transformer maintenance report (Συντήρηση Υποσταθμού Μ.Τ.), A4.
 * Mirrors templates/maintenance_template_*.xlsx page-for-page:
 *   Page 1:       Customer info + checklist tables
 *   Pages 2..N+1: One page per transformer (oil or dry)
 *   Last page:    Observations/materials + signature & stamp
 */
class TransformerMaintenancePdf extends TCPDF {
    private const LEFT   = 10;
    private const RIGHT  = 10;
    private const WIDTH  = 190; // A4 (210) - LEFT - RIGHT
    private const FONT   = 'freesans'; // Clean Greek Δ in browser PDF viewers
    private const GRAY   = [191, 191, 191];
    private const BLACK  = [0, 0, 0];
    private const RED    = [220, 38, 38];
    private const WHITE  = [255, 255, 255];

    public function Header() {
        // No running header - exact match with Excel print output
    }

    public function Footer() {
        $this->SetY(-12);
        $this->SetFont(self::FONT, '', 8);
        $this->SetTextColor(0, 0, 0);
        $w = self::WIDTH / 3;
        $this->SetX(self::LEFT);
        $this->Cell($w, 6, 'ΕΝΤ-7.5.1-01-01', 0, 0, 'L');
        $this->Cell($w, 6, 'ΕΚΔ. 1η', 0, 0, 'C');
        $this->Cell($w, 6, 'ΕΓΚΡΙΣΗ: Σ.Κ.', 0, 0, 'R');
    }

    /**
     * Build the exact Excel-style PDF for a maintenance record.
     */
    public static function build(array $maintenance, array $transformers): self {
        if (!class_exists('TCPDF')) {
            require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
        }

        $pdf = new self('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('ECOWATT HandyCRM');
        $pdf->SetAuthor('ΚΩΣΤΑΣ Γ. ΣΦΑΚΙΑΝΑΚΗΣ & ΣΙΑ Ο.Ε.');
        $pdf->SetTitle('Συντήρηση υποσταθμού - ' . ($maintenance['customer_name'] ?? ''));
        $pdf->SetMargins(self::LEFT, 12, self::RIGHT);
        $pdf->SetHeaderMargin(0);
        $pdf->SetFooterMargin(12);
        $pdf->SetAutoPageBreak(false, 15);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.25);

        $hasOil = false;
        $hasDry = false;
        foreach ($transformers as $t) {
            if (($t['type'] ?? 'oil') === 'dry') {
                $hasDry = true;
            } else {
                $hasOil = true;
            }
        }
        $allDry  = $hasDry && !$hasOil;
        $isMixed = $hasDry && $hasOil;

        // Page 1: Customer info + checklist
        $pdf->AddPage();
        $pdf->renderChecklistPage($maintenance, $allDry, $isMixed);

        // Pages 2..N+1: One page per transformer
        foreach ($transformers as $idx => $t) {
            $pdf->AddPage();
            $pdf->renderTransformerPage($idx + 1, $t);
        }

        // Last page: Observations, materials, signature & stamp
        $pdf->AddPage();
        $pdf->renderObservationsPage($transformers);

        return $pdf;
    }

    /**
     * Page 1: Customer details + maintenance checklist (exact Excel sheet rows 1-37).
     */
    private function renderChecklistPage(array $m, bool $allDry, bool $isMixed): void {
        $x = self::LEFT;
        $y = 14;

        // Top customer block
        $this->SetFont(self::FONT, 'BU', 9.5);
        $this->SetTextColor(...self::BLACK);
        $this->SetXY($x, $y + 1);
        $this->Cell(48, 6, 'Στοιχεία Πελάτη', 0, 0, 'L');

        $bx = $x + 50;
        $lblW = 24;
        $valW = self::WIDTH - 50 - $lblW; // 116mm
        $rh = 5.5;

        $this->SetLineWidth(0.5);
        $this->Rect($bx, $y, $lblW + $valW, $rh * 4);
        $this->SetLineWidth(0.25);

        // Row 1: Όνομα
        $this->SetXY($bx, $y);
        $this->SetFont(self::FONT, '', 8.5);
        $this->Cell($lblW, $rh, ' Όνομα:', 'BR', 0, 'L');
        $this->Cell($valW, $rh, ' ' . trim((string)($m['customer_name'] ?? '')), 'B', 1, 'L');

        // Row 2: Διεύθυνση
        $this->SetXY($bx, $y + $rh);
        $this->Cell($lblW, $rh, ' Διεύθυνση:', 'BR', 0, 'L');
        $this->Cell($valW, $rh, ' ' . trim((string)($m['address'] ?? '')), 'B', 1, 'L');

        // Row 3: Τηλέφωνο | Φαξ
        $this->SetXY($bx, $y + $rh * 2);
        $this->Cell($lblW, $rh, ' Τηλέφωνο:', 'BR', 0, 'L');
        $this->Cell(48, $rh, ' ' . trim((string)($m['phone'] ?? '')), 'BR', 0, 'L');
        $this->Cell(14, $rh, ' Φαξ:', 'BR', 0, 'L');
        $this->Cell($valW - 62, $rh, '', 'B', 1, 'L');

        // Row 4: Λοιπά στοιχεία
        $this->SetXY($bx, $y + $rh * 3);
        $this->Cell($lblW, $rh, ' Λοιπά στοιχεία:', 'R', 0, 'L');
        $this->Cell($valW, $rh, ' ' . trim(preg_replace('/\s+/', ' ', (string)($m['other_details'] ?? ''))), 0, 1, 'L');

        // Dates bar
        $y += $rh * 4 + 6;
        $maintDate = !empty($m['maintenance_date']) ? date('d/m/Y', strtotime($m['maintenance_date'])) : '';
        $nextDate  = !empty($m['next_maintenance_date']) ? date('d/m/Y', strtotime($m['next_maintenance_date'])) : '';

        $this->SetFont(self::FONT, '', 8.5);
        $this->SetXY($x, $y);
        $this->Cell(50, 6, 'ΗΜ/ΝΙΑ ΣΥΝΤΗΡΗΣΗΣ :', 0, 0, 'L');
        $this->Cell(34, 6, $maintDate, 1, 0, 'L');
        $this->Cell(58, 6, 'ΗΜ/ΝΙΑ ΕΠΟΜΕΝΗΣ ΣΥΝΤΗΡΗΣΗΣ:', 1, 0, 'C');
        $this->Cell(self::WIDTH - 142, 6, $nextDate, 1, 1, 'C');

        $y += 6;

        // Column widths matching screenshot
        $c1 = 72;   // Description
        $c2 = 96;   // ΠΑΡΑΤΗΡΗΣΕΙΣ
        $c3 = self::WIDTH - $c1 - $c2; // 22mm ΕΛΕΓΧΟΣ

        $oilObs = $allDry ? 'ΞΗΡΟΥ ΤΥΠΟΥ' : ($isMixed ? 'ΚΑΛΟΣ (Μ/Σ ΕΛΑΙΟΥ)' : 'ΚΑΛΟΣ');
        $oilChk = $allDry ? '' : 'ΕΓΙΝΕ';
        $leakChk = 'ΕΓΙΝΕ';

        $sections = [
            'ΣΥΝΤΗΡΗΣΗ ΜΕΤΑΣΧΗΜΑΤΙΣΤΗ' => [
                ['ΕΛΕΓΧΟΣ ΣΤΑΘΜΗΣ ΛΑΔΙΟΥ', $oilObs, $oilChk],
                ["ΕΛΕΓΧΟΣ ΔΙΑΡΡΟΗΣ ΛΑΔΙΟΥ ΣΕ ΣΩΜΑ, ΒΑΝΑ,\nΜΟΝΩΤΗΡΑ", $oilObs, $leakChk],
                ['ΕΛΕΓΧΟΣ ΘΕΡΜΟΚΡΑΣΙΑΣ Μ/Σ', 'ΚΑΛΟΣ  30 C', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΣΥΛΙΚΑ ΣΕ ΑΝΑΠΝΕΥΣΤΙΚΟ ΟΡΓΑΝΟ', $oilObs, $oilChk],
                ['ΕΛΕΓΧΟΣ ΑΕΡΙΩΝ ΣΕ ΗΛΕΚ/ΝΟΜΟ BUCHHOLZ', $oilObs, $oilChk],
                ['ΕΞΑΕΡΙΣΜΟΣ Μ/Σ ΑΠΟ ΣΩΜΑ, ΜΟΝΩΤΗΡΕΣ', $oilObs, $oilChk],
                ['ΕΛΕΓΧΟΣ ΜΟΝΩΤΗΡΩΝ Μ.Τ.-Χ.Τ., ΚΑΘΑΡΙΣΜΟΣ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΑΚΡΟΚΙΒΩΤΙΩΝ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΚΑΛΗΣ ΚΑΤΑΣΤΑΣΗΣ ΚΕΛΥΦΟΥΣ Μ/Σ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ["ΚΑΘΑΡΙΣΜΟΣ ΕΞΑΡΤΗΜΑΤΩΝ, ΣΥΣΦΙΞΕΙΣ\nΑΚΡΟΔΕΚΤΩΝ", 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΔΕΙΓΜΑΤΟΛΗΨΙΑ ΛΑΔΙΟΥ', $oilObs, $oilChk],
                ['ΜΕΤΡΙΣΗ ΤΥΛΙΓΜΑΤΩΝ Μ/Σ', '', 'ΕΓΙΝΕ'],
                ['ΜΕΤΡΙΣΗ ΜΟΝΩΣΕΩΝ Μ/Σ', '', 'ΕΓΙΝΕ'],
            ],
            'ΣΥΝΤΗΡΗΣΗ ΜΕΣΗΣ ΤΑΣΗ - ΚΥΨΕΛΗΣ' => [
                ['ΕΛΕΓΧΟΣ ΑΚΡΟΚΙΒΩΤΙΩΝ ΕΣΩΤΤΕΡΙΚΟΥ ΧΩΡΟΥ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΑΚΡΟΚΙΒΩΤΙΩΝ ΕΞΩΤΤΕΡΙΚΟΥ ΧΩΡΟΥ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΑΣΦΑΛΕΙΩΝ ΠΡΟΣ Μ/Σ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΜΟΝΩΤΗΡΩΝ ΚΥΨΕΛΗΣ, ΚΑΘΑΡΙΣΜΟΣ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ["ΚΑΘΑΡΙΣΜΟΣ ΕΞΕΡΤΗΜΑΤΩΝ, ΕΠΑΦΩΝ, ΣΥΣΦΙΞΕΙΣ\nΑΚΡΟΔΕΚΤΩΝ", 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΛΕΙΤΟΥΡΓΙΑΣ ΑΦΥΓΡΑΝΣΗΣ ΚΥΨΕΛΗΣ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΜΕΤΗΣΗ ΜΟΝΩΣΕΩΝ ΚΑΛΩΔΙΩΝ Μ.Τ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
            ],
            'ΓΕΙΩΣΕΙΣ - ΠΡΟΣΤΑΣΙΑ' => [
                ['ΜΕΤΡΗΣΗ ΓΕΙΩΣΗΣ', '', 'ΕΓΙΝΕ'],
                ["ΕΛΕΓΧΟΣ ΛΕΙΤΟΥΡΓΙΑΣ ΑΥΤΟΜΑΤΙΣΜΟΥ\nΠΡΟΣΤΑΣΙΑΣ", 'ΛΕΙΤΟΥΡΓΕΙ', 'ΕΓΙΝΕ'],
            ],
            'ΓΕΝΙΚΗ ΣΥΝΤΗΡΗΣΗ' => [
                ['ΚΑΘΑΡΙΟΤΗΤΑ ΣΤΟΥΣ ΧΩΡΟΥΣ Μ/Σ, ΚΥΨΕΛΗΣ Μ.Τ.', '', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΠΥΡΟΣΒΕΣΤΗΡΩΝ ΣΤΟ ΧΩΡΟ ΤΟΥ Υ/Σ', 'ΕΧΕΙ ΚΕΝΤΡΙΚΗ ΠΥΡΑΣΦΑΛΕΙΑ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΑΕΡΙΣΜΟΥ Υ/Σ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΦΩΤΙΣΜΟΥ ΣΤΟ ΧΩΡΟ ΤΟΥ Υ/Σ', 'ΚΑΛΟΣ', 'ΕΓΙΝΕ'],
                ['ΕΛΕΓΧΟΣ ΥΠΑΡΞΗΣ ΠΙΝΑΚΙΔΩΝ ΚΙΝΔΥΝΟΥ', 'ΥΠΑΡΧΟΥΝ', 'ΕΓΙΝΕ'],
            ],
        ];

        $this->SetLineWidth(0.35);
        foreach ($sections as $title => $rows) {
            // Section header bar (gray)
            $this->SetFillColor(...self::GRAY);
            $this->SetFont(self::FONT, 'B', 8.5);
            $this->SetXY($x, $y);
            $this->Cell($c1, 6.2, ' ' . $title, 1, 0, 'L', true);
            $this->Cell($c2, 6.2, 'ΠΑΡΑΤΗΡΗΣΕΙΣ', 1, 0, 'C', true);
            $this->Cell($c3, 6.2, 'ΕΛΕΓΧΟΣ', 1, 1, 'C', true);
            $y += 6.2;

            // Section rows
            $this->SetFont(self::FONT, '', 7.4);
            foreach ($rows as [$desc, $obs, $chk]) {
                $isTwoLine = strpos($desc, "\n") !== false;
                $h = $isTwoLine ? 7.8 : 7.0;
                $this->SetXY($x, $y);
                $this->MultiCell($c1, $h, $desc, 1, 'L', false, 0, $x, $y, true, 0, false, true, $h, 'M');
                $this->MultiCell($c2, $h, $obs, 1, 'C', false, 0, $x + $c1, $y, true, 0, false, true, $h, 'M');
                $this->MultiCell($c3, $h, $chk, 1, 'C', false, 1, $x + $c1 + $c2, $y, true, 0, false, true, $h, 'M');
                $y += $h;
            }
        }
        $this->SetLineWidth(0.25);
    }

    /**
     * Pages 2..N+1: Individual transformer measurements page.
     */
    private function renderTransformerPage(int $num, array $t): void {
        $x = self::LEFT;
        $y = 24;
        $w = self::WIDTH;

        $power = trim((string)($t['power'] ?? ''));
        $ins   = trim((string)($t['insulation'] ?? ''));
        $coil  = trim((string)($t['coil_resistance'] ?? ''));
        $gnd   = trim((string)($t['grounding'] ?? ''));
        $isDry = ($t['type'] ?? 'oil') === 'dry';

        // Red label for transformer #2, #3, ...
        if ($num >= 2) {
            $this->SetFont(self::FONT, 'B', 9.5);
            $this->SetTextColor(...self::RED);
            $this->SetXY($x, $y - 6);
            $this->Cell($w, 5, 'ΜΕΤΑΣΧΗΜΑΤΙΣΤΗΣ #' . $num, 0, 1, 'C');
            $this->SetTextColor(...self::BLACK);
        }

        // Boxed title: ΜΕΤΡΗΣΕΙΣ Μ/Σ {power} KVA
        $this->SetLineWidth(0.4);
        $this->Rect($x, $y, $w, 10.5);
        $this->SetFont(self::FONT, 'BU', 9.5);
        $titleText = $num >= 2
            ? 'ΜΕΤΡΗΣΕΙΣ Μ/Σ "' . $power . '" ΚVA'
            : 'ΜΕΤΡΗΣΕΙΣ Μ/Σ ' . $power . ' ΚVA';
        $this->SetXY($x, $y);
        $this->Cell($w, 10.5, $titleText, 0, 1, 'C');
        $y += 17;

        // 1. ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ (narrower width like screenshot)
        $insW = 114;
        $this->grayBar($x, $y, $insW, 'ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ');
        $y += 6.5;
        $this->SetFont(self::FONT, '', 8.5);
        foreach (['Χ.Τ. ΠΡΟΣ ΚΕΛΥΦΟΣ:', 'Υ.Τ. ΠΡΟΣ ΚΕΛΥΦΟΣ:', 'Χ.Τ. - Υ.Τ. :'] as $lbl) {
            $this->SetXY($x, $y);
            $this->Cell(68, 7, ' ' . $lbl, 1, 0, 'L');
            $this->Cell(26, 7, ' ' . $ins, 1, 0, 'L');
            $this->Cell(20, 7, 'ΜΩ', 1, 1, 'C');
            $y += 7;
        }
        $y += 7;

        // 2. ΜΕΤΡΗΣΕΙΣ ΑΝΤΙΣΤΑΣΕΩΝ ΠΗΝΙΩΝ ΜΕΣΗΣ ΤΑΣΗΣ
        $this->grayBar($x, $y, $w, 'ΜΕΤΡΗΣΕΙΣ ΑΝΤΙΣΤΑΣΕΩΝ ΠΗΝΙΩΝ ΜΕΣΗΣ ΤΑΣΗΣ');
        $y += 6.5;
        $this->tripleRow($x, $y, $w, [
            ['VU:', $coil, 'Ω'],
            ['UW :', $coil, 'Ω'],
            ['WV :', $coil, 'Ω'],
        ], 'R');
        $y += 14;

        // 3. ΜΕΤΡΗΣΕΙΣ ΑΝΤΙΣΤΑΣΕΩΝ ΠΗΝΙΩΝ ΧΑΜΗΛΗΣ ΤΑΣΗΣ (fixed 0,05 Ω from template)
        $this->grayBar($x, $y, $w, 'ΜΕΤΡΗΣΕΙΣ ΑΝΤΙΣΤΑΣΕΩΝ ΠΗΝΙΩΝ ΧΑΜΗΛΗΣ ΤΑΣΗΣ');
        $y += 6.5;
        $this->tripleRow($x, $y, $w, [
            ['VU:', '0,05', 'Ω'],
            ['UW :', '0,05', 'Ω'],
            ['WV :', '0,05', 'Ω'],
        ], 'R');
        $y += 14;

        // 4. ΜΕΤΡΗΣΗ ΓΕΙΩΣΗΣ (narrower width like screenshot)
        $gndBarW = 74;
        $this->grayBar($x, $y, $gndBarW, 'ΜΕΤΡΗΣΗ ΓΕΙΩΣΗΣ');
        $y += 6.5;
        $this->SetFont(self::FONT, '', 8.5);
        $this->SetXY($x, $y);
        $this->Cell(26, 7, 'ΓΕΙΩΣΗ : ', 1, 0, 'R');
        $this->Cell(28, 7, $gnd . ' ', 1, 0, 'R');
        $this->Cell(20, 7, ' Ω', 1, 1, 'L');
        $y += 14;

        // 5. ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ ΚΑΛΩΔΙΩΝ Μ.Τ. ΚΥΨΕΛΗΣ - ΔΕΗ
        $this->grayBar($x, $y, $w, 'ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ ΚΑΛΩΔΙΩΝ Μ.Τ. ΚΥΨΕΛΗΣ - ΔΕΗ');
        $y += 6.5;
        $this->tripleRow($x, $y, $w, [
            ['R:', $ins, 'ΜΩ'],
            ['S:', $ins, 'ΜΩ'],
            ['T:', $ins, 'ΜΩ'],
        ], 'L');
        $y += 14;

        // 6. ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ ΚΑΛΩΔΙΩΝ Μ.Τ. ΚΥΨΕΛΗΣ - Μ/Σ
        $this->grayBar($x, $y, $w, 'ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΕΩΝ ΚΑΛΩΔΙΩΝ Μ.Τ. ΚΥΨΕΛΗΣ - Μ/Σ');
        $y += 6.5;
        $this->tripleRow($x, $y, $w, [
            ['VU:', $ins, 'ΜΩ'],
            ['UW :', $ins, 'ΜΩ'],
            ['WV :', $ins, 'ΜΩ'],
        ], 'L');
        $y += 14;

        // 7. ΜΕΤΡΗΣΗ ΔΙΑΣΠΑΣΗΣ ΛΑΔΙΟΥ (σε KV)
        $this->grayBar($x, $y, $w, 'ΜΕΤΡΗΣΗ ΔΙΑΣΠΑΣΗΣ ΛΑΔΙΟΥ (σε KV)');
        $y += 6.5;
        $colW = $w / 5; // 38mm each
        $this->SetFont(self::FONT, '', 8.5);
        foreach (['V1', 'V2', 'V3', 'V4', 'V5'] as $i => $lbl) {
            $this->SetXY($x + $i * $colW, $y);
            $this->Cell($colW, 7, $lbl, 1, 0, 'C');
        }
        $y += 7;

        if ($isDry) {
            // Merged ΞΗΡΟΥ ΤΥΠΟΥ row
            $this->SetXY($x, $y);
            $this->SetFont(self::FONT, '', 9);
            $this->Cell($w, 7.5, 'ΞΗΡΟΥ ΤΥΠΟΥ', 1, 1, 'C');
            $y += 7.5;

            // Average row without #DIV/0!
            $this->SetFont(self::FONT, '', 8.5);
            $this->SetXY($x, $y);
            $this->Cell($colW, 7, 'V =', 1, 0, 'C');
            $this->Cell($colW, 7, '-', 1, 0, 'C');
            $this->Cell($colW, 7, ' KV', 1, 0, 'L');
            $this->Cell($colW, 7, '', 1, 0, 'C');
            $this->Cell($colW, 7, '', 1, 1, 'C');
        } else {
            $rawVals = [
                $t['oil_v1'] ?? '',
                $t['oil_v2'] ?? '',
                $t['oil_v3'] ?? '',
                $t['oil_v4'] ?? '',
                $t['oil_v5'] ?? '',
            ];
            $numeric = [];
            foreach ($rawVals as $i => $raw) {
                $valStr = trim((string)$raw);
                $numVal = null;
                if ($valStr !== '') {
                    $normalized = str_replace(',', '.', $valStr);
                    if (is_numeric($normalized)) {
                        $numVal = (float)$normalized;
                        $numeric[] = $numVal;
                    }
                }
                $display = $numVal !== null
                    ? ($i === 0 ? rtrim(rtrim(number_format($numVal, 2, ',', '.'), '0'), ',') : number_format($numVal, 2, ',', '.'))
                    : $valStr;
                $this->SetXY($x + $i * $colW, $y);
                $this->Cell($colW, 7.5, $display, 1, 0, $i === 0 ? 'L' : 'C');
            }
            $y += 7.5;

            $avgText = count($numeric) > 0
                ? number_format(array_sum($numeric) / count($numeric), 2, ',', '.')
                : '-';

            $this->SetXY($x, $y);
            $this->Cell($colW, 7, 'V =', 1, 0, 'C');
            $this->Cell($colW, 7, $avgText, 1, 0, 'C');
            $this->Cell($colW, 7, ' KV', 1, 0, 'L');
            $this->Cell($colW, 7, '', 1, 0, 'C');
            $this->Cell($colW, 7, '', 1, 1, 'C');
        }
        $y += 7;

        // d=2 mm box under V3
        $this->SetFont(self::FONT, 'B', 8.5);
        $this->SetXY($x + $colW * 2, $y);
        $this->Cell($colW, 5.5, ' d=2 mm', 1, 1, 'L');
    }

    /**
     * Last page: Observations, materials, scope note, signature & stamp.
     */
    private function renderObservationsPage(array $transformers): void {
        $x = self::LEFT;
        $y = 44;
        $w = self::WIDTH;

        $this->SetFont(self::FONT, '', 10);
        $this->SetTextColor(...self::BLACK);
        $this->SetXY($x, $y);
        $this->Cell(50, 6, 'ΠΑΡΑΤΗΡΗΣΕΙΣ', 0, 1, 'L');
        // Double line matching Excel template
        $this->SetLineWidth(0.35);
        $this->Line($x, $y + 6.5, $x + 114, $y + 6.5);
        $this->Line($x, $y + 7.4, $x + 114, $y + 7.4);

        $y += 14;
        $this->SetFont(self::FONT, 'B', 9.5);
        $this->SetXY($x, $y);
        $this->MultiCell(
            114,
            5.2,
            "Η ΣΥΝΤΗΡΗΣΗ ΠΟΥ ΠΡΑΓΜΑΤΟΠΟΙΗΘΗΚΕ ΑΦΟΡΑ ΤΟ ΤΜΗΜΑ ΤΟΥ ΥΠΟΣΤΑΘΜΟΥ ΑΠΟ ΤΗΝ ΚΥΨΕΛΗ ΕΙΣΑΓΩΓΗΣ ΤΗΣ Μ.Τ. ΜΕΧΡΙ ΤΟΝ ΓΕΝΙΚΟ ΔΙΑΚΟΠΤΗ ΤΟΥ ΠΙΝΑΚΑ Χ.Τ.",
            0,
            'L'
        );
        $y = $this->GetY() + 8;

        $allMaterials = [];
        $allObservations = [];
        foreach ($transformers as $i => $t) {
            $n = $i + 1;
            if (!empty($t['materials'])) {
                foreach (explode("\n", trim((string)$t['materials'])) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $allMaterials[] = "Μ/Σ {$n}: {$line}";
                    }
                }
            }
            if (!empty($t['observations'])) {
                foreach (explode("\n", trim((string)$t['observations'])) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $allObservations[] = "Μ/Σ {$n}: {$line}";
                    }
                }
            }
        }

        if (empty($allMaterials) && empty($allObservations)) {
            $this->SetFont(self::FONT, 'B', 9.5);
            $this->SetTextColor(...self::RED);
            $this->SetXY($x, $y);
            $this->Cell(114, 6, 'Καμία παρατήρηση', 0, 1, 'L');
            $this->SetTextColor(...self::BLACK);
        } else {
            if (!empty($allMaterials)) {
                $this->SetFont(self::FONT, 'B', 9.5);
                $this->SetTextColor(...self::BLACK);
                $this->SetXY($x, $y);
                $this->Cell($w, 5.5, 'ΥΛΙΚΑ:', 0, 1, 'L');
                $y += 5.5;
                $this->SetFont(self::FONT, '', 9);
                foreach ($allMaterials as $line) {
                    $this->SetXY($x, $y);
                    $this->MultiCell($w, 5, $line, 0, 'L');
                    $y = $this->GetY() + 1;
                }
                $y += 4;
            }
            if (!empty($allObservations)) {
                $this->SetFont(self::FONT, 'B', 9.5);
                $this->SetTextColor(...self::BLACK);
                $this->SetXY($x, $y);
                $this->Cell($w, 5.5, 'ΠΑΡΑΤΗΡΗΣΕΙΣ:', 0, 1, 'L');
                $y += 5.5;
                $this->SetFont(self::FONT, '', 9);
                foreach ($allObservations as $line) {
                    $this->SetXY($x, $y);
                    $this->MultiCell($w, 5, $line, 0, 'L');
                    $y = $this->GetY() + 1;
                }
            }
        }

        // Signature + stamp block at lower right (exact match with Excel page 5)
        $sigY = max($y + 18, 178);
        if ($sigY > 222) {
            $sigY = 222;
        }
        $sigX = $x + 64;
        $sigW = 90;

        $this->SetTextColor(...self::BLACK);
        $this->SetFont(self::FONT, '', 10);
        $this->SetXY($sigX, $sigY);
        $this->Cell($sigW, 6, 'Με τιμή,', 0, 1, 'C');
        $this->SetXY($sigX, $sigY + 14);
        $this->Cell($sigW, 6, 'Κώστας Σφακιανάκης', 0, 1, 'C');

        $stampData = self::extractStampFromTemplate();
        if ($stampData !== null) {
            $this->Image('@' . $stampData, $sigX + 5, $sigY + 28, 78, 0, 'JPEG');
        }
    }

    private function grayBar(float $x, float $y, float $w, string $title): void {
        $this->SetFillColor(...self::GRAY);
        $this->SetFont(self::FONT, 'B', 8.5);
        $this->SetLineWidth(0.35);
        $this->SetXY($x, $y);
        $this->Cell($w, 6.5, ' ' . $title, 1, 1, 'L', true);
        $this->SetLineWidth(0.25);
    }

    /** @param array<int, array{0:string,1:string,2:string}> $items */
    private function tripleRow(float $x, float $y, float $totalW, array $items, string $valAlign): void {
        $this->SetFont(self::FONT, '', 8.5);
        $groupW = $totalW / 3;
        $lblW = $valAlign === 'R' ? 24 : 26;
        $unitW = 20;
        $valW = $groupW - $lblW - $unitW;

        foreach ($items as $i => [$lbl, $val, $unit]) {
            $gx = $x + $i * $groupW;
            $this->SetXY($gx, $y);
            $this->Cell($lblW, 7, $lbl . ' ', 1, 0, 'R');
            $this->Cell($valW, 7, ($valAlign === 'R' ? $val . ' ' : ' ' . $val), 1, 0, $valAlign);
            $this->Cell($unitW, 7, ' ' . $unit, 1, 0, 'L');
        }
    }

    /** Extract the company stamp/signature image directly from the Excel template. */
    private static function extractStampFromTemplate(): ?string {
        $tpl = __DIR__ . '/../templates/maintenance_template_1.xlsx';
        if (!is_file($tpl) || !class_exists('ZipArchive')) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($tpl) !== true) {
            return null;
        }
        $data = $zip->getFromName('xl/media/image1.jpeg');
        $zip->close();
        return ($data !== false && strlen($data) > 0) ? $data : null;
    }
}
