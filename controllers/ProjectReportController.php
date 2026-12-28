<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
require_once __DIR__ . '/../helpers/greek_weekday.php';
require_once __DIR__ . '/../classes/ProjectReportPdf.php';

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
            LEFT JOIN task_labor tl ON tl.task_id = pt.id AND tl.deleted_at IS NULL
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
        } elseif ($fromDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date >= ?)
                OR (pt.task_type = 'date_range' AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $fromDate;
        } elseif ($toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date <= ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ?)
            )";
            $params[] = $toDate;
            $params[] = $toDate;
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
        } elseif ($fromDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date >= ?)
                OR (pt.task_type = 'date_range' AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $fromDate;
        } elseif ($toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date <= ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ?)
            )";
            $params[] = $toDate;
            $params[] = $toDate;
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
            WHERE pt.project_id = ? AND pt.deleted_at IS NULL AND tl.deleted_at IS NULL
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
        } elseif ($fromDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date >= ?)
                OR (pt.task_type = 'date_range' AND pt.date_to >= ?)
            )";
            $params[] = $fromDate;
            $params[] = $fromDate;
        } elseif ($toDate) {
            $sql .= " AND (
                (pt.task_type = 'single_day' AND pt.task_date <= ?)
                OR (pt.task_type = 'date_range' AND pt.date_from <= ?)
            )";
            $params[] = $toDate;
            $params[] = $toDate;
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

        $techByTask = (!$showTasks && $showTechnicianNames && !empty($labor))
            ? $this->getTaskTechnicians(array_column($tasks, 'id'))
            : [];
        $vat = _getVatSettingsCached();
        $pricesIncludeVat = !empty($vat['prices_include_vat']);

        $pdf = ProjectReportPdf::build(compact(
            'settings', 'customer', 'reportName', 'fromDate', 'toDate', 'tasks', 'techByTask',
            'materials', 'labor', 'totals', 'hideLaborPrices', 'hideMaterialsPrices',
            'reportNotes', 'showTasks', 'showTechnicianNames', 'projectTotal', 'pricesIncludeVat'
        ));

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
