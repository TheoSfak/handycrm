<?php
/**
 * PDF of a power outage request (Αίτηση Διακοπής), A4, TCPDF.
 */
require_once __DIR__ . '/../helpers/greek_weekday.php';

class OutageRequestPdf {
    private const NAVY  = [15, 23, 42];
    private const AMBER = [245, 158, 11];
    private const BROWN = [180, 83, 9];
    private const FONT  = 'freesans'; // DejaVu draws a spike on top of Δ in browser PDF viewers
    private const LEFT  = 16;
    private const WIDTH = 178;

    /** @return string PDF binary */
    public static function render(array $r, ?string $stampPath = null): string {
        require_once __DIR__ . '/../vendor/autoload.php';

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetTitle('Αίτηση Διακοπής - ' . $r['business_name']);
        $pdf->SetMargins(self::LEFT, 16, self::LEFT);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->AddPage();

        self::letterhead($pdf);

        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetY(42);
        self::line($pdf, 'Ηράκλειο, ' . date('d/m/Y', strtotime($r['request_date'])), 9, '', 'R');

        $pdf->SetTextColor(...self::NAVY);
        self::line($pdf, 'Αίτηση Διακοπής', 22, 'B');
        $pdf->SetTextColor(...self::BROWN);
        self::line($pdf, 'Παροχή Μέσης Τάσης · Προς ΔΕΔΔΗΕ Ηρακλείου', 9.5, 'B');

        $pdf->SetTextColor(17, 24, 39);
        $pdf->Ln(5);
        self::line($pdf, 'Παρακαλούμε να προβείτε στη διακοπή της παροχής Μέσης Τάσης στον υποσταθμό με τα παρακάτω στοιχεία:', 11);
        $pdf->Ln(3);

        self::row($pdf, 'Επιχείρηση', $r['business_name']);
        self::row($pdf, 'Διεύθυνση', $r['business_address']);
        self::row($pdf, 'Αρ. Παροχής', $r['supply_number']);

        $pdf->Ln(7);
        $y = $pdf->GetY();
        self::dateBox($pdf, self::LEFT, $y, 'ΔΙΑΚΟΠΗ', $r['date_from'], $r['time_from']);
        self::dateBox($pdf, self::LEFT + 98, $y, 'ΕΠΑΝΑΦΟΡΑ', $r['date_to'], $r['time_to']);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetFont(self::FONT, '', 20);
        $pdf->SetXY(self::LEFT + 80, $y + 8);
        $pdf->Cell(18, 10, '→', 0, 0, 'C');
        $pdf->SetY($y + 31);

        if (trim((string)$r['comments']) !== '') {
            self::line($pdf, $r['comments'], 9.5, 'I');
        }
        $pdf->Ln(4);
        $reason = preg_replace('/^λόγω\s+/iu', '', trim($r['reason']));
        self::line($pdf, 'Αιτιολογία: λόγω ' . rtrim($reason, '.') . '.', 11);

        self::signature($pdf, $stampPath);

        return $pdf->Output('', 'S');
    }

    private static function letterhead(TCPDF $pdf): void {
        $pdf->Rect(0, 0, 210, 33, 'F', [], self::NAVY);
        $pdf->Rect(0, 33, 210, 1.8, 'F', [], self::AMBER);
        $pdf->SetTextColor(255, 255, 255);

        $pdf->SetFont(self::FONT, 'B', 11.5);
        $pdf->SetXY(self::LEFT, 11);
        $pdf->Cell(100, 6, 'ΚΩΣΤΑΣ Γ. ΣΦΑΚΙΑΝΑΚΗΣ & ΣΙΑ Ο.Ε.');
        $pdf->SetFont(self::FONT, '', 8.5);
        $pdf->SetXY(self::LEFT, 18);
        $pdf->Cell(100, 5, 'Ηλεκτρολογικές Εγκαταστάσεις');

        $pdf->SetFont(self::FONT, '', 8);
        $pdf->SetXY(110, 9);
        $pdf->MultiCell(84, 4.5, "ΑΦΜ 999082634 · ΔΟΥ Ηρακλείου\nΑ΄ Πάροδος Μ. Νικολαΐδη 3, Τ.Κ. 71305 Ηράκλειο\nΤηλ. 2811 217056 & 2811 113851", 0, 'R');
    }

    private static function line(TCPDF $pdf, string $text, float $size, string $style = '', string $align = 'L'): void {
        $pdf->SetFont(self::FONT, $style, $size);
        $pdf->SetX(self::LEFT);
        $pdf->MultiCell(self::WIDTH, 0, $text, 0, $align);
    }

    private static function row(TCPDF $pdf, string $label, string $value): void {
        $pdf->SetFont(self::FONT, '', 10.5);
        $h = max(10, $pdf->getStringHeight(self::WIDTH - 45, $value) + 4);
        $y = $pdf->GetY();
        $pdf->SetFillColor(241, 245, 249);
        $border = ['B' => ['width' => 0.2, 'color' => [203, 213, 225]]];
        $pdf->SetFont(self::FONT, 'B', 9.5);
        $pdf->MultiCell(45, $h, $label, $border, 'L', true, 0, self::LEFT, $y, true, 0, false, true, $h, 'M');
        $pdf->SetFont(self::FONT, '', 10.5);
        $pdf->MultiCell(self::WIDTH - 45, $h, $value, $border, 'L', false, 1, self::LEFT + 45, $y, true, 0, false, true, $h, 'M');
    }

    private static function dateBox(TCPDF $pdf, float $x, float $y, string $title, string $date, string $time): void {
        $ts = strtotime($date);
        $pdf->RoundedRect($x, $y, 80, 26, 2.5, '1111', 'D', ['width' => 0.6, 'color' => self::NAVY]);
        $pdf->SetTextColor(...self::BROWN);
        $pdf->SetFont(self::FONT, 'B', 8.5);
        $pdf->SetXY($x, $y + 3);
        $pdf->Cell(80, 5, $title, 0, 0, 'C');
        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetFont(self::FONT, 'B', 13);
        $pdf->SetXY($x, $y + 10);
        $pdf->Cell(80, 7, getGreekWeekday($ts) . ' ' . date('d/m/Y', $ts), 0, 0, 'C');
        $pdf->SetFont(self::FONT, '', 10.5);
        $pdf->SetXY($x, $y + 18);
        $pdf->Cell(80, 5, 'ώρα ' . substr($time, 0, 5), 0, 0, 'C');
    }

    private static function signature(TCPDF $pdf, ?string $stampPath): void {
        $pdf->Ln(14);
        if ($pdf->GetY() > 230) {
            $pdf->AddPage();
        }
        $y = $pdf->GetY();
        $pdf->SetFont(self::FONT, '', 11);
        $pdf->SetXY(118, $y);
        $pdf->Cell(76, 6, 'Με εκτίμηση,', 0, 0, 'C');
        if ($stampPath !== null && is_file($stampPath)) {
            $pdf->Image($stampPath, 121, $y + 8, 70);
        }
    }
}
