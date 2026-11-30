<?php
/**
 * Quote Export Controller
 * Handles Executive Corporate (Mockup 1) PDF export (Puppeteer / Print-to-PDF HTML / Mockup-1 TCPDF) and Email delivery.
 */

require_once __DIR__ . '/../models/Settings.php';

if (!class_exists('TCPDF')) {
    require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
}

if (!class_exists('QuoteOfferPDF')) {
    class QuoteOfferPDF extends TCPDF {
        public string $logoPath = '';
        public string $quoteNumber = '';
        public string $issueDate = '';
        public string $coverFooterLeft = '';
        public string $coverFooterRightTop = '';
        public string $coverFooterRightSub = '';
        public string $runningFooterText = '';

        public function Header() {
            if ($this->page > 1) {
                if ($this->logoPath !== '' && file_exists($this->logoPath)) {
                    $this->Image($this->logoPath, 16, 8, 46, 0, '', '', '', false, 300);
                }

                // Date pill on top right
                if ($this->issueDate !== '') {
                    $this->SetFillColor(248, 250, 252);
                    $this->SetDrawColor(203, 213, 225);
                    $this->SetLineWidth(0.25);
                    $this->RoundedRect(108, 9.5, 42, 6.5, 2.5, '1111', 'DF');
                    $this->SetXY(108, 10.3);
                    $this->SetFont('dejavusans', 'B', 7.5);
                    $this->SetTextColor(100, 116, 139);
                    $this->Cell(16, 5, 'ΗΜ/ΝΙΑ:', 0, 0, 'R');
                    $this->SetTextColor(15, 23, 42);
                    $this->Cell(25, 5, $this->issueDate, 0, 0, 'L');
                }

                // Quote number badge
                $this->SetFillColor(255, 247, 237);
                $this->SetDrawColor(254, 215, 170);
                $this->SetLineWidth(0.25);
                $this->RoundedRect(152, 9.5, 42, 6.5, 2.5, '1111', 'DF');
                $this->SetXY(152, 10.3);
                $this->SetFont('dejavusans', 'B', 7.5);
                $this->SetTextColor(234, 88, 12);
                $this->Cell(42, 5, 'ΠΡΟΣΦΟΡΑ #' . $this->quoteNumber, 0, 0, 'C');

                // Two-tone lime -> orange divider line
                $this->SetDrawColor(132, 204, 22);
                $this->SetLineWidth(0.65);
                $this->Line(16, 19, 105, 19);
                $this->SetDrawColor(234, 88, 12);
                $this->Line(105, 19, 194, 19);
            }
        }

        public function Footer() {
            if ($this->page === 1) {
                $this->SetDrawColor(226, 232, 240);
                $this->SetLineWidth(0.3);
                $this->Line(16, 274, 194, 274);

                $this->SetXY(16, 276);
                $this->SetFont('dejavusans', '', 7.5);
                $this->SetTextColor(100, 116, 139);
                $this->MultiCell(118, 4, $this->coverFooterLeft, 0, 'L', false, 0);

                $this->SetXY(136, 275.5);
                $this->SetFont('dejavusans', 'B', 7.5);
                $this->SetTextColor(10, 25, 47);
                $this->Cell(58, 4, $this->coverFooterRightTop, 0, 1, 'R');
                if ($this->coverFooterRightSub !== '') {
                    $this->SetX(136);
                    $this->SetFont('dejavusans', '', 7.2);
                    $this->SetTextColor(100, 116, 139);
                    $this->Cell(58, 4, $this->coverFooterRightSub, 0, 0, 'R');
                }
            } else {
                // Two-tone orange -> lime divider line
                $this->SetDrawColor(234, 88, 12);
                $this->SetLineWidth(0.5);
                $this->Line(16, 274, 105, 274);
                $this->SetDrawColor(132, 204, 22);
                $this->Line(105, 274, 194, 274);

                $this->SetXY(16, 276.5);
                $this->SetFont('dejavusans', '', 6.8);
                $this->SetTextColor(100, 116, 139);
                $this->MultiCell(128, 3.6, $this->runningFooterText, 0, 'L', false, 0);

                $this->SetXY(150, 276.5);
                $this->SetFont('dejavusans', 'B', 7.5);
                $this->SetTextColor(15, 23, 42);
                $this->Cell(44, 4, 'Σελίδα ' . $this->PageNo() . ' από ' . $this->getAliasNbPages(), 0, 0, 'R');
            }
        }
    }
}

class QuoteExportController extends BaseController {

    /**
     * Load all relevant company settings dynamically from the settings table.
     */
    private function getCompanySettings(): array {
        $keys = [
            'company_name'         => 'HandyCRM',
            'company_display_name' => '',
            'company_address'      => '',
            'company_phone'        => '',
            'company_email'        => '',
            'company_tax_id'       => '',
            'company_vat'          => '',
            'company_tax_office'   => '',
            'company_legal_rep'    => '',
            'company_website'      => '',
            'company_logo'         => '',
            'currency_symbol'      => '€',
        ];

        $settings = [];
        foreach ($keys as $key => $defaultVal) {
            try {
                if (class_exists('Settings')) {
                    $val = Settings::get($key, $defaultVal);
                    $settings[$key] = ($val !== null && $val !== '') ? (string)$val : $defaultVal;
                } else {
                    $settings[$key] = $this->getSetting($key, $defaultVal);
                }
            } catch (\Throwable $e) {
                $settings[$key] = $defaultVal;
            }
        }

        if ($settings['company_tax_id'] === '' && $settings['company_vat'] !== '') {
            $settings['company_tax_id'] = $settings['company_vat'];
        }

        return $settings;
    }

    /**
     * Fallback DB setting lookup.
     */
    private function getSetting($key, $default = '') {
        $database = new Database();
        $db = $database->connect();
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return ($result && $result['setting_value'] !== null && $result['setting_value'] !== '')
            ? $result['setting_value']
            : $default;
    }

    /**
     * Encode a local image file as a base64 data URI for reliable rendering.
     */
    private function getBase64Image(string $path): string {
        if ($path === '' || !file_exists($path)) {
            return '';
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png'   => 'image/png',
            'gif'   => 'image/gif',
            'svg'   => 'image/svg+xml',
            'webp'  => 'image/webp',
            default => 'image/jpeg',
        };
        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            return '';
        }
        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }

    /**
     * Resolve company logo path (Settings first, then template fallback) and return [path, base64].
     */
    private function resolveLogoAsset(array $co): array {
        $candidates = [];
        if (!empty($co['company_logo'])) {
            $candidates[] = __DIR__ . '/../' . ltrim($co['company_logo'], '/');
        }
        $candidates[] = __DIR__ . '/../uploads/template_images/image1.jpeg';
        $candidates[] = __DIR__ . '/../templates/docx_images/image1.jpeg';

        foreach ($candidates as $path) {
            if (file_exists($path) && is_file($path)) {
                return [$path, $this->getBase64Image($path)];
            }
        }
        return ['', ''];
    }

    /**
     * Resolve signature image path and return [path, base64].
     */
    private function resolveSignatureAsset(): array {
        $candidates = [
            __DIR__ . '/../uploads/template_images/image6.jpeg',
            __DIR__ . '/../templates/docx_images/image6.jpeg',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path) && is_file($path)) {
                return [$path, $this->getBase64Image($path)];
            }
        }
        return ['', ''];
    }

    /**
     * Generate PDF binary in-memory using Puppeteer (scripts/generate_pdf_puppeteer.js).
     */
    private function generateQuotePdfWithPuppeteer(string $html): ?string {
        $projectRoot = dirname(__DIR__);
        $scriptPath  = $projectRoot . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'generate_pdf_puppeteer.js';
        if (!file_exists($scriptPath) || !function_exists('proc_open')) {
            return null;
        }

        $nodeBin = 'node';
        $possiblePaths = [
            'C:\\Program Files\\nodejs\\node.exe',
            'C:\\Program Files (x86)\\nodejs\\node.exe',
            '/usr/bin/node',
            '/usr/local/bin/node',
        ];
        foreach ($possiblePaths as $cand) {
            if (file_exists($cand)) {
                $nodeBin = '"' . $cand . '"';
                break;
            }
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $cmd = $nodeBin . ' "' . $scriptPath . '"';
        $proc = @proc_open($cmd, $descriptors, $pipes, $projectRoot);
        if (!is_resource($proc)) {
            return null;
        }

        fwrite($pipes[0], $html);
        fclose($pipes[0]);

        $pdfBinary = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($proc);
        if ($exitCode === 0 && strlen($pdfBinary) > 1000 && substr($pdfBinary, 0, 4) === '%PDF') {
            return $pdfBinary;
        }

        if (!empty($stderr)) {
            error_log('QuoteExportController Puppeteer error: ' . $stderr);
        }
        return null;
    }

    /**
     * Format legal representative name nicely in Title Case.
     */
    private function formatLegalRepName(string $raw): string {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        $repWords = preg_split('/\s+/u', $raw);
        $repFormattedArr = [];
        foreach ($repWords as $w) {
            $repFormattedArr[] = mb_convert_case($w, MB_CASE_TITLE, 'UTF-8');
        }
        $formatted = implode(' ', $repFormattedArr);
        return str_replace(['Σφακιανακησ', 'Κωνσταντινοσ'], ['Σφακιανάκης', 'Κωνσταντίνος'], $formatted);
    }

    /**
     * Export Quote PDF / Print View (matches Maintenance Offers high-fidelity HTML Print-to-PDF when Puppeteer is unavailable).
     */
    public function generatePDF() {
        $id = (int)($_GET['id'] ?? 0);

        if (!$id) {
            $_SESSION['error'] = 'Μη έγκυρο αναγνωριστικό προσφοράς';
            $this->redirect('/quotes');
        }

        $quoteModel = new Quote();
        $quote = $quoteModel->getWithDetails($id);

        if (!$quote) {
            $_SESSION['error'] = 'Η προσφορά δεν βρέθηκε';
            $this->redirect('/quotes');
        }

        $co     = $this->getCompanySettings();
        $engine = $_GET['engine'] ?? '';
        $format = $_GET['format'] ?? '';

        if ($engine === 'tcpdf') {
            $this->generateQuotePDFFallback($quote, $co, 'I');
            exit;
        }

        if ($format === 'html') {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $this->buildQuoteHtml($quote, $co, true);
            exit;
        }

        $safeNumber = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($quote['quote_number'] ?? $id));
        $filename   = 'Προσφορα_' . $safeNumber . '_' . date('Y-m-d') . '.pdf';

        // Try in-memory Puppeteer PDF first
        $pdfHtml   = $this->buildQuoteHtml($quote, $co, false);
        $pdfBinary = $this->generateQuotePdfWithPuppeteer($pdfHtml);
        if ($pdfBinary !== null) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($pdfBinary));
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $pdfBinary;
            exit;
        }

        // On shared hosting without Chrome/Puppeteer, serve the exact Mockup 1 Print-to-PDF HTML document
        // (matching MaintenanceOfferController::exportPDF) so the user gets 100% Mockup 1 fidelity.
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, max-age=0, must-revalidate');
        echo $this->buildQuoteHtml($quote, $co, true);
        exit;
    }

    /**
     * Build Mockup 1 Executive Corporate HTML document (2+ A4 pages, matching Maintenance Offers).
     */
    public function buildQuoteHtml(array $quote, array $co, bool $includePrintToolbar = false): string {
        [, $logoBase64] = $this->resolveLogoAsset($co);
        [, $signBase64] = $this->resolveSignatureAsset();

        $currency = htmlspecialchars($co['currency_symbol'] ?: '€');

        $coLegalName   = trim($co['company_name'] ?? '');
        $coDisplayName = trim($co['company_display_name'] ?? '');
        if ($coLegalName === '') {
            $coLegalName = $coDisplayName !== '' ? $coDisplayName : 'HandyCRM';
        }
        $coBrandTitle  = $coDisplayName !== '' ? $coDisplayName : $coLegalName;

        $coAddr      = trim($co['company_address'] ?? '');
        $coPhone     = trim($co['company_phone'] ?? '');
        $coEmail     = trim($co['company_email'] ?? '');
        $coTax       = trim($co['company_tax_id'] ?? '');
        $coTaxOffice = trim($co['company_tax_office'] ?? '');
        $coWeb       = trim($co['company_website'] ?? '');
        $legalRepFormatted = $this->formatLegalRepName($co['company_legal_rep'] ?? '');

        $coverLeftExtra = [];
        if ($coAddr !== '') {
            $coverLeftExtra[] = htmlspecialchars($coAddr);
        }
        if ($coTax !== '') {
            $coverLeftExtra[] = 'ΑΦΜ: ' . htmlspecialchars($coTax) . ($coTaxOffice !== '' ? ' (ΔΟΥ ' . htmlspecialchars($coTaxOffice) . ')' : '');
        }
        $coverLeftHtml = '<strong>' . htmlspecialchars($coLegalName) . '</strong>';
        if (!empty($coverLeftExtra)) {
            $coverLeftHtml .= ' <span>| ' . implode(' | ', $coverLeftExtra) . '</span>';
        }

        $webHost = '';
        if ($coWeb !== '') {
            $parsedHost = parse_url($coWeb, PHP_URL_HOST);
            $webHost = $parsedHost ?: preg_replace('#^https?://#i', '', rtrim($coWeb, '/'));
        }
        $coverRightTopParts = [];
        if ($coPhone !== '') {
            $coverRightTopParts[] = '<span style="color:#65a30d;">Τηλ:</span> ' . htmlspecialchars($coPhone);
        }
        if ($webHost !== '') {
            $coverRightTopParts[] = htmlspecialchars($webHost);
        }

        $footerParts = [];
        if ($coAddr !== '') {
            $footerParts[] = htmlspecialchars($coAddr);
        }
        if ($coTax !== '') {
            $footerParts[] = 'ΑΦΜ: ' . htmlspecialchars($coTax) . ($coTaxOffice !== '' ? ' (ΔΟΥ ' . htmlspecialchars($coTaxOffice) . ')' : '');
        }
        if ($coPhone !== '') {
            $footerParts[] = 'Τηλ: ' . htmlspecialchars($coPhone);
        }
        if ($coEmail !== '') {
            $footerParts[] = htmlspecialchars($coEmail);
        }
        if ($webHost !== '') {
            $footerParts[] = htmlspecialchars($webHost);
        }
        $runningFooterHtml = '<strong>' . htmlspecialchars($coBrandTitle) . '</strong>';
        if (!empty($footerParts)) {
            $runningFooterHtml .= ' &bull; ' . implode(' &bull; ', $footerParts);
        }

        $quoteId    = (int)($quote['id'] ?? 0);
        $quoteNum   = htmlspecialchars((string)($quote['quote_number'] ?? ''));
        $issueDate  = !empty($quote['created_at']) ? date('d/m/Y', strtotime($quote['created_at'])) : date('d/m/Y');
        $validUntil = !empty($quote['valid_until']) ? date('d/m/Y', strtotime($quote['valid_until'])) : date('d/m/Y', strtotime('+30 days'));
        $statusLbl  = htmlspecialchars($this->getStatusLabel($quote['status'] ?? 'draft'));
        $quoteTitle = htmlspecialchars(trim((string)($quote['title'] ?? '')));
        $quoteDesc  = trim((string)($quote['description'] ?? ''));

        $customerName = trim(($quote['customer_first_name'] ?? '') . ' ' . ($quote['customer_last_name'] ?? ''));
        if (($quote['customer_type'] ?? '') === 'company' && !empty($quote['customer_company_name'])) {
            $customerName = trim($quote['customer_company_name']);
        }
        if ($customerName === '') {
            $customerName = 'Πελάτης';
        }

        $custAddressParts = array_filter([
            trim((string)($quote['customer_address'] ?? '')),
            trim((string)($quote['customer_city'] ?? '')),
            trim((string)($quote['customer_postal_code'] ?? '')),
        ]);
        $custAddress = implode(', ', $custAddressParts);
        $custPhone   = trim((string)($quote['customer_phone'] ?? ''));
        if ($custPhone === '' && !empty($quote['customer_mobile'])) {
            $custPhone = trim((string)$quote['customer_mobile']);
        }
        $custEmail = trim((string)($quote['customer_email'] ?? ''));
        $custVat   = trim((string)($quote['customer_vat'] ?? ''));

        $items    = $quote['items'] ?? [];
        $subtotal = (float)($quote['subtotal'] ?? 0);
        if ($subtotal <= 0 && !empty($items)) {
            foreach ($items as $it) {
                $subtotal += (float)$it['quantity'] * (float)$it['unit_price'];
            }
        }
        $discount  = (float)($quote['discount_amount'] ?? 0);
        $vatRate   = (float)($quote['vat_rate'] ?? 24);
        $vatAmount = (float)($quote['vat_amount'] ?? max(0, ($subtotal - $discount) * ($vatRate / 100)));
        $totalAmt  = (float)($quote['total_amount'] ?? max(0, ($subtotal - $discount) + $vatAmount));

        $paymentTerms = array_key_exists('payment_terms', $quote) && $quote['payment_terms'] !== null
            ? trim((string)$quote['payment_terms'])
            : Quote::DEFAULT_PAYMENT_TERMS;
        $termsText = array_key_exists('terms_conditions', $quote) && $quote['terms_conditions'] !== null
            ? trim((string)$quote['terms_conditions'])
            : Quote::DEFAULT_TERMS;
        $notesText = trim((string)($quote['notes'] ?? ''));

        $totalItems = count($items);
        $itemChunks = [];
        if ($totalItems === 0) {
            $itemChunks = [[]];
            $needsExtraSummaryPage = false;
        } elseif ($totalItems <= 10) {
            $itemChunks = [$items];
            $needsExtraSummaryPage = false;
        } else {
            $itemChunks = array_chunk($items, 14);
            $lastChunkCount = count($itemChunks[count($itemChunks) - 1]);
            $needsExtraSummaryPage = ($lastChunkCount > 8);
        }

        $totalPages = 1 + count($itemChunks) + ($needsExtraSummaryPage ? 1 : 0);

        $fmtMoney = static function (float $val) use ($currency): string {
            return number_format($val, 2, ',', '.') . ' ' . $currency;
        };
        $fmtQty = static function (float $val): string {
            return number_format($val, 2, ',', '.');
        };

        $renderRunningHeader = static function () use ($logoBase64, $coBrandTitle, $issueDate, $quoteNum): string {
            $logoHtml = $logoBase64 !== ''
                ? '<img src="' . $logoBase64 . '" class="header-logo" alt="Logo">'
                : '<strong style="font-size:15px;color:#0a192f;">' . htmlspecialchars($coBrandTitle) . '</strong>';
            return '<div class="header-bar">'
                . $logoHtml
                . '<div class="header-meta-group">'
                . '<div class="header-date-pill"><span style="color:#64748b;font-weight:700;">ΗΜ/ΝΙΑ:</span><span style="color:#0f172a;font-weight:800;">' . $issueDate . '</span></div>'
                . '<div class="header-badge">ΠΡΟΣΦΟΡΑ #' . $quoteNum . '</div>'
                . '</div></div>';
        };

        $renderRunningFooter = static function (int $pageNo, int $totalPages) use ($runningFooterHtml): string {
            return '<div class="footer-bar">'
                . '<div class="footer-co">' . $runningFooterHtml . '</div>'
                . '<div class="footer-page">Σελίδα ' . $pageNo . ' από ' . $totalPages . '</div>'
                . '</div>';
        };

        $renderSummaryAndSignatures = function () use (
            $totalAmt, $fmtMoney, $paymentTerms, $termsText, $notesText,
            $signBase64, $legalRepFormatted, $coBrandTitle
        ): string {
            $termsHtml = '';
            if ($paymentTerms !== '' || $termsText !== '' || $notesText !== '') {
                $termsHtml .= '<div class="terms-card"><div class="terms-card-title">Όροι, Τρόπος Πληρωμής &amp; Σημειώσεις</div>';
                if ($paymentTerms !== '') {
                    $termsHtml .= '<div class="terms-row"><strong>Τρόπος Πληρωμής:</strong> ' . htmlspecialchars($paymentTerms) . '</div>';
                }
                if ($termsText !== '') {
                    $termsHtml .= '<div class="terms-row"><strong>Όροι &amp; Προϋποθέσεις:</strong> ' . nl2br(htmlspecialchars($termsText)) . '</div>';
                }
                if ($notesText !== '') {
                    $termsHtml .= '<div class="terms-row terms-notes"><strong>Σημειώσεις:</strong> ' . nl2br(htmlspecialchars($notesText)) . '</div>';
                }
                $termsHtml .= '</div>';
            }

            $sigImgHtml = $signBase64 !== ''
                ? '<img src="' . $signBase64 . '" class="sig-img" alt="Υπογραφή">'
                : '<div style="height:44px;"></div>';

            $signerName = $legalRepFormatted !== '' ? htmlspecialchars($legalRepFormatted) : htmlspecialchars($coBrandTitle);
            $signerRole = (mb_stripos($signerName, 'Σφακιανάκης') !== false) ? 'Ηλεκτρολόγος Μηχανικός ΤΕ' : htmlspecialchars($coBrandTitle);

            return '<div class="grand-total-banner">'
                . '<div class="grand-total-label">ΤΕΛΙΚΟ ΣΥΝΟΛΟ ΜΕ Φ.Π.Α.:</div>'
                . '<div class="grand-total-val">' . $fmtMoney($totalAmt) . '</div>'
                . '</div>'
                . $termsHtml
                . '<div class="signatures-grid">'
                . '<div class="sig-col-left">'
                . '<div style="color:#64748b;font-size:11.5px;">Εκ μέρους της εταιρείας,</div>'
                . '<div style="color:#0f172a;font-size:14px;font-weight:800;">Με εκτίμηση,</div>'
                . $sigImgHtml
                . '<div style="color:#0f172a;font-size:13.5px;font-weight:800;">' . $signerName . '</div>'
                . ($signerRole !== $signerName ? '<div style="color:#64748b;font-size:11px;">' . $signerRole . '</div>' : '')
                . '</div>'
                . '<div class="acceptance-box">'
                . '<div><div class="acceptance-title">Αποδοχή Προσφοράς</div><div class="acceptance-sub">Υπογραφή &amp; Σφραγίδα Πελάτη</div></div>'
                . '<div class="acceptance-date">Ημερομηνία: _____ / _____ / 202___</div>'
                . '</div>'
                . '</div>';
        };

        $screenStyles = $includePrintToolbar ? '
  @media screen {
    body { background-color: #e2e8f0; padding: 72px 0 60px 0; }
    .page {
      margin: 0 auto 30px auto;
      box-shadow: 0 14px 40px rgba(10, 25, 47, 0.16), 0 2px 10px rgba(10, 25, 47, 0.08);
      border-radius: 4px;
    }
  }' : '';

        $tcpdfHref = (defined('BASE_URL') ? BASE_URL : '') . '/quotes/export-pdf?id=' . $quoteId . '&engine=tcpdf';

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="el">
<head>
<meta charset="UTF-8">
<title>Προσφορά #<?= $quoteNum ?> - <?= htmlspecialchars($customerName) ?></title>
<style>
  @page { size: A4 portrait; margin: 0; }
  @media print {
    @page { size: A4 portrait; margin: 0 !important; }
    html, body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; width: 210mm !important; }
    .no-print { display: none !important; }
    .page { margin: 0 !important; box-shadow: none !important; border-radius: 0 !important; page-break-after: always !important; break-after: page !important; }
    .page:last-child { page-break-after: avoid !important; break-after: avoid !important; }
  }
  <?= $screenStyles ?>
  * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
  body {
    margin: 0; padding: 0;
    font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
    color: #1e293b; background: #ffffff;
  }
  .page {
    width: 210mm; height: 296mm; max-height: 296mm;
    position: relative; background: #ffffff; overflow: hidden;
    padding: 12mm 16mm; display: flex; flex-direction: column; justify-content: space-between;
    page-break-after: always; break-after: page;
  }
  .page:last-child { page-break-after: avoid; break-after: avoid; }

  /* PAGE 1: COVER */
  .page-cover { padding: 0; display: block; }
  .cover-bg-svg { position: absolute; top: 0; left: 0; width: 210mm; height: 296mm; pointer-events: none; z-index: 1; }
  .cover-content {
    position: relative; z-index: 2; padding: 12mm 16mm; height: 100%;
    display: flex; flex-direction: column; justify-content: space-between;
  }
  .cover-top-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
  .cover-logo-img { height: 64px; max-width: 320px; object-fit: contain; object-position: left center; display: block; }
  .cover-logo-fallback { font-size: 26px; font-weight: 900; color: #0a192f; letter-spacing: -0.3px; }
  .cover-top-date-badge {
    background: #ffffff; border: 1px solid #fed7aa; border-left: 4px solid #ea580c;
    box-shadow: 0 4px 14px rgba(10, 25, 47, 0.08); border-radius: 8px;
    padding: 7px 14px; text-align: right; flex-shrink: 0;
  }
  .badge-lbl { font-size: 8.5px; font-weight: 800; color: #ea580c; letter-spacing: 1px; text-transform: uppercase; display: block; }
  .badge-val { font-size: 13px; font-weight: 900; color: #0a192f; display: block; margin-top: 2px; }
  .badge-sub { font-size: 10px; font-weight: 700; color: #65a30d; display: block; margin-top: 2px; }

  .cover-titles { margin-top: 16px; }
  .cover-tag { font-size: 12px; font-weight: 800; letter-spacing: 2.5px; color: #64748b; text-transform: uppercase; margin-bottom: 6px; }
  .cover-h1 { font-size: 27px; font-weight: 900; color: #0a192f; line-height: 1.15; margin: 0; letter-spacing: -0.3px; }
  .cover-h1 span { color: #ea580c; }

  .cover-meta-card {
    background: #f1f5f9; border-radius: 16px; border: 1px solid #e2e8f0;
    box-shadow: 0 6px 20px rgba(10, 25, 47, 0.05); padding: 16px 22px; margin-top: 14px;
  }
  .cover-client-title { font-size: 19px; font-weight: 900; color: #0a192f; margin-bottom: 9px; text-transform: uppercase; }
  .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 18px; font-size: 11.8px; color: #1e293b; }
  .lbl-lime { color: #65a30d; font-weight: 700; }
  .lbl-orange { color: #ea580c; font-weight: 700; }

  .callout-box {
    background: #f8fafc; border: 1px solid #e2e8f0; border-left: 5px solid #ea580c;
    border-radius: 12px; padding: 15px 20px; margin-top: 13px;
  }
  .callout-label { font-size: 10.5px; font-weight: 800; color: #ea580c; text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 4px; }
  .callout-title { font-size: 14.5px; font-weight: 800; color: #0f172a; line-height: 1.35; margin-bottom: 5px; }
  .callout-desc { font-size: 11.5px; color: #475569; line-height: 1.55; margin: 0; }

  .letter-box { font-size: 12px; color: #334155; line-height: 1.65; margin-top: 12px; text-align: justify; }
  .pillars-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-top: 14px; }
  .pillar-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; }
  .pillar-card.lime { border-top: 4px solid #65a30d; }
  .pillar-card.orange { border-top: 4px solid #ea580c; }
  .pillar-title { font-size: 12.8px; font-weight: 800; color: #0f172a; margin-bottom: 4px; }
  .pillar-desc { font-size: 10.8px; color: #64748b; line-height: 1.45; }

  .cover-footer-row {
    display: flex; justify-content: space-between; align-items: flex-end; gap: 12px;
    font-size: 10.2px; padding-top: 10px; border-top: 1px solid #e2e8f0; background: rgba(255,255,255,0.95);
  }
  .cover-footer-left { font-weight: 800; color: #0a192f; }
  .cover-footer-left span { font-weight: 600; color: #64748b; }
  .cover-footer-right { text-align: right; font-weight: 700; color: #0a192f; line-height: 1.35; white-space: nowrap; }
  .cover-footer-right-sub { font-size: 9.8px; font-weight: 600; color: #64748b; }

  /* RUNNING HEADER & FOOTER (PAGES 2+) */
  .header-bar { display: flex; justify-content: space-between; align-items: center; padding-bottom: 10px; position: relative; }
  .header-bar::after {
    content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 3px;
    background: linear-gradient(90deg, #84cc16 0%, #ea580c 100%); border-radius: 2px;
  }
  .header-logo { height: 36px; object-fit: contain; }
  .header-meta-group { display: flex; align-items: center; gap: 8px; }
  .header-date-pill {
    background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 20px; padding: 4px 12px;
    font-size: 10px; display: inline-flex; align-items: center; gap: 5px;
  }
  .header-badge {
    background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa;
    font-size: 10.5px; font-weight: 800; letter-spacing: 0.7px; padding: 4px 12px; border-radius: 20px;
  }

  .finance-header { text-align: center; margin: 10px 0 8px 0; }
  .pricing-table-card { border-radius: 12px; overflow: hidden; border: 1px solid #cbd5e1; box-shadow: 0 4px 15px rgba(15, 23, 42, 0.05); margin-bottom: 12px; }
  .pricing-table { width: 100%; border-collapse: collapse; font-size: 11.4px; }
  .pricing-table th { background: #0f172a; color: #ffffff; font-weight: 700; padding: 9.5px 11px; text-align: left; font-size: 10.5px; letter-spacing: 0.4px; }
  .pricing-table th.center, .pricing-table td.center { text-align: center; }
  .pricing-table th.right, .pricing-table td.right { text-align: right; }
  .pricing-table td { padding: 8.5px 11px; border-bottom: 1px solid #e2e8f0; color: #1e293b; vertical-align: top; }
  .pricing-table tbody tr:nth-child(even) { background: #f8fafc; }
  .pricing-table tr.summary-row td { background: #f1f5f9; font-weight: 700; color: #0f172a; }
  .pricing-table tr.vat-row td { background: #f8fafc; color: #64748b; font-weight: 600; }

  .grand-total-banner {
    background: linear-gradient(135deg, #ea580c 0%, #c2410c 100%); color: #ffffff;
    padding: 12px 18px; display: flex; justify-content: space-between; align-items: center;
    border-radius: 12px; margin-bottom: 12px; box-shadow: 0 6px 18px rgba(234, 88, 12, 0.24);
  }
  .grand-total-label { font-size: 13.5px; font-weight: 800; letter-spacing: 0.5px; text-transform: uppercase; }
  .grand-total-val { font-size: 21px; font-weight: 900; }

  .terms-card {
    background: #f8fafc; border: 1px solid #e2e8f0; border-left: 5px solid #65a30d;
    border-radius: 12px; padding: 13px 16px; margin-bottom: 14px; font-size: 11.2px; color: #334155; line-height: 1.55;
  }
  .terms-card-title { font-size: 11.5px; font-weight: 800; color: #65a30d; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px; }
  .terms-row { margin-bottom: 4px; }
  .terms-row:last-child { margin-bottom: 0; }
  .terms-notes { margin-top: 6px; padding-top: 6px; border-top: 1px dashed #cbd5e1; }

  .signatures-grid { display: grid; grid-template-columns: 1.1fr 1fr; gap: 22px; align-items: stretch; }
  .sig-col-left { display: flex; flex-direction: column; justify-content: flex-end; font-size: 12px; }
  .sig-img { height: 50px; object-fit: contain; object-position: left; margin: 5px 0; display: block; }
  .acceptance-box {
    border: 2px dashed #ea580c; border-radius: 12px; background: #fffcf7;
    padding: 14px 18px; text-align: center; display: flex; flex-direction: column; justify-content: space-between;
  }
  .acceptance-title { color: #ea580c; font-size: 12.5px; font-weight: 800; text-transform: uppercase; }
  .acceptance-sub { color: #64748b; font-size: 10.8px; margin: 4px 0 24px 0; }
  .acceptance-date { color: #94a3b8; font-size: 10.2px; border-top: 1px dashed #fed7aa; padding-top: 8px; }

  .footer-bar { position: relative; padding-top: 9px; display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: 9px; color: #64748b; }
  .footer-bar::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 2px;
    background: linear-gradient(90deg, #ea580c 0%, #84cc16 100%); border-radius: 2px;
  }
  .footer-co { line-height: 1.35; }
  .footer-page { font-weight: 700; color: #0f172a; font-size: 10px; white-space: nowrap; }
</style>
</head>
<body>
<?php if ($includePrintToolbar): ?>
<div class="no-print" style="position:fixed; top:12px; right:20px; z-index:99999; display:flex; align-items:center; gap:10px; font-family:'Segoe UI',sans-serif; background:rgba(15, 23, 42, 0.92); backdrop-filter:blur(8px); padding:8px 14px; border-radius:12px; box-shadow:0 8px 24px rgba(0,0,0,0.3); border:1px solid rgba(255,255,255,0.15);">
  <div style="background:#0f172a; color:#f8fafc; padding:8px 12px; border-radius:8px; font-size:12px; border:1px solid #334155;">
    💡 <strong>Tip εκτύπωσης:</strong> Επιλέξτε <em>Περιθώρια: Κανένα (None)</em>
  </div>
  <button onclick="window.print()" style="background:#ea580c; color:#ffffff; border:none; padding:10px 18px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer; box-shadow:0 6px 16px rgba(234,88,12,0.45); display:flex; align-items:center; gap:6px;">
    🖨️ Εκτύπωση / Αποθήκευση σε PDF
  </button>
  <a href="<?= htmlspecialchars($tcpdfHref) ?>" style="background:#1e293b; color:#e2e8f0; border:1px solid #475569; padding:10px 14px; border-radius:8px; font-size:12.5px; font-weight:600; text-decoration:none;">
    📄 Λήψη PDF
  </a>
  <button onclick="window.close()" style="background:#334155; color:#ffffff; border:none; padding:10px 14px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer;">
    ✕ Κλείσιμο
  </button>
</div>
<?php endif; ?>

  <!-- ==================== PAGE 1: COVER ==================== -->
  <div class="page page-cover">
    <svg class="cover-bg-svg" viewBox="0 0 210 297" fill="none">
      <defs>
        <linearGradient id="limeG1" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#84cc16"/><stop offset="100%" stop-color="#65a30d"/></linearGradient>
        <linearGradient id="orgG1" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#f97316"/><stop offset="100%" stop-color="#ea580c"/></linearGradient>
      </defs>
      <polygon points="120,0 210,0 210,120 178,82 142,35" fill="#f8fafc"/>
      <polygon points="135,0 210,0 210,100 182,68 152,26" fill="#f1f5f9"/>
      <polygon points="144,0 210,0 210,76 176,38 154,12" fill="#0a192f"/>
      <polygon points="152,0 162,0 176,14 168,20" fill="url(#limeG1)"/>
      <polygon points="166,0 173,0 182,9 177,13" fill="url(#orgG1)"/>
      <line x1="130" y1="0" x2="210" y2="80" stroke="#84cc16" stroke-width="0.45" opacity="0.85"/>
      <line x1="148" y1="0" x2="210" y2="62" stroke="#ea580c" stroke-width="0.35" opacity="0.75"/>
      <line x1="210" y1="16" x2="148" y2="78" stroke="#84cc16" stroke-width="0.45" opacity="0.85"/>
      <polygon points="0,205 0,268 32,240 28,215" fill="#0a192f"/>
      <polygon points="18,236 38,218 48,230 28,248" fill="url(#limeG1)"/>
      <polygon points="28,248 34,254 48,241 42,235" fill="url(#orgG1)"/>
      <polygon points="75,268 108,232 135,259 125,268" fill="#0a192f"/>
      <polygon points="101,232 113,220 144,251 132,263" fill="url(#limeG1)"/>
      <polygon points="113,220 120,213 149,242 142,249" fill="url(#orgG1)"/>
    </svg>

    <div class="cover-content">
      <div>
        <div class="cover-top-row">
          <div>
            <?php if ($logoBase64 !== ''): ?>
              <img src="<?= $logoBase64 ?>" class="cover-logo-img" alt="<?= htmlspecialchars($coBrandTitle) ?>">
            <?php else: ?>
              <div class="cover-logo-fallback"><?= htmlspecialchars($coBrandTitle) ?></div>
            <?php endif; ?>
          </div>
          <div class="cover-top-date-badge">
            <span class="badge-lbl">ΑΡ. ΠΡΟΣΦΟΡΑΣ</span>
            <span class="badge-val">#<?= $quoteNum ?></span>
            <span class="badge-sub">Ημ/νία: <?= $issueDate ?></span>
          </div>
        </div>

        <div class="cover-titles">
          <div class="cover-tag">ΟΙΚΟΝΟΜΙΚΗ &amp; ΤΕΧΝΙΚΗ ΠΡΟΣΦΟΡΑ</div>
          <h1 class="cover-h1">ΠΡΟΣΦΟΡΑ ΕΡΓΑΣΙΩΝ &amp;<br><span>ΗΛΕΚΤΡΟΛΟΓΙΚΟΥ ΕΞΟΠΛΙΣΜΟΥ</span></h1>
        </div>

        <div class="cover-meta-card">
          <div class="cover-client-title"><?= htmlspecialchars($customerName) ?></div>
          <div class="meta-grid">
            <?php if ($custAddress !== ''): ?>
              <div><span class="lbl-lime">Διεύθυνση:</span> <strong><?= htmlspecialchars($custAddress) ?></strong></div>
            <?php endif; ?>
            <?php if ($custVat !== ''): ?>
              <div><span class="lbl-orange">ΑΦΜ Πελάτη:</span> <strong><?= htmlspecialchars($custVat) ?></strong></div>
            <?php endif; ?>
            <?php if ($custPhone !== ''): ?>
              <div><span class="lbl-lime">Τηλέφωνο:</span> <strong><?= htmlspecialchars($custPhone) ?></strong></div>
            <?php endif; ?>
            <?php if ($custEmail !== ''): ?>
              <div><span class="lbl-orange">Email:</span> <strong><?= htmlspecialchars($custEmail) ?></strong></div>
            <?php endif; ?>
            <div><span class="lbl-lime">Ισχύει έως:</span> <strong><?= $validUntil ?></strong></div>
            <div><span class="lbl-orange">Κατάσταση:</span> <strong><?= $statusLbl ?></strong></div>
          </div>
        </div>

        <div class="callout-box">
          <div class="callout-label">ΑΝΤΙΚΕΙΜΕΝΟ ΠΡΟΣΦΟΡΑΣ</div>
          <div class="callout-title"><?= $quoteTitle ?></div>
          <?php if ($quoteDesc !== ''): ?>
            <p class="callout-desc"><?= nl2br(htmlspecialchars($quoteDesc)) ?></p>
          <?php endif; ?>
        </div>

        <div class="letter-box">
          <strong>Αξιότιμοι κύριοι,</strong><br>
          Σας ευχαριστούμε θερμά για το ενδιαφέρον σας και τη δυνατότητα να σας υποβάλουμε την παρούσα τεχνικοοικονομική προσφορά. Η ομάδα μας μελετά, σχεδιάζει και υλοποιεί κάθε έργο σύμφωνα με τις αυστηρότερες προδιαγραφές ασφαλείας, διασφαλίζοντας την απρόσκοπτη λειτουργία της εγκατάστασής σας. Αναλυτικά το οικονομικό σκέλος παρατίθεται στην επόμενη σελίδα.
        </div>

        <div class="pillars-grid">
          <div class="pillar-card lime">
            <div class="pillar-title">Πιστοποίηση ISO 9001</div>
            <div class="pillar-desc">Εφαρμογή πιστοποιημένων διαδικασιών ποιότητας σε κάθε στάδιο μελέτης και εκτέλεσης.</div>
          </div>
          <div class="pillar-card orange">
            <div class="pillar-title">Πιστοποιημένα Υλικά</div>
            <div class="pillar-desc">Εξοπλισμός κορυφαίων ευρωπαϊκών οίκων με πλήρη τεχνική τεκμηρίωση &amp; CE.</div>
          </div>
          <div class="pillar-card lime">
            <div class="pillar-title">Διακριβωμένος Έλεγχος</div>
            <div class="pillar-desc">Παράδοση με πλήρη τεχνικό έλεγχο και τήρηση προδιαγραφών ασφαλείας.</div>
          </div>
        </div>
      </div>

      <div class="cover-footer-row">
        <div class="cover-footer-left"><?= $coverLeftHtml ?></div>
        <div class="cover-footer-right">
          <?php if (!empty($coverRightTopParts)): ?>
            <div><?= implode(' | ', $coverRightTopParts) ?></div>
          <?php endif; ?>
          <?php if ($coEmail !== ''): ?>
            <div class="cover-footer-right-sub"><?= htmlspecialchars($coEmail) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <?php
  // ==================== PAGES 2+: ITEMS, SUMMARY & ACCEPTANCE ====================
  $rowCounter = 0;
  $chunkCount = count($itemChunks);
  foreach ($itemChunks as $chunkIdx => $chunkItems):
      $currentPageNo = 2 + $chunkIdx;
      $isLastItemChunk = ($chunkIdx === $chunkCount - 1);
      $renderTotalsInsideTable = $isLastItemChunk;
      $renderSummaryOnThisPage = $isLastItemChunk && !$needsExtraSummaryPage;
  ?>
  <div class="page">
    <?= $renderRunningHeader() ?>

    <div style="flex:1; display:flex; flex-direction:column; justify-content:space-between; padding:6px 0;">
      <div>
        <div class="finance-header">
          <h2 style="font-size:20px; font-weight:900; color:#0f172a; margin:0 0 3px 0;">
            <?= $chunkIdx === 0 ? 'ΑΝΑΛΥΤΙΚΗ ΟΙΚΟΝΟΜΙΚΗ ΠΡΟΣΦΟΡΑ' : 'ΑΝΑΛΥΤΙΚΗ ΟΙΚΟΝΟΜΙΚΗ ΠΡΟΣΦΟΡΑ (ΣΥΝΕΧΕΙΑ)' ?>
          </h2>
          <div style="font-size:13px; font-weight:800; color:#ea580c;"><?= htmlspecialchars($customerName) ?> &mdash; Ισχύει έως <?= $validUntil ?></div>
        </div>

        <div class="pricing-table-card">
          <table class="pricing-table">
            <thead>
              <tr>
                <th class="center" style="width:6%;">#</th>
                <th style="width:50%;">ΠΕΡΙΓΡΑΦΗ ΕΡΓΑΣΙΩΝ / ΥΛΙΚΩΝ</th>
                <th class="center" style="width:12%;">ΠΟΣΟΤΗΤΑ</th>
                <th class="right" style="width:16%;">ΤΙΜΗ ΜΟΝ.</th>
                <th class="right" style="width:16%;">ΣΥΝΟΛΟ</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($chunkItems)): ?>
                <tr>
                  <td colspan="5" class="center" style="color:#64748b;padding:18px;">Δεν έχουν καταχωρηθεί αναλυτικές γραμμές ειδών.</td>
                </tr>
              <?php else: ?>
                <?php foreach ($chunkItems as $item): ?>
                  <?php
                    $rowCounter++;
                    $qty = (float)($item['quantity'] ?? 1);
                    $unitPrice = (float)($item['unit_price'] ?? 0);
                    $lineTotal = isset($item['total_price']) && (float)$item['total_price'] > 0
                        ? (float)$item['total_price']
                        : ($qty * $unitPrice);
                  ?>
                  <tr>
                    <td class="center"><strong><?= $rowCounter ?></strong></td>
                    <td><?= nl2br(htmlspecialchars((string)($item['description'] ?? ''))) ?></td>
                    <td class="center"><?= $fmtQty($qty) ?></td>
                    <td class="right"><?= $fmtMoney($unitPrice) ?></td>
                    <td class="right"><strong><?= $fmtMoney($lineTotal) ?></strong></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>

              <?php if ($renderTotalsInsideTable): ?>
                <tr class="summary-row">
                  <td colspan="4" class="right">Υποσύνολο (Καθαρή Αξία χωρίς Φ.Π.Α.)</td>
                  <td class="right"><?= $fmtMoney($subtotal) ?></td>
                </tr>
                <?php if ($discount > 0): ?>
                  <tr class="vat-row">
                    <td colspan="4" class="right">Έκπτωση</td>
                    <td class="right">-<?= $fmtMoney($discount) ?></td>
                  </tr>
                <?php endif; ?>
                <tr class="vat-row">
                  <td colspan="4" class="right">Φ.Π.Α. (<?= number_format($vatRate, 0) ?>%)</td>
                  <td class="right"><?= $fmtMoney($vatAmount) ?></td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <?php if ($renderSummaryOnThisPage): ?>
        <div><?= $renderSummaryAndSignatures() ?></div>
      <?php endif; ?>
    </div>

    <?= $renderRunningFooter($currentPageNo, $totalPages) ?>
  </div>
  <?php endforeach; ?>

  <?php if ($needsExtraSummaryPage): ?>
  <div class="page">
    <?= $renderRunningHeader() ?>
    <div style="flex:1; display:flex; flex-direction:column; justify-content:space-between; padding:12px 0;">
      <div class="finance-header">
        <h2 style="font-size:20px; font-weight:900; color:#0f172a; margin:0 0 3px 0;">ΣΥΝΟΨΗ, ΟΡΟΙ &amp; ΑΠΟΔΟΧΗ ΠΡΟΣΦΟΡΑΣ</h2>
        <div style="font-size:13px; font-weight:800; color:#ea580c;"><?= htmlspecialchars($customerName) ?> &mdash; #<?= $quoteNum ?></div>
      </div>
      <div><?= $renderSummaryAndSignatures() ?></div>
    </div>
    <?= $renderRunningFooter($totalPages, $totalPages) ?>
  </div>
  <?php endif; ?>
</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Full Mockup-1 Executive Corporate TCPDF generator (used for email attachments & direct PDF fallback on shared hosts).
     */
    private function generateQuotePDFFallback(array $quote, array $co, $outputMode = 'I', $outputFile = '') {
        $coLegalName   = trim($co['company_name'] ?? '');
        $coDisplayName = trim($co['company_display_name'] ?? '');
        if ($coLegalName === '') {
            $coLegalName = $coDisplayName !== '' ? $coDisplayName : 'HandyCRM';
        }
        $coBrandTitle  = $coDisplayName !== '' ? $coDisplayName : $coLegalName;
        $coAddr        = trim($co['company_address'] ?? '');
        $coPhone       = trim($co['company_phone'] ?? '');
        $coEmail       = trim($co['company_email'] ?? '');
        $coTax         = trim($co['company_tax_id'] ?? '');
        $coTaxOffice   = trim($co['company_tax_office'] ?? '');
        $coWeb         = trim($co['company_website'] ?? '');
        $currency      = $co['currency_symbol'] ?: '€';
        $legalRep      = $this->formatLegalRepName($co['company_legal_rep'] ?? '');

        $quoteNum   = (string)($quote['quote_number'] ?? '');
        $issueDate  = !empty($quote['created_at']) ? date('d/m/Y', strtotime($quote['created_at'])) : date('d/m/Y');
        $validUntil = !empty($quote['valid_until']) ? date('d/m/Y', strtotime($quote['valid_until'])) : date('d/m/Y', strtotime('+30 days'));
        $statusLbl  = $this->getStatusLabel($quote['status'] ?? 'draft');

        $webHost = '';
        if ($coWeb !== '') {
            $parsedHost = parse_url($coWeb, PHP_URL_HOST);
            $webHost = $parsedHost ?: preg_replace('#^https?://#i', '', rtrim($coWeb, '/'));
        }

        $coverLeftParts = [$coLegalName];
        if ($coAddr !== '') $coverLeftParts[] = $coAddr;
        if ($coTax !== '')  $coverLeftParts[] = 'ΑΦΜ: ' . $coTax . ($coTaxOffice !== '' ? ' (ΔΟΥ ' . $coTaxOffice . ')' : '');
        $coverRightParts = [];
        if ($coPhone !== '') $coverRightParts[] = 'Τηλ: ' . $coPhone;
        if ($webHost !== '') $coverRightParts[] = $webHost;

        $runFooterParts = [$coBrandTitle];
        if ($coAddr !== '')  $runFooterParts[] = $coAddr;
        if ($coTax !== '')   $runFooterParts[] = 'ΑΦΜ: ' . $coTax;
        if ($coPhone !== '') $runFooterParts[] = 'Τηλ: ' . $coPhone;
        if ($coEmail !== '') $runFooterParts[] = $coEmail;
        if ($webHost !== '') $runFooterParts[] = $webHost;

        [$logoPath] = $this->resolveLogoAsset($co);
        [$signPath] = $this->resolveSignatureAsset();

        $pdf = new QuoteOfferPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->logoPath            = $logoPath;
        $pdf->quoteNumber         = $quoteNum;
        $pdf->issueDate           = $issueDate;
        $pdf->coverFooterLeft     = implode(' | ', $coverLeftParts);
        $pdf->coverFooterRightTop = implode(' | ', $coverRightParts);
        $pdf->coverFooterRightSub = $coEmail;
        $pdf->runningFooterText   = implode(' • ', $runFooterParts);

        $pdf->SetCreator('HandyCRM');
        $pdf->SetAuthor($coLegalName);
        $pdf->SetTitle('Προσφορά #' . $quoteNum);
        $pdf->SetSubject('Οικονομική Προσφορά');
        $pdf->SetMargins(16, 24, 16);
        $pdf->SetHeaderMargin(8);
        $pdf->SetFooterMargin(22);
        $pdf->SetAutoPageBreak(false);

        // ==================== PAGE 1: MOCKUP 1 COVER ====================
        $pdf->AddPage();

        // Top-right geometric artwork (matching Mockup 1 SVG)
        $pdf->Polygon([120, 0, 210, 0, 210, 120, 178, 82, 142, 35], 'F', [], [248, 250, 252]);
        $pdf->Polygon([135, 0, 210, 0, 210, 100, 182, 68, 152, 26], 'F', [], [241, 245, 249]);
        $pdf->Polygon([144, 0, 210, 0, 210, 76, 176, 38, 154, 12], 'F', [], [10, 25, 47]);
        $pdf->Polygon([152, 0, 162, 0, 176, 14, 168, 20], 'F', [], [132, 204, 22]);
        $pdf->Polygon([166, 0, 173, 0, 182, 9, 177, 13], 'F', [], [234, 88, 12]);
        $pdf->SetDrawColor(132, 204, 22);
        $pdf->SetLineWidth(0.35);
        $pdf->Line(130, 0, 210, 80);
        $pdf->Line(210, 16, 148, 78);
        $pdf->SetDrawColor(234, 88, 12);
        $pdf->SetLineWidth(0.28);
        $pdf->Line(148, 0, 210, 62);

        // Lower-left & bottom geometric artwork (strictly below pillars & above footer)
        $pdf->Polygon([0, 205, 0, 268, 32, 240, 28, 215], 'F', [], [10, 25, 47]);
        $pdf->Polygon([18, 236, 38, 218, 48, 230, 28, 248], 'F', [], [132, 204, 22]);
        $pdf->Polygon([28, 248, 34, 254, 48, 241, 42, 235], 'F', [], [234, 88, 12]);
        $pdf->Polygon([75, 268, 108, 232, 135, 259, 125, 268], 'F', [], [10, 25, 47]);
        $pdf->Polygon([101, 232, 113, 220, 144, 251, 132, 263], 'F', [], [132, 204, 22]);
        $pdf->Polygon([113, 220, 120, 213, 149, 242, 142, 249], 'F', [], [234, 88, 12]);

        // Logo top-left
        if ($logoPath !== '' && file_exists($logoPath)) {
            $pdf->Image($logoPath, 16, 11, 66, 0, '', '', '', false, 300);
        } else {
            $pdf->SetXY(16, 14);
            $pdf->SetFont('dejavusans', 'B', 18);
            $pdf->SetTextColor(10, 25, 47);
            $pdf->Cell(90, 10, $coBrandTitle, 0, 0, 'L');
        }

        // Floating Quote Badge top-right
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(254, 215, 170);
        $pdf->SetLineWidth(0.35);
        $pdf->RoundedRect(148, 12, 46, 17.5, 2.5, '1111', 'DF');
        $pdf->SetFillColor(234, 88, 12);
        $pdf->Rect(148, 12, 1.8, 17.5, 'F');
        $pdf->SetXY(151, 13.5);
        $pdf->SetFont('dejavusans', 'B', 6.8);
        $pdf->SetTextColor(234, 88, 12);
        $pdf->Cell(41, 3.8, 'ΑΡ. ΠΡΟΣΦΟΡΑΣ', 0, 1, 'R');
        $pdf->SetX(151);
        $pdf->SetFont('dejavusans', 'B', 10.5);
        $pdf->SetTextColor(10, 25, 47);
        $pdf->Cell(41, 5, '#' . $quoteNum, 0, 1, 'R');
        $pdf->SetX(151);
        $pdf->SetFont('dejavusans', 'B', 7.5);
        $pdf->SetTextColor(101, 163, 13);
        $pdf->Cell(41, 4, 'Ημ/νία: ' . $issueDate, 0, 1, 'R');

        // Cover Titles
        $pdf->SetXY(16, 38);
        $pdf->SetFont('dejavusans', 'B', 8.5);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(178, 5, 'ΟΙΚΟΝΟΜΙΚΗ & ΤΕΧΝΙΚΗ ΠΡΟΣΦΟΡΑ', 0, 1, 'L');
        $pdf->SetX(16);
        $pdf->SetFont('dejavusans', 'B', 19);
        $pdf->SetTextColor(10, 25, 47);
        $pdf->Cell(178, 8.5, 'ΠΡΟΣΦΟΡΑ ΕΡΓΑΣΙΩΝ &', 0, 1, 'L');
        $pdf->SetX(16);
        $pdf->SetTextColor(234, 88, 12);
        $pdf->Cell(178, 8.5, 'ΗΛΕΚΤΡΟΛΟΓΙΚΟΥ ΕΞΟΠΛΙΣΜΟΥ', 0, 1, 'L');

        // Customer Metadata Card
        $customerName = trim(($quote['customer_first_name'] ?? '') . ' ' . ($quote['customer_last_name'] ?? ''));
        if (($quote['customer_type'] ?? '') === 'company' && !empty($quote['customer_company_name'])) {
            $customerName = trim($quote['customer_company_name']);
        }
        if ($customerName === '') $customerName = 'Πελάτης';

        $custAddress = implode(', ', array_filter([
            trim((string)($quote['customer_address'] ?? '')),
            trim((string)($quote['customer_city'] ?? '')),
            trim((string)($quote['customer_postal_code'] ?? '')),
        ]));
        $custPhone = trim((string)($quote['customer_phone'] ?? ''));
        if ($custPhone === '' && !empty($quote['customer_mobile'])) $custPhone = trim((string)$quote['customer_mobile']);
        $custEmail = trim((string)($quote['customer_email'] ?? ''));
        $custVat   = trim((string)($quote['customer_vat'] ?? ''));

        $pdf->SetFillColor(241, 245, 249);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->SetLineWidth(0.3);
        $pdf->RoundedRect(16, 65, 178, 36, 4, '1111', 'DF');

        $metaHtml = '<div style="font-family:dejavusans;">'
            . '<div style="font-size:13.5pt; font-weight:bold; color:#0a192f; margin-bottom:5px;">' . htmlspecialchars(mb_strtoupper($customerName, 'UTF-8')) . '</div>'
            . '<table width="100%" cellpadding="2" cellspacing="0" style="font-size:8.5pt; color:#1e293b;">'
            . '<tr>'
            . '<td width="52%">' . ($custAddress !== '' ? '<b style="color:#65a30d;">Διεύθυνση:</b> <b>' . htmlspecialchars($custAddress) . '</b>' : '') . '</td>'
            . '<td width="48%">' . ($custVat !== '' ? '<b style="color:#ea580c;">ΑΦΜ Πελάτη:</b> <b>' . htmlspecialchars($custVat) . '</b>' : '') . '</td>'
            . '</tr>'
            . '<tr>'
            . '<td>' . ($custPhone !== '' ? '<b style="color:#65a30d;">Τηλέφωνο:</b> <b>' . htmlspecialchars($custPhone) . '</b>' : '') . '</td>'
            . '<td>' . ($custEmail !== '' ? '<b style="color:#ea580c;">Email:</b> <b>' . htmlspecialchars($custEmail) . '</b>' : '') . '</td>'
            . '</tr>'
            . '<tr>'
            . '<td><b style="color:#65a30d;">Ισχύει έως:</b> <b>' . $validUntil . '</b></td>'
            . '<td><b style="color:#ea580c;">Κατάσταση:</b> <b>' . htmlspecialchars($statusLbl) . '</b></td>'
            . '</tr>'
            . '</table></div>';
        $pdf->writeHTMLCell(168, 0, 21, 69, $metaHtml, 0, 1, false, true, 'L');

        // Scope Callout Box (dynamic height via HTML table so text never overflows)
        $scopeY = 106;
        $quoteTitle = trim((string)($quote['title'] ?? ''));
        $quoteDesc  = trim((string)($quote['description'] ?? ''));
        $scopeHtml = '<table width="100%" cellpadding="8" cellspacing="0" style="font-family:dejavusans; background-color:#f8fafc; border-left:4px solid #ea580c; border-top:1px solid #e2e8f0; border-right:1px solid #e2e8f0; border-bottom:1px solid #e2e8f0;">'
            . '<tr><td>'
            . '<div style="font-size:7.5pt; font-weight:bold; color:#ea580c; letter-spacing:0.6px;">ΑΝΤΙΚΕΙΜΕΝΟ ΠΡΟΣΦΟΡΑΣ</div>'
            . '<div style="font-size:10.5pt; font-weight:bold; color:#0f172a; margin-top:2px;">' . htmlspecialchars($quoteTitle) . '</div>'
            . ($quoteDesc !== '' ? '<div style="font-size:8pt; color:#475569; line-height:1.4; margin-top:3px;">' . nl2br(htmlspecialchars($quoteDesc)) . '</div>' : '')
            . '</td></tr></table>';
        $pdf->writeHTMLCell(178, 0, 16, $scopeY, $scopeHtml, 0, 1, false, true, 'L');

        // Intro letter (positioned dynamically below scope box)
        $letterY = $pdf->GetY() + 5;
        $letterHtml = '<div style="font-family:dejavusans; font-size:8.5pt; color:#334155; line-height:1.5;">'
            . '<b style="color:#0f172a;">Αξιότιμοι κύριοι,</b><br/>'
            . 'Σας ευχαριστούμε θερμά για το ενδιαφέρον σας και τη δυνατότητα να σας υποβάλουμε την παρούσα τεχνικοοικονομική προσφορά. '
            . 'Η ομάδα μας μελετά, σχεδιάζει και υλοποιεί κάθε έργο σύμφωνα με τις αυστηρότερες προδιαγραφές ασφαλείας, '
            . 'διασφαλίζοντας την απρόσκοπτη λειτουργία της εγκατάστασής σας. Αναλυτικά το οικονομικό σκέλος παρατίθεται στην επόμενη σελίδα.'
            . '</div>';
        $pdf->writeHTMLCell(178, 0, 16, $letterY, $letterHtml, 0, 1, false, true, 'L');

        // 3 Pillars (no warranty mention)
        $pillarY = max(171, $pdf->GetY() + 5);
        if ($pillarY > 175) {
            $pillarY = 175;
        }
        $pillars = [
            ['title' => 'Πιστοποίηση ISO 9001', 'desc' => 'Εφαρμογή πιστοποιημένων διαδικασιών ποιότητας σε κάθε στάδιο μελέτης και εκτέλεσης.', 'color' => [101, 163, 13]],
            ['title' => 'Πιστοποιημένα Υλικά', 'desc' => 'Εξοπλισμός κορυφαίων ευρωπαϊκών οίκων με πλήρη τεχνική τεκμηρίωση & CE.', 'color' => [234, 88, 12]],
            ['title' => 'Διακριβωμένος Έλεγχος', 'desc' => 'Παράδοση με πλήρη τεχνικό έλεγχο και τήρηση προδιαγραφών ασφαλείας.', 'color' => [101, 163, 13]],
        ];
        foreach ($pillars as $idx => $pil) {
            $px = 16 + ($idx * 61);
            $pdf->SetFillColor(248, 250, 252);
            $pdf->SetDrawColor(226, 232, 240);
            $pdf->RoundedRect($px, $pillarY, 56, 28, 3, '1111', 'DF');
            $pdf->SetFillColor($pil['color'][0], $pil['color'][1], $pil['color'][2]);
            $pdf->Rect($px, $pillarY, 56, 1.4, 'F');
            $pHtml = '<div style="font-family:dejavusans;">'
                . '<div style="font-size:9pt; font-weight:bold; color:#0f172a; margin-bottom:3px;">' . $pil['title'] . '</div>'
                . '<div style="font-size:7.6pt; color:#64748b; line-height:1.4;">' . $pil['desc'] . '</div>'
                . '</div>';
            $pdf->writeHTMLCell(50, 0, $px + 3, $pillarY + 3.5, $pHtml, 0, 1, false, true, 'L');
        }

        // ==================== PAGE 2+: ITEMS, SUMMARY & SIGNATURES ====================
        $pdf->AddPage();
        $pdf->SetAutoPageBreak(true, 26);

        $p2Header = '<div style="font-family:dejavusans; text-align:center;">'
            . '<div style="font-size:14pt; font-weight:bold; color:#0f172a;">ΑΝΑΛΥΤΙΚΗ ΟΙΚΟΝΟΜΙΚΗ ΠΡΟΣΦΟΡΑ</div>'
            . '<div style="font-size:9.5pt; font-weight:bold; color:#ea580c; margin-top:2px;">' . htmlspecialchars($customerName) . ' &mdash; Ισχύει έως ' . $validUntil . '</div>'
            . '</div>';
        $pdf->writeHTMLCell(178, 0, 16, 23, $p2Header, 0, 1, false, true, 'C');
        $pdf->Ln(3);

        $items    = $quote['items'] ?? [];
        $subtotal = (float)($quote['subtotal'] ?? 0);
        if ($subtotal <= 0 && !empty($items)) {
            foreach ($items as $it) {
                $subtotal += (float)$it['quantity'] * (float)$it['unit_price'];
            }
        }
        $discount = (float)($quote['discount_amount'] ?? 0);
        $vatRate  = (float)($quote['vat_rate'] ?? 24);
        $vatAmt   = (float)($quote['vat_amount'] ?? max(0, ($subtotal - $discount) * ($vatRate / 100)));
        $totalAmt = (float)($quote['total_amount'] ?? max(0, ($subtotal - $discount) + $vatAmt));

        $tblHtml = '<table border="1" cellpadding="4.5" cellspacing="0" style="font-family:dejavusans; border-collapse:collapse; font-size:8pt; border:1px solid #cbd5e1;">'
            . '<thead><tr style="background-color:#0f172a; color:#ffffff; font-weight:bold;">'
            . '<th width="10mm" align="center">#</th>'
            . '<th width="92mm" align="left">ΠΕΡΙΓΡΑΦΗ ΕΡΓΑΣΙΩΝ / ΥΛΙΚΩΝ</th>'
            . '<th width="20mm" align="center">ΠΟΣΟΤ.</th>'
            . '<th width="28mm" align="right">ΤΙΜΗ ΜΟΝ.</th>'
            . '<th width="28mm" align="right">ΣΥΝΟΛΟ</th>'
            . '</tr></thead><tbody>';

        if (empty($items)) {
            $tblHtml .= '<tr><td width="178mm" colspan="5" align="center" style="color:#64748b;">Δεν έχουν καταχωρηθεί αναλυτικές γραμμές ειδών.</td></tr>';
        } else {
            foreach ($items as $idx => $item) {
                $qty = (float)($item['quantity'] ?? 1);
                $uPrice = (float)($item['unit_price'] ?? 0);
                $lTotal = isset($item['total_price']) && (float)$item['total_price'] > 0 ? (float)$item['total_price'] : ($qty * $uPrice);
                $rowBg = ($idx % 2 === 1) ? 'background-color:#f8fafc;' : 'background-color:#ffffff;';
                $tblHtml .= '<tr style="' . $rowBg . '">'
                    . '<td width="10mm" align="center"><b>' . ($idx + 1) . '</b></td>'
                    . '<td width="92mm">' . nl2br(htmlspecialchars((string)($item['description'] ?? ''))) . '</td>'
                    . '<td width="20mm" align="center">' . number_format($qty, 2, ',', '.') . '</td>'
                    . '<td width="28mm" align="right">' . number_format($uPrice, 2, ',', '.') . ' ' . $currency . '</td>'
                    . '<td width="28mm" align="right"><b>' . number_format($lTotal, 2, ',', '.') . ' ' . $currency . '</b></td>'
                    . '</tr>';
            }
        }

        $tblHtml .= '<tr style="background-color:#f1f5f9; font-weight:bold;">'
            . '<td width="150mm" colspan="4" align="right" style="color:#0f172a;">Υποσύνολο (Καθαρή Αξία χωρίς Φ.Π.Α.)</td>'
            . '<td width="28mm" align="right" style="color:#0f172a;">' . number_format($subtotal, 2, ',', '.') . ' ' . $currency . '</td>'
            . '</tr>';
        if ($discount > 0) {
            $tblHtml .= '<tr style="background-color:#f8fafc;">'
                . '<td width="150mm" colspan="4" align="right" style="color:#64748b;">Έκπτωση</td>'
                . '<td width="28mm" align="right" style="color:#64748b;">-' . number_format($discount, 2, ',', '.') . ' ' . $currency . '</td>'
                . '</tr>';
        }
        $tblHtml .= '<tr style="background-color:#f8fafc;">'
            . '<td width="150mm" colspan="4" align="right" style="color:#64748b;">Φ.Π.Α. (' . number_format($vatRate, 0) . '%)</td>'
            . '<td width="28mm" align="right" style="color:#64748b;">' . number_format($vatAmt, 2, ',', '.') . ' ' . $currency . '</td>'
            . '</tr>'
            . '</tbody></table>';

        $pdf->writeHTMLCell(178, 0, 16, $pdf->GetY(), $tblHtml, 0, 1, false, true, '');

        // Ensure remaining bottom block (Total banner + Terms + Signatures) fits cleanly on page
        $neededHeight = 90;
        if ($pdf->GetY() + $neededHeight > 268) {
            $pdf->AddPage();
            $pdf->SetY(26);
        } else {
            $pdf->Ln(4);
        }

        $pdf->SetAutoPageBreak(false);

        // Grand Total Orange Banner
        $bannerY = $pdf->GetY();
        $pdf->SetFillColor(234, 88, 12);
        $pdf->SetDrawColor(194, 65, 12);
        $pdf->RoundedRect(16, $bannerY, 178, 13, 3, '1111', 'DF');
        $pdf->SetXY(21, $bannerY + 2.8);
        $pdf->SetFont('dejavusans', 'B', 10.5);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(105, 7, 'ΤΕΛΙΚΟ ΣΥΝΟΛΟ ΜΕ Φ.Π.Α.:', 0, 0, 'L');
        $pdf->SetFont('dejavusans', 'B', 15);
        $pdf->Cell(63, 7, number_format($totalAmt, 2, ',', '.') . ' ' . $currency, 0, 1, 'R');
        $pdf->SetY($bannerY + 17);

        // Terms, Payment Terms & Notes Card (no warranty)
        $paymentTerms = array_key_exists('payment_terms', $quote) && $quote['payment_terms'] !== null
            ? trim((string)$quote['payment_terms'])
            : Quote::DEFAULT_PAYMENT_TERMS;
        $termsText = array_key_exists('terms_conditions', $quote) && $quote['terms_conditions'] !== null
            ? trim((string)$quote['terms_conditions'])
            : Quote::DEFAULT_TERMS;
        $notesText = trim((string)($quote['notes'] ?? ''));

        if ($paymentTerms !== '' || $termsText !== '' || $notesText !== '') {
            $termsRows = '';
            if ($paymentTerms !== '') $termsRows .= '<b>Τρόπος Πληρωμής:</b> ' . htmlspecialchars($paymentTerms) . '<br/>';
            if ($termsText !== '')    $termsRows .= '<b>Όροι &amp; Προϋποθέσεις:</b> ' . nl2br(htmlspecialchars($termsText)) . '<br/>';
            if ($notesText !== '')    $termsRows .= '<br/><b>Σημειώσεις:</b> ' . nl2br(htmlspecialchars($notesText));

            $termsHtml = '<table width="100%" cellpadding="7" cellspacing="0" style="font-family:dejavusans; background-color:#f8fafc; border-left:4px solid #65a30d; border-top:1px solid #e2e8f0; border-right:1px solid #e2e8f0; border-bottom:1px solid #e2e8f0;">'
                . '<tr><td style="font-size:8.2pt; line-height:1.5; color:#334155;">'
                . '<span style="font-size:8.5pt; font-weight:bold; color:#65a30d;">ΟΡΟΙ, ΤΡΟΠΟΣ ΠΛΗΡΩΜΗΣ &amp; ΣΗΜΕΙΩΣΕΙΣ</span><br/>'
                . $termsRows
                . '</td></tr></table>';
            $pdf->writeHTMLCell(178, 0, 16, $pdf->GetY(), $termsHtml, 0, 1, false, true, '');
            $pdf->Ln(6);
        }

        // Signatures block
        $signY = max($pdf->GetY(), 218);
        if ($signY > 228) {
            $pdf->AddPage();
            $signY = 30;
        }
        $signerName = $legalRep !== '' ? $legalRep : $coBrandTitle;
        $signerRole = (mb_stripos($signerName, 'Σφακιανάκης') !== false) ? 'Ηλεκτρολόγος Μηχανικός ΤΕ' : $coBrandTitle;

        $sigLeftHtml = '<div style="font-family:dejavusans; font-size:8.5pt; line-height:1.45;">'
            . '<span style="color:#64748b; font-size:8pt;">Εκ μέρους της εταιρείας,</span><br/>'
            . '<b style="color:#0f172a; font-size:9.5pt;">Με εκτίμηση,</b><br/>'
            . ($signPath !== '' && file_exists($signPath) ? '<img src="' . $signPath . '" width="92" /><br/>' : '<br/><br/>')
            . '<b style="color:#0f172a; font-size:9.5pt;">' . htmlspecialchars($signerName) . '</b>'
            . ($signerRole !== $signerName ? '<br/><span style="color:#64748b; font-size:8pt;">' . htmlspecialchars($signerRole) . '</span>' : '')
            . '</div>';
        $pdf->writeHTMLCell(92, 0, 16, $signY, $sigLeftHtml, 0, 0, false, true, 'L');

        // Dashed Orange Acceptance Box
        $pdf->SetFillColor(255, 252, 247);
        $pdf->SetDrawColor(234, 88, 12);
        $pdf->SetLineStyle(['width' => 0.45, 'dash' => '2,2', 'color' => [234, 88, 12]]);
        $pdf->RoundedRect(114, $signY, 80, 38, 3, '1111', 'DF');
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0]);

        $pdf->SetXY(117, $signY + 5);
        $pdf->SetFont('dejavusans', 'B', 9);
        $pdf->SetTextColor(234, 88, 12);
        $pdf->Cell(74, 5, 'ΑΠΟΔΟΧΗ ΠΡΟΣΦΟΡΑΣ', 0, 1, 'C');

        $pdf->SetX(117);
        $pdf->SetFont('dejavusans', '', 7.8);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(74, 4.5, 'Υπογραφή & Σφραγίδα Πελάτη', 0, 1, 'C');

        $pdf->SetDrawColor(254, 215, 170);
        $pdf->SetLineStyle(['width' => 0.25, 'dash' => '1.5,1.5', 'color' => [254, 215, 170]]);
        $pdf->Line(120, $signY + 28, 188, $signY + 28);
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0]);

        $pdf->SetXY(117, $signY + 30);
        $pdf->SetFont('dejavusans', '', 7.5);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell(74, 4.5, 'Ημερομηνία: _____ / _____ / 202___', 0, 1, 'C');

        $filename = 'Προσφορα_' . $quoteNum . '_' . date('Y-m-d') . '.pdf';
        if ($outputMode === 'F' && $outputFile) {
            $pdf->Output($outputFile, 'F');
        } else {
            $pdf->Output($filename, $outputMode);
        }
    }

    /**
     * Send quote PDF by email
     */
    public function sendByEmail() {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Μη έγκυρη μέθοδος']);
            exit;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('QuoteExportController::sendByEmail - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Μη έγκυρο token ασφαλείας.']);
            exit;
        }

        $id            = (int)($_POST['id'] ?? 0);
        $toEmail       = trim($_POST['to_email'] ?? '');
        $customMessage = trim($_POST['custom_message'] ?? '');

        if (!$id) {
            echo json_encode(['success' => false, 'error' => 'Μη έγκυρη προσφορά']);
            exit;
        }
        if (!$toEmail || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'error' => 'Παρακαλώ εισάγετε έγκυρη διεύθυνση email']);
            exit;
        }

        $quoteModel = new Quote();
        $quote = $quoteModel->getWithDetails($id);
        if (!$quote) {
            echo json_encode(['success' => false, 'error' => 'Η προσφορά δεν βρέθηκε']);
            exit;
        }

        $co           = $this->getCompanySettings();
        $companyName  = $co['company_name'] ?: 'HandyCRM';
        $companyPhone = $co['company_phone'];
        $companyEmail = $co['company_email'];

        // Generate PDF to temp file (Puppeteer first, Mockup-1 TCPDF fallback)
        $safeNumber = preg_replace('/[^a-zA-Z0-9_-]/', '_', $quote['quote_number']);
        $tmpFile    = sys_get_temp_dir() . '/quote_' . $safeNumber . '_' . uniqid() . '.pdf';

        $html      = $this->buildQuoteHtml($quote, $co, false);
        $pdfBinary = $this->generateQuotePdfWithPuppeteer($html);
        if ($pdfBinary !== null) {
            file_put_contents($tmpFile, $pdfBinary);
        } else {
            $this->generateQuotePDFFallback($quote, $co, 'F', $tmpFile);
        }

        if (!file_exists($tmpFile)) {
            echo json_encode(['success' => false, 'error' => 'Αποτυχία δημιουργίας PDF']);
            exit;
        }

        try {
            require_once __DIR__ . '/../classes/EmailService.php';
            $emailService = new EmailService();

            if (!$emailService->isConfigured()) {
                @unlink($tmpFile);
                echo json_encode(['success' => false, 'error' => 'Το SMTP δεν έχει ρυθμιστεί. Παρακαλώ ελέγξτε τις ρυθμίσεις email.']);
                exit;
            }

            $mail = $emailService->createMailer();
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = 'Προσφορά #' . $quote['quote_number'] . ' — ' . $companyName;
            $mail->Body    = $this->buildEmailBody($quote, $companyName, $companyPhone, $companyEmail, $customMessage);
            $mail->addAttachment($tmpFile, 'Προσφορά_' . $quote['quote_number'] . '.pdf');
            $mail->send();

            @unlink($tmpFile);
            echo json_encode(['success' => true, 'message' => 'Η προσφορά εστάλη με επιτυχία στο ' . $toEmail]);
        } catch (\Exception $e) {
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Σφάλμα αποστολής: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Build HTML email body for quote
     */
    private function buildEmailBody($quote, $companyName, $companyPhone, $companyEmail, $customMessage = '') {
        $customerName = trim(($quote['customer_first_name'] ?? '') . ' ' . ($quote['customer_last_name'] ?? ''));
        if (($quote['customer_type'] ?? '') === 'company' && !empty($quote['customer_company_name'])) {
            $customerName = $quote['customer_company_name'];
        }
        if (empty($customerName)) {
            $customerName = 'Πελάτη';
        }

        $quoteTitle  = htmlspecialchars($quote['title'] ?? '');
        $quoteNumber = htmlspecialchars($quote['quote_number']);
        $validUntil  = date('d/m/Y', strtotime($quote['valid_until']));
        $totalAmount = number_format($quote['total_amount'], 2, ',', '.') . ' €';
        $companyH    = htmlspecialchars($companyName);

        $customHtml = '';
        if (!empty($customMessage)) {
            $customHtml = '<p style="margin:18px 0;font-size:14px;color:#444;line-height:1.7;background:#f0f4f8;border-left:4px solid #ea580c;padding:12px 16px;border-radius:0 6px 6px 0;">'
                        . nl2br(htmlspecialchars($customMessage)) . '</p>';
        }

        $contactParts = [];
        if (!empty($companyPhone)) $contactParts[] = '📞 ' . htmlspecialchars($companyPhone);
        if (!empty($companyEmail)) $contactParts[] = '✉️ ' . htmlspecialchars($companyEmail);
        $contactLine = !empty($contactParts)
            ? '<p style="margin:4px 0;font-size:13px;color:#555;">' . implode(' &nbsp;|&nbsp; ', $contactParts) . '</p>'
            : '';

        return '<!DOCTYPE html>
<html lang="el">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:30px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.10);">
        <tr>
          <td style="background:#0a192f;padding:28px 36px;border-bottom:4px solid #ea580c;">
            <h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:700;">📄 Προσφορά #' . $quoteNumber . '</h1>
            <p style="margin:6px 0 0;color:#cbd5e1;font-size:14px;">' . $companyH . '</p>
          </td>
        </tr>
        <tr>
          <td style="padding:32px 36px;">
            <p style="margin:0 0 16px;font-size:15px;color:#333;">Αγαπητέ/ή <strong>' . htmlspecialchars($customerName) . '</strong>,</p>
            <p style="margin:0 0 16px;font-size:15px;color:#333;line-height:1.6;">
              Σας αποστέλλουμε τη συνημμένη προσφορά μας σχετικά με:<br>
              <strong style="color:#0a192f;font-size:16px;">' . $quoteTitle . '</strong>
            </p>
            ' . $customHtml . '
            <table width="100%" cellpadding="12" cellspacing="0" style="background:#f8fafc;border-radius:6px;border:1px solid #e2e8f0;margin:20px 0;">
              <tr>
                <td style="font-size:13px;color:#64748b;">Αριθμός Προσφοράς</td>
                <td style="font-size:13px;font-weight:700;color:#0f172a;text-align:right;">#' . $quoteNumber . '</td>
              </tr>
              <tr>
                <td style="font-size:13px;color:#64748b;border-top:1px solid #e2e8f0;">Ισχύει Έως</td>
                <td style="font-size:13px;font-weight:700;color:#ea580c;text-align:right;border-top:1px solid #e2e8f0;">' . $validUntil . '</td>
              </tr>
              <tr>
                <td style="font-size:14px;color:#0a192f;font-weight:700;border-top:1px solid #e2e8f0;">Συνολικό Ποσό</td>
                <td style="font-size:16px;font-weight:700;color:#65a30d;text-align:right;border-top:1px solid #e2e8f0;">' . $totalAmount . '</td>
              </tr>
            </table>
            <p style="margin:0 0 6px;font-size:14px;color:#555;line-height:1.7;">
              Το PDF της προσφοράς επισυνάπτεται στο παρόν email για την ευκολία σας.<br>
              Για οποιαδήποτε διευκρίνιση ή πρόσθετη πληροφορία, είμαστε πάντα στη διάθεσή σας.
            </p>
            <p style="margin:24px 0 0;font-size:15px;color:#333;">
              Με εκτίμηση,<br>
              <strong>' . $companyH . '</strong>
            </p>
          </td>
        </tr>
        <tr>
          <td style="background:#f8fafc;padding:18px 36px;border-top:1px solid #e2e8f0;text-align:center;">
            ' . $contactLine . '
            <p style="margin:8px 0 0;font-size:11px;color:#94a3b8;">Αυτό το μήνυμα εστάλη αυτόματα από το σύστημα διαχείρισης ' . $companyH . '</p>
          </td>
        </tr>
      </table>
    </td></tr>
  </table>
</body>
</html>';
    }

    /**
     * Get status label in Greek
     */
    private function getStatusLabel($status) {
        $labels = [
            'draft'    => 'Πρόχειρο',
            'sent'     => 'Απεσταλμένο',
            'accepted' => 'Αποδεκτό',
            'rejected' => 'Απορριφθέν',
            'expired'  => 'Ληγμένο'
        ];
        return $labels[$status] ?? $status;
    }
}
