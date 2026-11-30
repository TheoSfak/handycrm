<?php
/**
 * Quote Export Controller
 * Handles Executive Corporate PDF export (Puppeteer + TCPDF fallback) and Email delivery for quotes.
 */

require_once __DIR__ . '/../models/Settings.php';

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
     * Encode a local image file as a base64 data URI for reliable in-memory PDF rendering.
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
     * Resolve signature image from template assets.
     */
    private function resolveSignatureBase64(): string {
        $candidates = [
            __DIR__ . '/../uploads/template_images/image6.jpeg',
            __DIR__ . '/../templates/docx_images/image6.jpeg',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path) && is_file($path)) {
                return $this->getBase64Image($path);
            }
        }
        return '';
    }

    /**
     * Generate PDF binary in-memory using Puppeteer (scripts/generate_pdf_puppeteer.js).
     */
    private function generateQuotePdfWithPuppeteer(string $html): ?string {
        $projectRoot = dirname(__DIR__);
        $scriptPath  = $projectRoot . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'generate_pdf_puppeteer.js';
        if (!file_exists($scriptPath)) {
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
        if ($exitCode === 0 && strlen($pdfBinary) > 1000) {
            return $pdfBinary;
        }

        if (!empty($stderr)) {
            error_log('QuoteExportController Puppeteer error: ' . $stderr);
        }
        return null;
    }

    /**
     * Generate PDF for a quote (Mockup 1 Executive Corporate via Puppeteer, with TCPDF fallback).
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

        $co   = $this->getCompanySettings();
        $html = $this->buildQuoteHtml($quote, $co);

        if (($_GET['format'] ?? '') === 'html') {
            header('Content-Type: text/html; charset=utf-8');
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $html;
            exit;
        }

        $safeNumber = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)($quote['quote_number'] ?? $id));
        $filename   = 'Προσφορα_' . $safeNumber . '_' . date('Y-m-d') . '.pdf';

        $pdfBinary = $this->generateQuotePdfWithPuppeteer($html);
        if ($pdfBinary !== null) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($pdfBinary));
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $pdfBinary;
            exit;
        }

        // TCPDF fallback if Chrome/Puppeteer is unavailable on the host
        $this->generateQuotePDFFallback($quote, $co, 'I');
    }

    /**
     * Build Mockup 1 Executive Corporate HTML document (2+ A4 pages, matching Maintenance Offers).
     */
    public function buildQuoteHtml(array $quote, array $co): string {
        [, $logoBase64] = $this->resolveLogoAsset($co);
        $signBase64 = $this->resolveSignatureBase64();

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
        $coLegalRep  = trim($co['company_legal_rep'] ?? '');

        $legalRepFormatted = '';
        if ($coLegalRep !== '') {
            $repWords = preg_split('/\s+/u', $coLegalRep);
            $repFormattedArr = [];
            foreach ($repWords as $w) {
                $repFormattedArr[] = mb_convert_case($w, MB_CASE_TITLE, 'UTF-8');
            }
            $legalRepFormatted = implode(' ', $repFormattedArr);
            $legalRepFormatted = str_replace(['Σφακιανακησ', 'Κωνσταντινοσ'], ['Σφακιανάκης', 'Κωνσταντίνος'], $legalRepFormatted);
        }

        // Cover footer strings from settings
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

        // Running footer string from settings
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

        // Quote metadata
        $quoteNum   = htmlspecialchars((string)($quote['quote_number'] ?? ''));
        $issueDate  = !empty($quote['created_at']) ? date('d/m/Y', strtotime($quote['created_at'])) : date('d/m/Y');
        $validUntil = !empty($quote['valid_until']) ? date('d/m/Y', strtotime($quote['valid_until'])) : date('d/m/Y', strtotime('+30 days'));
        $statusLbl  = htmlspecialchars($this->getStatusLabel($quote['status'] ?? 'draft'));
        $quoteTitle = htmlspecialchars(trim((string)($quote['title'] ?? '')));
        $quoteDesc  = trim((string)($quote['description'] ?? ''));

        // Customer details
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
        $custEmail   = trim((string)($quote['customer_email'] ?? ''));
        $custVat     = trim((string)($quote['customer_vat'] ?? ''));

        // Financial totals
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

        // Terms, Payment Terms & Notes (NO warranty text or field)
        $paymentTerms = array_key_exists('payment_terms', $quote) && $quote['payment_terms'] !== null
            ? trim((string)$quote['payment_terms'])
            : Quote::DEFAULT_PAYMENT_TERMS;
        $termsText = array_key_exists('terms_conditions', $quote) && $quote['terms_conditions'] !== null
            ? trim((string)$quote['terms_conditions'])
            : Quote::DEFAULT_TERMS;
        $notesText = trim((string)($quote['notes'] ?? ''));

        // Paginate line items across Page 2..N so A4 pages never overflow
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
    html, body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
    .page { margin: 0 !important; box-shadow: none !important; page-break-after: always !important; break-after: page !important; }
    .page:last-child { page-break-after: avoid !important; break-after: avoid !important; }
  }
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
     * TCPDF fallback generator when Chrome/Puppeteer is unavailable.
     */
    private function generateQuotePDFFallback(array $quote, array $co, $outputMode = 'I', $outputFile = '') {
        require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';

        $companyName    = $co['company_name'] ?: 'HandyCRM';
        $companyAddress = $co['company_address'];
        $companyPhone   = $co['company_phone'];
        $companyEmail   = $co['company_email'];
        $companyVat     = $co['company_tax_id'];
        $currency       = $co['currency_symbol'] ?: '€';

        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetAuthor($companyName);
        $pdf->SetTitle('Προσφορά #' . $quote['quote_number']);
        $pdf->SetSubject('Προσφορά');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 10, 12);
        $pdf->SetAutoPageBreak(TRUE, 12);
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->AddPage();

        [$logoPath] = $this->resolveLogoAsset($co);
        if ($logoPath !== '' && file_exists($logoPath)) {
            $logoWidth  = 70;
            $pageWidth  = $pdf->getPageWidth();
            $logoX      = ($pageWidth - $logoWidth) / 2;
            $logoStartY = 10;
            $pdf->Image($logoPath, $logoX, $logoStartY, $logoWidth, 0, '', '', '', false, 300, '', false, false, 0);
            $imgInfo = @getimagesize($logoPath);
            $imgHeightMM = ($imgInfo && $imgInfo[0] > 0) ? ($imgInfo[1] / $imgInfo[0]) * $logoWidth : 20;
            $pdf->SetY($logoStartY + $imgHeightMM + 6);
        }

        $html = '<h1 style="color: #ea580c; text-align: center; margin: 2px 0;">ΠΡΟΣΦΟΡΑ #' . htmlspecialchars($quote['quote_number']) . '</h1>';
        $html .= '<table cellpadding="2" style="width: 100%; margin-bottom: 2px;"><tr>
            <td style="width: 33%;"><strong>Ημερομηνία:</strong> ' . date('d/m/Y', strtotime($quote['created_at'])) . '</td>
            <td style="width: 33%;"><strong>Ισχύει μέχρι:</strong> ' . date('d/m/Y', strtotime($quote['valid_until'])) . '</td>
            <td style="width: 34%;"><strong>Κατάσταση:</strong> ' . $this->getStatusLabel($quote['status']) . '</td>
        </tr></table>';
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->Ln(2);

        $customerName = ($quote['customer_type'] ?? '') === 'company' && !empty($quote['customer_company_name'])
            ? $quote['customer_company_name']
            : trim(($quote['customer_first_name'] ?? '') . ' ' . ($quote['customer_last_name'] ?? ''));

        $html = '<table cellpadding="5" style="width: 100%;"><tr>
            <td style="width: 50%; vertical-align: top;">
                <h3 style="color: #0a192f;">ΣΤΟΙΧΕΙΑ ΠΕΛΑΤΗ</h3>
                <p style="margin:0;"><strong>' . htmlspecialchars($customerName) . '</strong></p>';
        if (!empty($quote['customer_address'])) $html .= '<p style="margin:2px 0;">' . htmlspecialchars($quote['customer_address']) . '</p>';
        if (!empty($quote['customer_phone']))   $html .= '<p style="margin:2px 0;">Τηλ: ' . htmlspecialchars($quote['customer_phone']) . '</p>';
        if (!empty($quote['customer_email']))   $html .= '<p style="margin:2px 0;">Email: ' . htmlspecialchars($quote['customer_email']) . '</p>';
        if (!empty($quote['customer_vat']))     $html .= '<p style="margin:2px 0;">ΑΦΜ: ' . htmlspecialchars($quote['customer_vat']) . '</p>';
        $html .= '</td><td style="width: 50%; vertical-align: top; text-align: right;">
                <h3 style="color: #0a192f;">ΣΤΟΙΧΕΙΑ ΕΤΑΙΡΕΙΑΣ</h3>
                <p style="margin:0;"><strong>' . htmlspecialchars($companyName) . '</strong></p>';
        if ($companyAddress !== '') $html .= '<p style="margin:2px 0;">' . htmlspecialchars($companyAddress) . '</p>';
        if ($companyPhone !== '')   $html .= '<p style="margin:2px 0;">Τηλ: ' . htmlspecialchars($companyPhone) . '</p>';
        if ($companyEmail !== '')   $html .= '<p style="margin:2px 0;">Email: ' . htmlspecialchars($companyEmail) . '</p>';
        if ($companyVat !== '')     $html .= '<p style="margin:2px 0;">ΑΦΜ: ' . htmlspecialchars($companyVat) . '</p>';
        $html .= '</td></tr></table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        if (!empty($quote['title'])) {
            $pdf->writeHTML('<h3 style="color:#0a192f;">' . htmlspecialchars($quote['title']) . '</h3>', true, false, true, false, '');
        }
        if (!empty($quote['description'])) {
            $pdf->writeHTML('<p style="font-size:10px;">' . nl2br(htmlspecialchars($quote['description'])) . '</p>', true, false, true, false, '');
        }

        $html = '<table border="1" cellpadding="5" style="width: 100%; border-collapse: collapse;">
            <thead><tr style="background-color: #0a192f; color: white;">
                <th style="width: 50%; text-align: left;">Περιγραφή</th>
                <th style="width: 15%; text-align: center;">Ποσότητα</th>
                <th style="width: 17.5%; text-align: right;">Τιμή μονάδας</th>
                <th style="width: 17.5%; text-align: right;">Σύνολο</th>
            </tr></thead><tbody>';

        $subtotal = 0;
        foreach (($quote['items'] ?? []) as $item) {
            $itemTotal = (float)$item['quantity'] * (float)$item['unit_price'];
            $subtotal += $itemTotal;
            $html .= '<tr>
                <td>' . htmlspecialchars($item['description']) . '</td>
                <td style="text-align: center;">' . number_format((float)$item['quantity'], 2, ',', '.') . '</td>
                <td style="text-align: right;">' . number_format((float)$item['unit_price'], 2, ',', '.') . ' ' . $currency . '</td>
                <td style="text-align: right;">' . number_format($itemTotal, 2, ',', '.') . ' ' . $currency . '</td>
            </tr>';
        }
        $discount = (float)($quote['discount_amount'] ?? 0);
        $vatRate  = (float)($quote['vat_rate'] ?? 24);
        $vatAmt   = (float)($quote['vat_amount'] ?? ($subtotal - $discount) * ($vatRate / 100));

        $html .= '</tbody><tfoot>
            <tr><td colspan="3" style="text-align:right;"><strong>Υποσύνολο:</strong></td><td style="text-align:right;"><strong>' . number_format($subtotal, 2, ',', '.') . ' ' . $currency . '</strong></td></tr>';
        if ($discount > 0) {
            $html .= '<tr><td colspan="3" style="text-align:right;">Έκπτωση:</td><td style="text-align:right;">-' . number_format($discount, 2, ',', '.') . ' ' . $currency . '</td></tr>';
        }
        $html .= '<tr><td colspan="3" style="text-align:right;">Φ.Π.Α. (' . number_format($vatRate, 0) . '%):</td><td style="text-align:right;">' . number_format($vatAmt, 2, ',', '.') . ' ' . $currency . '</td></tr>';
        $html .= '<tr style="background-color:#ea580c; color:#ffffff;"><td colspan="3" style="text-align:right;font-size:12px;"><strong>ΣΥΝΟΛΟ:</strong></td><td style="text-align:right;font-size:12px;"><strong>' . number_format((float)$quote['total_amount'], 2, ',', '.') . ' ' . $currency . '</strong></td></tr>
        </tfoot></table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        $paymentTerms = array_key_exists('payment_terms', $quote) && $quote['payment_terms'] !== null
            ? trim((string)$quote['payment_terms'])
            : Quote::DEFAULT_PAYMENT_TERMS;
        $termsText = array_key_exists('terms_conditions', $quote) && $quote['terms_conditions'] !== null
            ? trim((string)$quote['terms_conditions'])
            : Quote::DEFAULT_TERMS;

        if ($paymentTerms !== '' || $termsText !== '' || !empty($quote['notes'])) {
            $pdf->Ln(6);
            $termsHtml = '<h4 style="color:#0a192f;">Όροι &amp; Πληρωμή:</h4>';
            if ($paymentTerms !== '') $termsHtml .= '<p style="font-size:9px;"><strong>Τρόπος Πληρωμής:</strong> ' . htmlspecialchars($paymentTerms) . '</p>';
            if ($termsText !== '')    $termsHtml .= '<p style="font-size:9px;"><strong>Όροι:</strong> ' . nl2br(htmlspecialchars($termsText)) . '</p>';
            if (!empty($quote['notes'])) $termsHtml .= '<p style="font-size:9px;"><strong>Σημειώσεις:</strong> ' . nl2br(htmlspecialchars($quote['notes'])) . '</p>';
            $pdf->writeHTML($termsHtml, true, false, true, false, '');
        }

        $filename = 'Προσφορα_' . $quote['quote_number'] . '_' . date('Y-m-d') . '.pdf';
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

        // Generate PDF to temp file (Puppeteer first, TCPDF fallback)
        $safeNumber = preg_replace('/[^a-zA-Z0-9_-]/', '_', $quote['quote_number']);
        $tmpFile    = sys_get_temp_dir() . '/quote_' . $safeNumber . '_' . uniqid() . '.pdf';

        $html      = $this->buildQuoteHtml($quote, $co);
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
