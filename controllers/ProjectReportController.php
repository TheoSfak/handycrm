<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
require_once __DIR__ . '/../helpers/greek_weekday.php';

// Custom PDF class with footer
class CustomPDF extends TCPDF {
    private $companySettings = [];
    
    public function setCompanySettings($settings) {
        $this->companySettings = $settings;
    }
    
    public function Footer() {
        $this->SetY(-30);
        $this->SetFont('dejavusans', '', 8);
        
        // Footer with border
        $html = '<div style="border-top: 2px solid #3498db; padding-top: 8px; margin-top: 10px;">';
        $html .= '<table style="width: 100%; border: none;">';
        $html .= '<tr>';
        
        // Left: Company info
        $html .= '<td style="width: 70%; border: none; text-align: left; vertical-align: top;">';
        $html .= '<strong style="font-size: 10px; color: #2c3e50;">' . htmlspecialchars($this->companySettings['company_name'] ?? '') . '</strong><br>';
        
        // Address
        if (!empty($this->companySettings['company_address'])) {
            $html .= '<span style="font-size: 8px; color: #7f8c8d;">' . htmlspecialchars($this->companySettings['company_address']) . '</span><br>';
        }
        
        // Contact info line
        $contactInfo = [];
        if (!empty($this->companySettings['company_phone'])) {
            $contactInfo[] = 'Τ: ' . htmlspecialchars($this->companySettings['company_phone']);
        }
        if (!empty($this->companySettings['company_email'])) {
            $contactInfo[] = htmlspecialchars($this->companySettings['company_email']);
        }
        if (!empty($this->companySettings['company_tax_id'])) {
            $contactInfo[] = 'ΑΦΜ: ' . htmlspecialchars($this->companySettings['company_tax_id']);
        }
        
        if (!empty($contactInfo)) {
            $html .= '<span style="font-size: 7px; color: #95a5a6;">' . implode(' | ', $contactInfo) . '</span>';
        }
        
        $html .= '</td>';
        
        // Right: Page number
        $html .= '<td style="width: 30%; border: none; text-align: right; vertical-align: top;">';
        $html .= '<span style="font-size: 9px; color: #34495e; font-weight: bold;">Σελίδα ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages() . '</span><br>';
        $html .= '<span style="font-size: 7px; color: #95a5a6;">' . date('d/m/Y H:i') . '</span>';
        $html .= '</td>';
        
        $html .= '</tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        $this->writeHTML($html, true, false, true, false, '');
    }
}

class ProjectReportController extends BaseController {
    private static ?array $taskLaborColumnsCache = null;
    
    public function __construct() {
        parent::__construct();
    }
    
    public function generate($projectId) {
        // Check if user is logged in
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/auth/login');
            exit;
        }

        // Validate CSRF token. Deliberately unconditional (not the
        // `if (!DEBUG_MODE) { ... }`-guarded pattern used elsewhere in this
        // codebase): DEBUG_MODE is currently true in config/config.php, which
        // would make that guard skip validation entirely and leave this
        // endpoint exactly as forgeable as before. This can email a generated
        // report to an attacker-controlled address, so it validates
        // regardless of DEBUG_MODE.
        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectReportController::generate - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/projects');
        }

        // Get date filters (accept both Y-m-d and d/m/Y)
        $fromDate = $this->normalizeDateInput($_POST['from_date'] ?? null);
        $toDate = $this->normalizeDateInput($_POST['to_date'] ?? null);

        // Get selected task IDs (null = no restriction, empty array = nothing selected)
        $taskIds = null;
        if (isset($_POST['task_ids']) && is_array($_POST['task_ids'])) {
            $taskIds = array_values(array_unique(array_filter(
                array_map('intval', $_POST['task_ids']),
                function($id) { return $id > 0; }
            )));
        }

        // Get hide prices options
        $hideLaborPrices     = isset($_POST['hide_labor_prices'])     && $_POST['hide_labor_prices']     === '1';
        $hideMaterialsPrices = isset($_POST['hide_materials_prices']) && $_POST['hide_materials_prices'] === '1';
        // Legacy: old single checkbox still works
        if (isset($_POST['hide_prices']) && $_POST['hide_prices'] === '1') {
            $hideLaborPrices = true;
            $hideMaterialsPrices = true;
        }
        
        // Get report content filter (materials, labor, or both)
        $reportContent = isset($_POST['report_content']) ? $_POST['report_content'] : 'both';

        // Show tasks section (dates + descriptions table)
        $showTasks = isset($_POST['show_tasks']) && $_POST['show_tasks'] === '1';

        // Show technician names (instead of just a count) in the tasks table
        $showTechnicianNames = isset($_POST['show_technician_names']) && $_POST['show_technician_names'] === '1';

        // Optional project total (shown only when materials-only + hide material prices)
        $projectTotal = null;
        if (isset($_POST['project_total']) && $_POST['project_total'] !== '') {
            $val = floatval($_POST['project_total']);
            if ($val > 0) {
                $projectTotal = $val;
            }
        }

        // Get report notes
        $reportNotes = isset($_POST['report_notes']) && !empty($_POST['report_notes']) ? $_POST['report_notes'] : null;
        
        // Get project data
        $project = $this->getProject($projectId);
        if (!$project) {
            die('Project not found');
        }

        // Optional report subtitle — combined with the project title (e.g. "Creta Maris - Grafeia")
        $reportSubtitle = isset($_POST['report_subtitle']) ? trim($_POST['report_subtitle']) : '';
        $reportName = $project['title'];
        if ($reportSubtitle !== '') {
            $reportName .= ' - ' . $reportSubtitle;
        }

        // Get customer data
        $customer = $this->getCustomer($project['customer_id']);
        
        // Get company settings
        $settings = $this->getCompanySettings();
        
        // Get tasks with date filter
        $tasks = $this->getTasks($projectId, $fromDate, $toDate, $taskIds);

        // Get aggregated materials (only if needed)
        $materials = [];
        if ($reportContent === 'both' || $reportContent === 'materials') {
            $materials = $this->getAggregatedMaterials($projectId, $fromDate, $toDate, $taskIds);
        }

        // Get aggregated labor (only if needed)
        $labor = [];
        if ($reportContent === 'both' || $reportContent === 'labor') {
            $labor = $this->getAggregatedLabor($projectId, $fromDate, $toDate, $taskIds);
        }
        
        // Calculate totals
        $totals = $this->calculateTotals($materials, $labor);
        
        // Generate PDF
        $this->generatePDF($project, $customer, $settings, $tasks, $materials, $labor, $totals, $fromDate, $toDate, $hideLaborPrices, $hideMaterialsPrices, $reportNotes, $showTasks, $projectTotal, $reportName, $showTechnicianNames);
    }

    private function getProject($projectId) {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare("
            SELECT * FROM projects WHERE id = ?
        ");
        $stmt->execute([$projectId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    private function getCustomer($customerId) {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->prepare("
            SELECT * FROM customers WHERE id = ?
        ");
        $stmt->execute([$customerId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    private function getCompanySettings() {
        $pdo = $this->db->getPdo();
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        return $settings;
    }
    
    private function getTasks($projectId, $fromDate = null, $toDate = null, $taskIds = null) {
        if ($taskIds !== null && empty($taskIds)) {
            return [];
        }

        $pdo = $this->db->getPdo();
        $resolvedNameExpr = "NULLIF(TRIM(COALESCE(NULLIF(TRIM(tl.technician_name), ''), CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')))), '')";
        $sql = "
            SELECT pt.*,
                   CASE WHEN pt.task_type = 'single_day' THEN pt.task_date ELSE pt.date_from END as display_date,
                   COUNT(DISTINCT $resolvedNameExpr) as tech_count,
                   GROUP_CONCAT(DISTINCT $resolvedNameExpr ORDER BY $resolvedNameExpr SEPARATOR '||') as tech_names,
                   COALESCE(SUM(tl.hours_worked), 0) as task_total_hours
            FROM project_tasks pt
            LEFT JOIN task_labor tl ON tl.task_id = pt.id
            LEFT JOIN users u ON tl.technician_id = u.id
            WHERE pt.project_id = ? AND pt.deleted_at IS NULL
        ";
        $params = [$projectId];

        if ($fromDate && $toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date BETWEEN ? AND ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ? AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $toDate;
            $params[] = $toDate;
            $params[] = $fromDate;
        }

        if ($taskIds !== null) {
            $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
            $sql .= " AND pt.id IN ($placeholders)";
            $params = array_merge($params, $taskIds);
        }

        $sql .= " GROUP BY pt.id ORDER BY CASE WHEN pt.task_type = 'single_day' THEN pt.task_date ELSE pt.date_from END ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Per-task, per-technician hours and 8-hour days (ημερομίσθια), keyed by task id.
     * Technician rows with no name are skipped, matching the tech_count in getTasks().
     */
    private function getTaskTechnicians(array $taskIds) {
        if (empty($taskIds)) {
            return [];
        }

        $pdo = $this->db->getPdo();
        $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
        $resolvedNameExpr = "NULLIF(TRIM(COALESCE(NULLIF(TRIM(tl.technician_name), ''), CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')))), '')";
        $stmt = $pdo->prepare("
            SELECT tl.task_id,
                   $resolvedNameExpr as technician_name,
                   COALESCE(SUM(tl.hours_worked), 0) as hours
            FROM task_labor tl
            LEFT JOIN users u ON tl.technician_id = u.id
            WHERE tl.task_id IN ($placeholders)
              AND $resolvedNameExpr IS NOT NULL
            GROUP BY tl.task_id, $resolvedNameExpr
            ORDER BY tl.task_id, technician_name
        ");
        $stmt->execute(array_map('intval', $taskIds));

        $byTask = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byTask[(int)$row['task_id']][] = $row;
        }
        return $byTask;
    }

    private function getAggregatedMaterials($projectId, $fromDate = null, $toDate = null, $taskIds = null) {
        if ($taskIds !== null && empty($taskIds)) {
            return [];
        }

        $pdo = $this->db->getPdo();
        $sql = "
            SELECT
                tm.description as material_name,
                tm.unit_type as unit,
                SUM(tm.quantity) as total_quantity,
                AVG(tm.unit_price) as unit_cost,
                SUM(tm.subtotal) as total_cost
            FROM task_materials tm
            LEFT JOIN project_tasks pt ON tm.task_id = pt.id
            WHERE pt.project_id = ? AND pt.deleted_at IS NULL
        ";
        $params = [$projectId];

        if ($fromDate && $toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date BETWEEN ? AND ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ? AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $toDate;
            $params[] = $toDate;
            $params[] = $fromDate;
        }

        if ($taskIds !== null) {
            $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
            $sql .= " AND pt.id IN ($placeholders)";
            $params = array_merge($params, $taskIds);
        }

        $sql .= " GROUP BY tm.description, tm.unit_type ORDER BY tm.description";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Debug: Log the materials
        if (DEBUG_MODE) {
            error_log("=== MATERIALS QUERY DEBUG ===");
            error_log("Total materials found: " . count($results));
            foreach ($results as $mat) {
                error_log("Material: " . $mat['material_name'] . " | Unit: " . $mat['unit'] . " | Qty: " . $mat['total_quantity'] . " | Unit Price: " . $mat['unit_cost'] . " | Total: " . $mat['total_cost']);
            }
        }

        return $results;
    }
    
    private function getAggregatedLabor($projectId, $fromDate = null, $toDate = null, $taskIds = null) {
        if ($taskIds !== null && empty($taskIds)) {
            return [];
        }

        $pdo = $this->db->getPdo();

        // Check task_labor columns once and cache results
        if (self::$taskLaborColumnsCache === null) {
            try {
                $stmt = $pdo->query("SHOW COLUMNS FROM task_labor");
                $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN, 0) : [];
                self::$taskLaborColumnsCache = [
                    'hasTechnicianName' => in_array('technician_name', $cols),
                    'hasHoursWorked' => in_array('hours_worked', $cols),
                    'hasTechnicianId' => in_array('technician_id', $cols)
                ];
            } catch (Exception $e) {
                self::$taskLaborColumnsCache = [
                    'hasTechnicianName' => false,
                    'hasHoursWorked' => true,
                    'hasTechnicianId' => true
                ];
            }
        }

        $hasTechnicianName = self::$taskLaborColumnsCache['hasTechnicianName'];
        $hasHoursWorked = self::$taskLaborColumnsCache['hasHoursWorked'];
        $hasTechnicianId = self::$taskLaborColumnsCache['hasTechnicianId'];

        if ($hasTechnicianName) {
            // Use technician_name if present and non-empty, otherwise fall back to users table
            $workerNameField = "COALESCE(NULLIF(TRIM(tl.technician_name), ''), NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), ''), 'Άλλος Τεχνικός')";
            $groupByField = $workerNameField;
        } else {
            // Fall back to user_id with JOIN to users table
            $workerNameField = "CONCAT(u.first_name, ' ', u.last_name)";
            $groupByField = "tl.user_id";
        }

        $hoursField = $hasHoursWorked ? "tl.hours_worked" : "tl.hours";
        $userIdField = $hasTechnicianId ? "tl.technician_id" : "tl.user_id";

        $sql = "
            SELECT
                $workerNameField as worker_name,
                SUM($hoursField) as total_hours,
                CEIL(SUM($hoursField) / 8) as total_days,
                COUNT(DISTINCT pt.id) as days_worked,
                AVG(tl.hourly_rate) as hourly_rate,
                SUM(tl.subtotal) as total_cost
            FROM task_labor tl
            LEFT JOIN project_tasks pt ON tl.task_id = pt.id
            LEFT JOIN users u ON $userIdField = u.id
            WHERE pt.project_id = ? AND pt.deleted_at IS NULL
        ";
        $params = [$projectId];

        if ($fromDate && $toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date BETWEEN ? AND ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ? AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $toDate;
            $params[] = $toDate;
            $params[] = $fromDate;
        }

        if ($taskIds !== null) {
            $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
            $sql .= " AND pt.id IN ($placeholders)";
            $params = array_merge($params, $taskIds);
        }

        $sql .= " GROUP BY $groupByField ORDER BY worker_name";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Ημερομίσθια are fractional (hours / 8), e.g. 2h -> 0,25. Max 2 decimals, trailing zeros trimmed.
     */
    private function formatDays($days) {
        return rtrim(rtrim(number_format((float)$days, 2, ',', '.'), '0'), ',');
    }

    private function calculateTotals($materials, $labor) {
        $materialsCost = 0;
        foreach ($materials as $material) {
            $materialsCost += $material['total_cost'];
        }
        
        $laborCost = 0;
        $totalHours = 0;
        foreach ($labor as $worker) {
            $laborCost += $worker['total_cost'];
            $totalHours += $worker['total_hours'];
        }
        $totalDays = $totalHours / 8;
        
        return [
            'materials_cost' => $materialsCost,
            'labor_cost' => $laborCost,
            'total_cost' => $materialsCost + $laborCost,
            'total_workers' => count($labor),
            'total_days' => $totalDays,
            'total_hours' => $totalHours,
            'total_materials' => count($materials)
        ];
    }
    
    private function generatePDF($project, $customer, $settings, $tasks, $materials, $labor, $totals, $fromDate, $toDate, $hideLaborPrices = false, $hideMaterialsPrices = false, $reportNotes = null, $showTasks = true, $projectTotal = null, $reportName = null, $showTechnicianNames = false) {
        if ($reportName === null) {
            $reportName = $project['title'];
        }

        // Create new PDF document with custom footer
        $pdf = new CustomPDF('P', 'mm', 'A4', true, 'UTF-8', false);

        // Pass settings to PDF for footer
        $pdf->setCompanySettings($settings);

        // Set document information
        $pdf->SetCreator('HandyCRM');
        $pdf->SetAuthor($settings['company_name'] ?? 'HandyCRM');
        $pdf->SetTitle(__('projects.project_report') . ' - ' . $reportName);
        
        // Remove default header
        $pdf->setPrintHeader(false);
        
        // Set margins with larger bottom margin to avoid splitting
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(TRUE, 35); // Larger bottom margin
        
        // Add a page
        $pdf->AddPage();
        
        // Set font
        $pdf->SetFont('dejavusans', '', 10);
        
        // Build HTML content
        $html = $this->buildHTMLContent($project, $customer, $settings, $tasks, $materials, $labor, $totals, $fromDate, $toDate, $hideLaborPrices, $hideMaterialsPrices, $reportNotes, $showTasks, $projectTotal, $reportName, $showTechnicianNames);

        // Output HTML content
        $pdf->writeHTML($html, true, false, true, false, '');
        
        // Check if email sending is requested
        $sendByEmail = isset($_POST['send_by_email']) && $_POST['send_by_email'] == '1';
        $filename = $this->buildReportFilename($reportName, $fromDate, $toDate, $tasks);
        
        if ($sendByEmail) {
            // Send PDF via email
            $recipientEmail = $_POST['recipient_email'] ?? '';
            $subject = $_POST['email_subject'] ?? 'Αναφορά Έργου - ' . $reportName;
            $message = $_POST['email_message'] ?? '';
            $sendCopy = isset($_POST['send_copy_to_me']);
            
            if (empty($recipientEmail)) {
                $_SESSION['error'] = 'Το email παραλήπτη είναι υποχρεωτικό';
                header('Location: ' . BASE_URL . '/projects/' . $project['slug']);
                exit;
            }
            
            // Generate PDF to an ASCII temp file on disk; keep the Greek name for the attachment
            $tempPdfPath = sys_get_temp_dir() . '/project_report_' . uniqid('', true) . '.pdf';
            
            $pdf->Output($tempPdfPath, 'F');
            
            // Send email with PHPMailer
            require_once __DIR__ . '/../classes/EmailService.php';
            $emailService = new EmailService();
            
            if (!$emailService->isConfigured()) {
                $_SESSION['error'] = 'Το σύστημα email δεν είναι ρυθμισμένο';
                unlink($tempPdfPath);
                header('Location: ' . BASE_URL . '/projects/' . $project['slug']);
                exit;
            }
            
            try {
                $mail = $emailService->createMailer();
                $mail->addAddress($recipientEmail, $customer['name'] ?? '');
                
                if ($sendCopy && isset($_SESSION['email'])) {
                    $mail->addCC($_SESSION['email']);
                }
                
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = nl2br(htmlspecialchars($message));
                $mail->AltBody = strip_tags($message);
                
                // Attach PDF
                $mail->addAttachment($tempPdfPath, $filename);
                
                $mail->send();
                
                // Log email (status should be 'sent' or 'failed')
                $emailService->logEmail($recipientEmail, $subject, $message, 'sent');
                
                // Clean up temp file
                unlink($tempPdfPath);
                
                $_SESSION['success'] = 'Η αναφορά στάλθηκε επιτυχώς στο ' . $recipientEmail;
                header('Location: ' . BASE_URL . '/projects/' . $project['slug']);
                exit;
                
            } catch (Exception $e) {
                error_log('Email project report failed in ProjectReportController::emailReport: ' . $e->getMessage());
                unlink($tempPdfPath);
                $_SESSION['error'] = 'Αποτυχία αποστολής email: ' . $e->getMessage();
                header('Location: ' . BASE_URL . '/projects/' . $project['slug']);
                exit;
            }
        } else {
            // Normal PDF download
            $pdf->Output($filename, 'I');
        }
    }
    
    private function buildFooterContent($settings, $pageNum = 1, $totalPages = 1) {
        $html = '<div style="border-top: 2px solid #3498db; padding-top: 8px; text-align: center;">';
        $html .= '<table style="width: 100%; border: none;">';
        $html .= '<tr>';
        
        // Left: Company info
        $html .= '<td style="width: 70%; border: none; text-align: left; padding: 0;">';
        $html .= '<strong style="font-size: 9px; color: #2c3e50;">' . htmlspecialchars($settings['company_name'] ?? '') . '</strong><br>';
        
        $contactInfo = [];
        if (!empty($settings['company_phone'])) {
            $contactInfo[] = 'Τ: ' . htmlspecialchars($settings['company_phone']);
        }
        if (!empty($settings['company_email'])) {
            $contactInfo[] = htmlspecialchars($settings['company_email']);
        }
        if (!empty($settings['company_tax_id'])) {
            $contactInfo[] = 'ΑΦΜ: ' . htmlspecialchars($settings['company_tax_id']);
        }
        
        if (!empty($contactInfo)) {
            $html .= '<span style="font-size: 7px; color: #7f8c8d;">' . implode(' | ', $contactInfo) . '</span>';
        }
        
        $html .= '</td>';
        
        // Right: Page number
        $html .= '<td style="width: 30%; border: none; text-align: right; padding: 0;">';
        $html .= '<span style="font-size: 8px; color: #95a5a6;">Σελίδα ' . $pageNum . ' από ' . $totalPages . '</span><br>';
        $html .= '<span style="font-size: 7px; color: #bdc3c7;">' . date('d/m/Y H:i') . '</span>';
        $html .= '</td>';
        
        $html .= '</tr>';
        $html .= '</table>';
        $html .= '</div>';
        
        return $html;
    }
    
    private function buildHTMLContent($project, $customer, $settings, $tasks, $materials, $labor, $totals, $fromDate, $toDate, $hideLaborPrices = false, $hideMaterialsPrices = false, $reportNotes = null, $showTasks = true, $projectTotal = null, $reportName = null, $showTechnicianNames = false) {
        if ($reportName === null) {
            $reportName = $project['title'];
        }
        // Always use HTML entity for euro to avoid server encoding issues
        // The database might have corrupted € character depending on server charset
        $currencySymbol = '&euro;';
        
        $html = '
        <style>
            body { font-family: "DejaVu Sans", sans-serif; }
            h1 { 
                color: #2c3e50; 
                font-size: 26px; 
                font-weight: bold;
                margin-bottom: 10px;
                letter-spacing: 1px;
            }
            h2 { 
                color: #34495e; 
                font-size: 16px; 
                font-weight: bold;
                margin-top: 25px; 
                margin-bottom: 20px; 
                padding-bottom: 8px;
                page-break-after: avoid;
                letter-spacing: 0.5px;
            }
            h3 { 
                color: #7f8c8d; 
                font-size: 11px; 
                font-weight: bold;
                margin-top: 0; 
                margin-bottom: 8px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            table { 
                border-collapse: collapse; 
                width: 100%; 
                margin-top: 10px;
                margin-bottom: 20px; 
                page-break-inside: auto;
                box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            }
            thead { 
                display: table-header-group;
            }
            tbody {
                display: table-row-group;
            }
            th { 
                background: linear-gradient(180deg, #3498db 0%, #2980b9 100%);
                color: #000000; 
                padding: 10px 8px; 
                text-align: left; 
                font-size: 10px;
                font-weight: bold;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                border: 1px solid #2980b9;
            }
            td { 
                border: 1px solid #ecf0f1; 
                padding: 8px; 
                font-size: 10px;
                line-height: 1.4;
            }
            tr:nth-child(even) {
                background-color: #f8f9fa;
            }
            .text-right { text-align: right; }
            .text-center { text-align: center; }
            .company-logo { 
                max-height: 45px; 
                width: auto; 
                display: block; 
                margin: 0 auto;
            }
        </style>
        ';
        
        // Logo at top center
        if (!empty($settings['company_logo'])) {
            $logoPath = __DIR__ . '/../' . $settings['company_logo'];
            if (file_exists($logoPath)) {
                $html .= '<div style="text-align: center; margin-bottom: 20px;">';
                $html .= '<img src="' . $logoPath . '" class="company-logo" />';
                $html .= '</div>';
            }
        }
        
        // Header with Company and Customer Info - Simple & Clean
        $html .= '<table style="margin-bottom: 25px; border: none;">';
        $html .= '<tr>';
        
        // Customer Info (Left)
        $html .= '<td style="width: 50%; border: none; vertical-align: top; padding-right: 15px;">';
        $html .= '<h3 style="margin-top: 0; color: #3498db; margin-bottom: 10px;">ΠΕΛΑΤΗΣ</h3>';
        
        // Customer Name/Company
        if (!empty($customer['company_name'])) {
            $html .= '<strong style="font-size: 13px; color: #2c3e50;">' . htmlspecialchars($customer['company_name']) . '</strong><br>';
            $customerName = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
            if (!empty($customerName)) {
                $html .= '<span style="font-size: 10px; color: #7f8c8d;">' . htmlspecialchars($customerName) . '</span><br>';
            }
        } else {
            $customerName = trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''));
            $html .= '<strong style="font-size: 13px; color: #2c3e50;">' . htmlspecialchars($customerName) . '</strong><br>';
        }
        
        // Address
        if (!empty($customer['address'])) {
            $html .= '<span style="font-size: 10px;">' . htmlspecialchars($customer['address']) . '</span><br>';
        }
        
        // City & Postal Code
        $cityPostal = [];
        if (!empty($customer['postal_code'])) {
            $cityPostal[] = htmlspecialchars($customer['postal_code']);
        }
        if (!empty($customer['city'])) {
            $cityPostal[] = htmlspecialchars($customer['city']);
        }
        if (!empty($cityPostal)) {
            $html .= '<span style="font-size: 10px;">' . implode(', ', $cityPostal) . '</span><br>';
        }
        
        // Tax ID (ΑΦΜ)
        if (!empty($customer['tax_id'])) {
            $html .= '<span style="font-size: 10px;">ΑΦΜ: ' . htmlspecialchars($customer['tax_id']) . '</span><br>';
        }
        
        // Phone
        if (!empty($customer['phone'])) {
            $html .= '<span style="font-size: 9px; color: #7f8c8d;">Τηλ: ' . htmlspecialchars($customer['phone']) . '</span><br>';
        }
        
        // Email
        if (!empty($customer['email'])) {
            $html .= '<span style="font-size: 9px; color: #7f8c8d;">Email: ' . htmlspecialchars($customer['email']) . '</span>';
        }
        
        $html .= '</td>';
        
        // Company Info (Right)
        $html .= '<td style="width: 50%; border: none; vertical-align: top; padding-left: 15px;">';
        $html .= '<h3 style="margin-top: 0; color: #2c3e50; margin-bottom: 10px;">' . htmlspecialchars($settings['company_name'] ?? '') . '</h3>';
        
        if (!empty($settings['company_address'])) {
            $html .= '<span style="font-size: 10px; color: #2c3e50;">' . htmlspecialchars($settings['company_address']) . '</span><br>';
        }
        if (!empty($settings['company_phone'])) {
            $html .= '<span style="font-size: 9px; color: #7f8c8d;">Τηλ: ' . htmlspecialchars($settings['company_phone']) . '</span><br>';
        }
        if (!empty($settings['company_email'])) {
            $html .= '<span style="font-size: 9px; color: #7f8c8d;">Email: ' . htmlspecialchars($settings['company_email']) . '</span><br>';
        }
        if (!empty($settings['company_tax_id'])) {
            $html .= '<span style="font-size: 9px; color: #7f8c8d;">ΑΦΜ: ' . htmlspecialchars($settings['company_tax_id']) . '</span>';
        }
        
        $html .= '</td>';
        
        $html .= '</tr>';
        $html .= '</table>';
        
        // Report Title and Date
        $html .= '<h1 class="text-center" style="margin-top: 30px; margin-bottom: 15px;">ΑΝΑΦΟΡΑ ΕΡΓΟΥ</h1>';
        $html .= '<h2 class="text-center" style="border: none; margin-bottom: 15px; font-size: 20px;">' . htmlspecialchars($reportName) . '</h2>';
        
        // Date info
        $html .= '<p class="text-center" style="color: #7f8c8d; font-size: 11px; margin-top: 15px; margin-bottom: 30px;">';
        $html .= 'Ημερομηνία Αναφοράς: ' . date('d/m/Y');
        if ($fromDate && $toDate) {
            $html .= ' | Περίοδος: ' . date('d/m/Y', strtotime($fromDate)) . ' - ' . date('d/m/Y', strtotime($toDate));
        } else {
            $html .= ' | Όλη η Περίοδος Έργου';
        }
        $html .= '</p>';
        
        // Tasks Section
        if ($showTasks && !empty($tasks)) {
            $showLaborColumn = !empty($labor);
            $html .= '<h2><i class="fas fa-tasks"></i> ΕΡΓΑΣΙΕΣ</h2>';
            $html .= '<table>';
            $html .= '<thead nobr="true">';
            $namesColumn = $showLaborColumn && $showTechnicianNames;
            if ($namesColumn) {
                $html .= '<tr nobr="true"><th style="width: 15%; text-align: left; font-size: 8px;">ΗΜΕΡΟΜΗΝΙΑ</th><th style="width: 41%; text-align: left; padding-left: 8px; font-size: 8px;">ΠΕΡΙΓΡΑΦΗ ΕΡΓΑΣΙΑΣ</th><th style="width: 24%; text-align: left; font-size: 8px;">ΤΕΧΝΙΚΟΙ</th><th style="width: 20%; text-align: center; font-size: 8px;">ΗΜΕΡΟΜΙΣΘΙΑ</th></tr>';
            } elseif ($showLaborColumn) {
                $html .= '<tr nobr="true"><th style="width: 20%; text-align: left;">ΗΜΕΡΟΜΗΝΙΑ</th><th style="width: 55%; text-align: left; padding-left: 8px;">ΠΕΡΙΓΡΑΦΗ ΕΡΓΑΣΙΑΣ</th><th style="width: 25%; text-align: center;">ΗΜΕΡΟΜΙΣΘΙΑ</th></tr>';
            } else {
                $html .= '<tr nobr="true"><th style="width: 25%; text-align: left;">ΗΜΕΡΟΜΗΝΙΑ</th><th style="width: 75%; text-align: left; padding-left: 8px;">ΠΕΡΙΓΡΑΦΗ ΕΡΓΑΣΙΑΣ</th></tr>';
            }
            $html .= '</thead>';
            $html .= '<tbody>';
            foreach ($tasks as $task) {
                $techCount = (int)($task['tech_count'] ?? 0);
                $taskDays = (float)($task['task_total_hours'] ?? 0) / 8;

                $html .= '<tr nobr="true">';
                $dateCell = $this->formatTaskDateCell($task);
                if ($namesColumn) {
                    $names = array_filter(explode('||', (string)($task['tech_names'] ?? '')), 'strlen');
                    $namesCell = !empty($names)
                        ? implode('<br>', array_map('htmlspecialchars', $names))
                        : '-';
                    $daysCell = $taskDays > 0 ? $this->formatDays($taskDays) : '-';

                    $html .= '<td style="width: 15%;">' . $dateCell . '</td>';
                    $html .= '<td style="width: 41%; word-wrap: break-word; white-space: normal;"><strong>' . htmlspecialchars($task['description'] ?? '') . '</strong>';
                    if (!empty($task['notes'])) {
                        $html .= '<br><span style="color: #7f8c8d; font-size: 9px;">' . htmlspecialchars($task['notes']) . '</span>';
                    }
                    $html .= '</td>';
                    $html .= '<td style="width: 24%; font-size: 9px;">' . $namesCell . '</td>';
                    $html .= '<td style="width: 20%; text-align: center; font-size: 9px;">' . $daysCell . '</td>';
                } elseif ($showLaborColumn) {
                    if ($techCount > 0) {
                        $laborCell = 'Τεχνικοί: ' . $techCount . '<br><span style="font-size:9px; color:#7f8c8d;">Ημερομίσθια: ' . $this->formatDays($taskDays) . ' (8ωρα)</span>';
                    } else {
                        $laborCell = 'Τεχνικοί: -';
                    }
                    $html .= '<td style="width: 20%;">' . $dateCell . '</td>';
                    $html .= '<td style="width: 55%; word-wrap: break-word; white-space: normal;"><strong>' . htmlspecialchars($task['description'] ?? '') . '</strong>';
                    if (!empty($task['notes'])) {
                        $html .= '<br><span style="color: #7f8c8d; font-size: 9px;">' . htmlspecialchars($task['notes']) . '</span>';
                    }
                    $html .= '</td>';
                    $html .= '<td style="width: 25%; text-align: center; font-size: 9px;">' . $laborCell . '</td>';
                } else {
                    $html .= '<td style="width: 25%;">' . $dateCell . '</td>';
                    $html .= '<td style="width: 75%; word-wrap: break-word; white-space: normal;"><strong>' . htmlspecialchars($task['description'] ?? '') . '</strong>';
                    if (!empty($task['notes'])) {
                        $html .= '<br><span style="color: #7f8c8d; font-size: 9px;">' . htmlspecialchars($task['notes']) . '</span>';
                    }
                    $html .= '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody>';
            $html .= '</table>';
        }
        
        // Technicians per day — shown when task descriptions are hidden but technician names are requested
        if (!$showTasks && $showTechnicianNames && !empty($labor) && !empty($tasks)) {
            $techByTask = $this->getTaskTechnicians(array_column($tasks, 'id'));

            $html .= '<h2><i class="fas fa-users"></i> ΤΕΧΝΙΚΟΙ ΑΝΑ ΗΜΕΡΑ</h2>';
            $html .= '<table>';
            $html .= '<thead nobr="true">';
            $html .= '<tr nobr="true"><th style="width: 20%; text-align: left; font-size: 8px;">ΗΜΕΡΟΜΗΝΙΑ</th><th style="width: 40%; text-align: left; font-size: 8px;">ΤΕΧΝΙΚΟΣ</th><th style="width: 17%; text-align: center; font-size: 8px;">ΩΡΕΣ</th><th style="width: 23%; text-align: center; font-size: 8px;">ΗΜΕΡΟΜΙΣΘΙΑ</th></tr>';
            $html .= '</thead>';
            $html .= '<tbody>';
            foreach ($tasks as $task) {
                $rows = $techByTask[(int)$task['id']] ?? [];
                if (empty($rows)) {
                    continue;
                }

                $dateCell = $this->formatTaskDateCell($task);

                // One row per technician; the date is shown only on the first row of the day
                foreach ($rows as $i => $row) {
                    // The first row of each day (the one carrying the date) gets a light yellow background
                    $bg = $i === 0 ? 'background-color: #fff6d6;' : 'background-color: #ffffff;';
                    $html .= '<tr nobr="true">';
                    $html .= '<td style="width: 20%; ' . $bg . '">' . ($i === 0 ? '<strong>' . $dateCell . '</strong>' : '') . '</td>';
                    $html .= '<td style="width: 40%; ' . $bg . '">' . htmlspecialchars($row['technician_name']) . '</td>';
                    $html .= '<td style="width: 17%; text-align: center; ' . $bg . '">' . number_format((float)$row['hours'], 2, ',', '.') . 'h</td>';
                    $html .= '<td style="width: 23%; text-align: center; ' . $bg . '">' . $this->formatDays((float)$row['hours'] / 8) . '</td>';
                    $html .= '</tr>';
                }
            }
            $html .= '</tbody>';
            $html .= '</table>';
        }

        // Materials Section
        if (!empty($materials)) {
            $html .= '<h2><i class="fas fa-box"></i> ΥΛΙΚΑ (ΣΥΓΚΕΝΤΡΩΤΙΚΑ)</h2>';
            $html .= '<table>';
            $html .= '<thead nobr="true">';
            
            // Table headers
            if ($hideMaterialsPrices) {
                $html .= '<tr nobr="true"><th style="width: 50%;">ΥΛΙΚΟ</th><th class="text-center" style="width: 50%;">ΠΟΣΟΤΗΤΑ</th></tr>';
            } else {
                $html .= '<tr nobr="true"><th style="width: 40%;">ΥΛΙΚΟ</th><th class="text-center" style="width: 20%;">ΠΟΣΟΤΗΤΑ</th><th class="text-right" style="width: 20%;">ΤΙΜΗ ΜΟΝ.</th><th class="text-right" style="width: 20%;">ΣΥΝΟΛΟ</th></tr>';
            }
            
            $html .= '</thead>';
            $html .= '<tbody>';
            
            foreach ($materials as $material) {
                $html .= '<tr nobr="true">';
                
                if ($hideMaterialsPrices) {
                    $html .= '<td style="width: 50%;">' . htmlspecialchars($material['material_name']) . '</td>';
                    $html .= '<td class="text-center" style="width: 50%;">' . number_format($material['total_quantity'], 2, ',', '.') . ' ' . htmlspecialchars($material['unit']) . '</td>';
                } else {
                    $html .= '<td style="width: 40%;">' . htmlspecialchars($material['material_name']) . '</td>';
                    $html .= '<td class="text-center" style="width: 20%;">' . number_format($material['total_quantity'], 2, ',', '.') . ' ' . htmlspecialchars($material['unit']) . '</td>';
                    $html .= '<td class="text-right" style="width: 20%;">' . formatCurrencyWithVAT($material['unit_cost']) . '</td>';
                    $html .= '<td class="text-right" style="width: 20%;"><strong>' . formatCurrencyWithVAT($material['total_cost']) . '</strong></td>';
                }
                
                $html .= '</tr>';
            }
            
            $html .= '</tbody>';
            $html .= '</table>';
        }
        
        // Labor Section
        if (!empty($labor)) {
            $html .= '<h2><i class="fas fa-hard-hat"></i> ΗΜΕΡΟΜΙΣΘΙΑ (ΣΥΓΚΕΝΤΡΩΤΙΚΑ)</h2>';
            $html .= '<table>';
            $html .= '<thead nobr="true">';
            
            // Table headers
            if ($hideLaborPrices) {
                $html .= '<tr nobr="true"><th style="width: 60%;">ΤΕΧΝΙΚΟΣ</th><th class="text-center" style="width: 40%;">ΩΡΕΣ</th></tr>';
            } else {
                $html .= '<tr nobr="true"><th style="width: 35%;">ΤΕΧΝΙΚΟΣ</th><th class="text-center" style="width: 20%;">ΩΡΕΣ</th><th class="text-right" style="width: 22%;">ΩΡΟΜΙΣΘΙΟ</th><th class="text-right" style="width: 23%;">ΣΥΝΟΛΟ</th></tr>';
            }
            
            $html .= '</thead>';
            $html .= '<tbody>';
            
            foreach ($labor as $worker) {
                $html .= '<tr nobr="true">';
                
                if ($hideLaborPrices) {
                    $html .= '<td style="width: 60%;">' . htmlspecialchars($worker['worker_name']) . '</td>';
                    $html .= '<td class="text-center" style="width: 40%;">' . number_format($worker['total_hours'], 2, ',', '.') . 'h</td>';
                } else {
                    $html .= '<td style="width: 35%;">' . htmlspecialchars($worker['worker_name']) . '</td>';
                    $html .= '<td class="text-center" style="width: 20%;">' . number_format($worker['total_hours'], 2, ',', '.') . 'h</td>';
                    $html .= '<td class="text-right" style="width: 22%;">' . formatCurrencyWithVAT($worker['hourly_rate']) . '/h</td>';
                    $html .= '<td class="text-right" style="width: 23%;"><strong>' . formatCurrencyWithVAT($worker['total_cost']) . '</strong></td>';
                }
                
                $html .= '</tr>';
            }
            
            $html .= '</tbody>';
            $html .= '</table>';
        }
        
        // Summary Cards — wrapped in nobr so they never split across pages
        $html .= '<div nobr="true">';
        $html .= '<h2 style="margin-top: 100px; margin-bottom: 15px;">ΣΥΓΚΕΝΤΡΩΤΙΚΑ ΣΤΟΙΧΕΙΑ</h2>';
        $html .= '<div style="border-top: 2px solid #3498db; margin-bottom: 20px;"></div>';

        $showLaborCard     = !empty($labor);
        $showMaterialsCard = !empty($materials);
        // Grand Total: only when BOTH materials and labor are present and at least one has prices
        $showTotalCard = $showLaborCard && $showMaterialsCard && !($hideLaborPrices && $hideMaterialsPrices);

        $visibleCards = (int)$showMaterialsCard + (int)$showLaborCard + (int)$showTotalCard;

        // Only emit the summary table when there's at least one card to show. An empty
        // <tr> (zero <td> cells) makes TCPDF's HTML table renderer fail — it assumes every
        // row has at least one cell and throws a cascade of undefined array key/variable
        // warnings while computing cell positions, which corrupts output enough that the
        // final PDF send fails ("Some data has already been output"). This is reachable
        // whenever materials AND labor are both empty at once — e.g. a date range that
        // excludes every currently-selected task.
        if ($visibleCards > 0) {
            $colWidth = $visibleCards >= 3 ? '33.33%' : ($visibleCards === 2 ? '50%' : '100%');

            $html .= '<table style="margin-bottom: 20px; border: none;">';
            $html .= '<tr>';

            // Materials Card
            if ($showMaterialsCard) {
                $html .= '<td style="width: ' . $colWidth . '; border: none; padding: 5px;">';
                $html .= '<table style="width: 100%; background-color: #3498db; margin: 0; height: 80px;">';
                $html .= '<tr><td style="border: none; padding: 12px; text-align: center; vertical-align: middle;">';
                $html .= '<div style="font-size: 10px; color: white; opacity: 0.9;">ΣΥΝΟΛΟ ΥΛΙΚΩΝ</div>';
                if ($hideMaterialsPrices) {
                    $html .= '<div style="font-size: 24px; font-weight: bold; color: white; margin-top: 5px;">' . $totals['total_materials'] . '</div>';
                    $html .= '<div style="font-size: 9px; color: white; opacity: 0.8; margin-top: 3px;">είδη</div>';
                } else {
                    $html .= '<div style="font-size: 18px; font-weight: bold; color: white; margin-top: 5px;">' . number_format($totals['materials_cost'], 2, ',', '.') . ' ' . $currencySymbol . '</div>';
                    $html .= '<div style="font-size: 8px; color: white; opacity: 0.8; margin-top: 3px;">(χωρίς ΦΠΑ)</div>';
                    $html .= '<div style="font-size: 8px; color: white; opacity: 0.7; margin-top: 2px;">' . $totals['total_materials'] . ' είδη</div>';
                }
                $html .= '</td></tr>';
                $html .= '</table>';
                $html .= '</td>';
            }

            // Labor Card — only when labor data exists
            if ($showLaborCard) {
                $html .= '<td style="width: ' . $colWidth . '; border: none; padding: 5px;">';
                $html .= '<table style="width: 100%; background-color: #9b59b6; margin: 0; height: 80px;">';
                $html .= '<tr><td style="border: none; padding: 12px; text-align: center; vertical-align: middle;">';
                $html .= '<div style="font-size: 10px; color: white; opacity: 0.9;">ΣΥΝΟΛΟ ΕΡΓΑΣΙΑΣ</div>';
                if ($hideLaborPrices) {
                    $html .= '<div style="font-size: 20px; font-weight: bold; color: white; margin-top: 5px;">' . number_format($totals['total_hours'], 2, ',', '.') . ' ώρες</div>';
                    $html .= '<div style="font-size: 9px; color: white; opacity: 0.8; margin-top: 3px;">' . $this->formatDays($totals['total_days']) . ' ημερομίσθια | ' . $totals['total_workers'] . ' τεχνικοί</div>';
                } else {
                    $html .= '<div style="font-size: 18px; font-weight: bold; color: white; margin-top: 5px;">' . number_format($totals['labor_cost'], 2, ',', '.') . ' ' . $currencySymbol . '</div>';
                    $html .= '<div style="font-size: 8px; color: white; opacity: 0.8; margin-top: 3px;">(χωρίς ΦΠΑ)</div>';
                    $html .= '<div style="font-size: 8px; color: white; opacity: 0.7; margin-top: 2px;">' . $totals['total_workers'] . ' τεχνικοί | ' . $this->formatDays($totals['total_days']) . ' ημερομίσθια | ' . number_format($totals['total_hours'], 2, ',', '.') . ' ώρες</div>';
                }
                $html .= '</td></tr>';
                $html .= '</table>';
                $html .= '</td>';
            }

            // Grand Total Card
            if ($showTotalCard) {
                $html .= '<td style="width: ' . $colWidth . '; border: none; padding: 5px;">';
                $html .= '<table style="width: 100%; background-color: #e74c3c; margin: 0; height: 80px;">';
                $html .= '<tr><td style="border: none; padding: 12px; text-align: center; vertical-align: middle;">';
                $html .= '<div style="font-size: 10px; color: white; opacity: 0.9;">ΓΕΝΙΚΟ ΣΥΝΟΛΟ</div>';
                $html .= '<div style="font-size: 18px; font-weight: bold; color: white; margin-top: 5px;">' . number_format($totals['total_cost'], 2, ',', '.') . ' ' . $currencySymbol . '</div>';
                $html .= '<div style="font-size: 8px; color: white; opacity: 0.8; margin-top: 3px;">(χωρίς ΦΠΑ)</div>';
                $html .= '</td></tr>';
                $html .= '</table>';
                $html .= '</td>';
            }

            $html .= '</tr>';
            $html .= '</table>';
        }
        $html .= '</div>'; // end nobr summary cards

        // Project Total card — shown only when manually entered
        if ($projectTotal !== null && $projectTotal > 0) {
            $vatAmount   = $projectTotal * 0.24;
            $totalWithVat = $projectTotal + $vatAmount;
            $html .= '<div nobr="true" style="margin-top: 20px;">';
            $html .= '<table style="width: 100%; border: none;">';
            $html .= '<tr>';
            $html .= '<td style="width: 100%; border: none; padding: 5px;">';
            $html .= '<table style="width: 100%; background-color: #e74c3c; margin: 0;">';
            $html .= '<tr><td style="border: none; padding: 14px 12px; text-align: center; vertical-align: middle;">';
            $html .= '<div style="font-size: 10px; color: white; opacity: 0.9; margin-bottom: 4px;">ΣΥΝΟΛΟ ΕΡΓΟΥ</div>';
            $html .= '<div style="font-size: 22px; font-weight: bold; color: white;">' . number_format($projectTotal, 2, ',', '.') . ' ' . $currencySymbol . '</div>';
            $html .= '<div style="font-size: 8px; color: white; opacity: 0.8; margin-top: 3px;">(χωρίς ΦΠΑ)</div>';
            $html .= '<div style="font-size: 9px; color: white; opacity: 0.9; margin-top: 4px;">Με ΦΠΑ 24%: ' . number_format($totalWithVat, 2, ',', '.') . ' ' . $currencySymbol . '</div>';
            $html .= '</td></tr>';
            $html .= '</table>';
            $html .= '</td>';
            $html .= '</tr>';
            $html .= '</table>';
            $html .= '</div>';
        }

        if (!empty($reportNotes)) {
            $html .= '<h2 style="margin-top: 40px; margin-bottom: 15px;">ΠΑΡΑΤΗΡΗΣΕΙΣ</h2>';
            $html .= '<div style="border-top: 2px solid #3498db; margin-bottom: 20px;"></div>';
            $html .= '<div style="background-color: #f8f9fa; padding: 15px; font-size: 11px; line-height: 1.6;">';
            $html .= nl2br(htmlspecialchars($reportNotes));
            $html .= '</div>';
        }
        
        return $html;
    }
    
    /**
     * Format the left-column date cell (date + Greek weekday) for task tables.
     */
    private function formatTaskDateCell(array $task): string {
        if (($task['task_type'] ?? 'single_day') === 'date_range' && !empty($task['date_from']) && !empty($task['date_to'])) {
            $fromTs = strtotime($task['date_from']);
            $toTs = strtotime($task['date_to']);
            $fromDay = $fromTs !== false ? getGreekWeekday($fromTs) : '';
            $toDay = $toTs !== false ? getGreekWeekday($toTs) : '';
            return date('d/m/Y', $fromTs)
                . ($fromDay !== '' ? '<br><span style="font-size:8.5px; color:#7f8c8d;">' . $fromDay . '</span>' : '')
                . '<br><span style="font-size:8.5px; color:#7f8c8d;">έως ' . date('d/m/Y', $toTs)
                . ($toDay !== '' ? '<br>' . $toDay : '') . '</span>';
        }

        $rawDate = $task['display_date'] ?? ($task['task_date'] ?? ($task['date_from'] ?? ''));
        $ts = $rawDate !== '' ? strtotime($rawDate) : false;
        if ($ts === false) {
            return '-';
        }
        $dayName = getGreekWeekday($ts);
        return date('d/m/Y', $ts)
            . ($dayName !== '' ? '<br><span style="font-size:8.5px; color:#7f8c8d;">' . $dayName . '</span>' : '');
    }

    /**
     * Normalize an incoming date string (Y-m-d or d/m/Y) to Y-m-d.
     */
    private function normalizeDateInput($value): ?string {
        $value = trim((string)($value ?? ''));
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $dt = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($dt !== false && $dt->format($format) === $value) {
                return $dt->format('Y-m-d');
            }
        }
        return null;
    }

    /**
     * Format a Y-m-d date for the exported PDF filename (e.g. 5_12_2026).
     */
    private function formatFilenameDate(string $ymdDate): string {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $ymdDate);
        return $dt !== false ? $dt->format('j_n_Y') : str_replace('-', '_', $ymdDate);
    }

    /**
     * Build the exported PDF filename:
     * Αναφορά_Έργου_<Όνομα_Έργου>_<Επιλεγμένες_Ημερομηνίες>.pdf
     */
    private function buildReportFilename($reportName, $fromDate, $toDate, array $tasks = []): string {
        $filenameBase = trim((string)($reportName ?? ''));
        $filenameBase = preg_replace('/[^\p{L}\p{N}\s_]/u', '', $filenameBase);
        $filenameBase = preg_replace('/[\s_]+/u', '_', $filenameBase);
        $filenameBase = trim((string)$filenameBase, '_');
        if ($filenameBase === '') {
            $filenameBase = 'Έργο';
        }

        if ($fromDate && $toDate) {
            $fromPart = $this->formatFilenameDate($fromDate);
            $toPart = $this->formatFilenameDate($toDate);
            $datePart = $fromPart === $toPart ? $fromPart : ($fromPart . '_έως_' . $toPart);
        } elseif ($fromDate) {
            $datePart = 'Από_' . $this->formatFilenameDate($fromDate);
        } elseif ($toDate) {
            $datePart = 'Έως_' . $this->formatFilenameDate($toDate);
        } else {
            $taskDates = [];
            foreach ($tasks as $task) {
                if (($task['task_type'] ?? 'single_day') === 'date_range') {
                    $dFrom = $this->normalizeDateInput($task['date_from'] ?? null);
                    $dTo = $this->normalizeDateInput($task['date_to'] ?? null);
                    if ($dFrom !== null) {
                        $taskDates[] = $dFrom;
                    }
                    if ($dTo !== null) {
                        $taskDates[] = $dTo;
                    }
                } else {
                    $d = $this->normalizeDateInput($task['task_date'] ?? ($task['date_from'] ?? null));
                    if ($d !== null) {
                        $taskDates[] = $d;
                    }
                }
            }

            if (!empty($taskDates)) {
                sort($taskDates);
                $minDate = $this->formatFilenameDate($taskDates[0]);
                $maxDate = $this->formatFilenameDate($taskDates[count($taskDates) - 1]);
                $datePart = $minDate === $maxDate ? $minDate : ($minDate . '_έως_' . $maxDate);
            } else {
                $datePart = 'Όλες_οι_Ημερομηνίες';
            }
        }

        return 'Αναφορά_Έργου_' . $filenameBase . '_' . $datePart . '.pdf';
    }
}
