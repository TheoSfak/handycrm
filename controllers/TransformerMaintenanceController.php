<?php
/**
 * TransformerMaintenanceController
 * Handles transformer maintenance operations
 */

require_once 'classes/BaseController.php';
require_once __DIR__ . '/../classes/AuthMiddleware.php';
require_once 'models/TransformerMaintenance.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// Load TCPDF library before using it
if (!class_exists('TCPDF')) {
    require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
}

/**
 * Custom TCPDF class with company footer
 */
class CustomMaintenancePDF extends TCPDF {
    public static $footerText = '';
    public function Footer() {
        // Position at 15 mm from bottom
        $this->SetY(-15);
        // Set font
        $this->SetFont('freesans', '', 8);
        
        // Company info
        $footerText = self::$footerText;
        
        // Background color for footer
        $this->SetFillColor(240, 240, 240);
        $this->Rect(0, $this->GetY(), $this->getPageWidth(), 15, 'F');
        
        // Line above footer
        $this->SetLineWidth(0.5);
        $this->SetDrawColor(0, 102, 204);
        $this->Line(10, $this->GetY(), $this->getPageWidth() - 10, $this->GetY());
        
        $this->SetY(-12);
        $this->SetTextColor(60, 60, 60);
        
        // Company details
        $this->Cell(0, 5, $footerText, 0, 1, 'C');
        
        // Page number
        $this->SetY(-8);
        $this->SetFont('freesans', 'I', 7);
        $this->Cell(0, 3, 'Σελίδα ' . $this->getAliasNumPage() . ' από ' . $this->getAliasNbPages(), 0, 0, 'C');
    }
}

class TransformerMaintenanceController extends BaseController {
    private $maintenanceModel;
    
    public function __construct() {
        parent::__construct();
        
        // Check if user has access to maintenance functions
        if (!$this->hasMaintenanceAccess()) {
            $_SESSION['error'] = 'Δεν έχετε πρόσβαση σε αυτή τη λειτουργία.';
            header('Location: ' . BASE_URL . '/dashboard');
            exit;
        }
        
        $this->maintenanceModel = new TransformerMaintenance();
    }
    
    /**
     * Check if user has access to maintenance functions
     * Uses permission-based access control
     */
    private function hasMaintenanceAccess() {
        // Admin always has access
        if ($this->isAdmin()) {
            return true;
        }
        
        // Check if user has transformer_maintenance.view permission
        return can('transformer_maintenance.view');
    }
    
    /**
     * List all maintenances
     */
    public function index() {
        // Check permission for viewing transformer maintenances
        if (!$this->isAdmin() && !can('transformer_maintenance.view')) {
            $this->redirect('/dashboard?error=unauthorized');
        }
        
        // Get filters from GET
        $search = $_GET['search'] ?? null;
        $dateFrom = $_GET['date_from'] ?? null;
        $dateTo = $_GET['date_to'] ?? null;
        $isInvoiced = isset($_GET['is_invoiced']) && $_GET['is_invoiced'] !== '' ? $_GET['is_invoiced'] : null;
        $reportSent = isset($_GET['report_sent']) && $_GET['report_sent'] !== '' ? $_GET['report_sent'] : null;
        $upcoming = isset($_GET['upcoming']) && $_GET['upcoming'] !== '' ? $_GET['upcoming'] : null;
        $page = $_GET['page'] ?? 1;
        $perPage = 20;
        
        // Get maintenances
        $maintenances = $this->maintenanceModel->getAll($page, $perPage, $search, $dateFrom, $dateTo, $isInvoiced, $reportSent, $upcoming);
        $totalCount = $this->maintenanceModel->getTotalCount($search, $dateFrom, $dateTo, $isInvoiced, $reportSent, $upcoming);
        $totalPages = ceil($totalCount / $perPage);
        
        $maintenanceCustomers = $this->isAdmin() ? $this->maintenanceModel->getMaintenanceCustomers() : [];

        $this->view('maintenances/index', [
            'maintenances' => $maintenances,
            'search' => $search,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'isInvoiced' => $isInvoiced,
            'reportSent' => $reportSent,
            'upcoming' => $upcoming,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalCount' => $totalCount,
            'maintenanceCustomers' => $maintenanceCustomers,
            'isAdmin' => $this->isAdmin()
        ]);
    }
    
    /**
     * Show create form
     */
    public function create() {
        // Get ALL active users (not just technicians)
        $userModel = new User();
        $users = $userModel->getAllActive();
        
        $maintenanceCustomers = $this->maintenanceModel->getMaintenanceCustomers();
        
        $prefill = null;
        if (!empty($_GET['renew_id'])) {
            $renewId = (int)$_GET['renew_id'];
            $prefill = $this->maintenanceModel->find($renewId);
            if ($prefill) {
                $prefill['is_renewal'] = true;
                $prefill['previous_id'] = $renewId;
            }
        }
        
        $this->view('maintenances/create', [
            'users' => $users,
            'maintenanceCustomers' => $maintenanceCustomers,
            'prefill' => $prefill
        ]);
    }
    
    /**
     * Store new maintenance
     */
    public function store() {

        // Detect silent failure when POST data exceeds post_max_size
        // PHP empties $_POST and $_FILES without any error in this case
        if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
            $maxPost = $this->parseSize(ini_get('post_max_size'));
            if ((int)$_SERVER['CONTENT_LENGTH'] > $maxPost) {
                $limitMB = round($maxPost / 1024 / 1024);
                $_SESSION['error'] = 'Τα αρχεία που επιλέξατε είναι πολύ μεγάλα. Το συνολικό μέγεθος δεν μπορεί να ξεπεράσει τα ' . $limitMB . ' MB. Παρακαλώ μειώστε τον αριθμό ή το μέγεθος των φωτογραφιών.';
                header('Location: ' . BASE_URL . '/maintenances/create');
                exit;
            }
        }

        // Validate required fields
        $required = [
            'customer_name' => 'Όνομα Πελάτη',
            'maintenance_date' => 'Ημερομηνία Συντήρησης'
        ];
        
        $errors = [];
        foreach ($required as $field => $label) {
            if (empty($_POST[$field])) {
                $errors[] = "Το πεδίο '{$label}' είναι υποχρεωτικό";
            }
        }
        
        // Validate transformers data
        if (empty($_POST['transformers']) || !is_array($_POST['transformers'])) {
            $errors[] = "Πρέπει να προσθέσετε τουλάχιστον έναν μετασχηματιστή";
        } else {
            foreach ($_POST['transformers'] as $index => $transformer) {
                if (empty($transformer['power'])) {
                    $errors[] = "Μετασχηματιστής #{$index}: Η ισχύς είναι υποχρεωτική";
                }
                if (empty($transformer['insulation'])) {
                    $errors[] = "Μετασχηματιστής #{$index}: Οι μετρήσεις μόνωσης είναι υποχρεωτικές";
                }
                if (empty($transformer['coil_resistance'])) {
                    $errors[] = "Μετασχηματιστής #{$index}: Οι μετρήσεις αντίστασης πηνίων είναι υποχρεωτικές";
                }
                if (empty($transformer['grounding'])) {
                    $errors[] = "Μετασχηματιστής #{$index}: Η μέτρηση γείωσης είναι υποχρεωτική";
                }
            }
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            header('Location: ' . BASE_URL . '/maintenances/create');
            exit;
        }
        
        // Prepare transformers data as JSON with new fields
        $transformersData = [];
        foreach ($_POST['transformers'] as $index => $transformer) {
            // Handle photo uploads for this specific transformer
            $transformerPhotos = [];
            if (!empty($_FILES['transformer_photos']['name'][$index])) {
                $transformerPhotos = $this->handleTransformerPhotoUploads($_FILES['transformer_photos'], $index);
            }
            
            $transformersData[] = [
                'power' => $transformer['power'],
                'type' => $transformer['type'] ?? 'oil',
                'insulation' => $transformer['insulation'],
                'coil_resistance' => $transformer['coil_resistance'],
                'grounding' => $transformer['grounding'],
                'oil_v1' => $transformer['oil_v1'] ?? null,
                'oil_v2' => $transformer['oil_v2'] ?? null,
                'oil_v3' => $transformer['oil_v3'] ?? null,
                'oil_v4' => $transformer['oil_v4'] ?? null,
                'oil_v5' => $transformer['oil_v5'] ?? null,
                'materials' => $transformer['materials'] ?? null,
                'observations' => $transformer['observations'] ?? null,
                'photos' => $transformerPhotos
            ];
        }
        
        $firstTransformer = $transformersData[0];
        
        // Prepare data
        $data = [
            'customer_name' => $_POST['customer_name'],
            'address' => $_POST['address'] ?? null,
            'phone' => $_POST['phone'] ?? null,
            'other_details' => $_POST['other_details'] ?? null,
            'maintenance_date' => $_POST['maintenance_date'],
            // Legacy fields (first transformer for backward compatibility)
            'transformer_power' => $firstTransformer['power'],
            'transformer_type' => $firstTransformer['type'],
            'insulation_measurements' => $firstTransformer['insulation'],
            'coil_resistance_measurements' => $firstTransformer['coil_resistance'],
            'grounding_measurement' => $firstTransformer['grounding'],
            'oil_breakdown_v1' => $firstTransformer['oil_v1'],
            'oil_breakdown_v2' => $firstTransformer['oil_v2'],
            'oil_breakdown_v3' => $firstTransformer['oil_v3'],
            'oil_breakdown_v4' => $firstTransformer['oil_v4'],
            'oil_breakdown_v5' => $firstTransformer['oil_v5'],
            'observations' => $firstTransformer['observations'] ?? null,
            'photos' => $firstTransformer['photos'] ?? [],
            // New JSON field for all transformers with new fields
            'transformers_data' => json_encode($transformersData),
            'created_by' => $_POST['created_by'] ?? $_SESSION['user_id'],
            // Additional technicians (optional)
            'additional_technicians' => !empty($_POST['additional_technicians']) ? $_POST['additional_technicians'] : [],
            'previous_id' => !empty($_POST['previous_id']) ? (int)$_POST['previous_id'] : null
        ];
        
        if ($this->maintenanceModel->create($data)) {
            $_SESSION['success'] = 'Η συντήρηση δημιουργήθηκε επιτυχώς και συνδέθηκε με το ιστορικό του πελάτη.';
            header('Location: ' . BASE_URL . '/maintenances');
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά τη δημιουργία της συντήρησης';
            header('Location: ' . BASE_URL . '/maintenances/create');
        }
        exit;
    }
    
    /**
     * Show maintenance details
     */
    public function show($id) {

        
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        // Parse photos from JSON
        if (!empty($maintenance['photos'])) {
            $maintenance['photos'] = json_decode($maintenance['photos'], true);
        } else {
            $maintenance['photos'] = [];
        }
        
        $history = $this->maintenanceModel->getMaintenanceHistory($id);
        $maintenanceCustomers = $this->isAdmin() ? $this->maintenanceModel->getMaintenanceCustomers() : [];

        $this->view('maintenances/view', [
            'maintenance' => $maintenance,
            'history' => $history,
            'maintenanceCustomers' => $maintenanceCustomers,
            'isAdmin' => $this->isAdmin()
        ]);
    }
    
    /**
     * Show edit form
     */
    public function edit($id) {

        
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        // Parse photos from JSON
        if (!empty($maintenance['photos'])) {
            $maintenance['photos'] = json_decode($maintenance['photos'], true);
        } else {
            $maintenance['photos'] = [];
        }
        
        // Get all technicians for the dropdown
        $userModel = new User();
        $users = $userModel->getAllActive();
        
        $maintenanceCustomers = $this->maintenanceModel->getMaintenanceCustomers();

        $this->view('maintenances/edit', [
            'maintenance' => $maintenance,
            'users' => $users,
            'maintenanceCustomers' => $maintenanceCustomers
        ]);
    }
    
    /**
     * Update maintenance
     */
    public function update($id) {

        // Detect silent failure when POST data exceeds post_max_size
        if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
            $maxPost = $this->parseSize(ini_get('post_max_size'));
            if ((int)$_SERVER['CONTENT_LENGTH'] > $maxPost) {
                $limitMB = round($maxPost / 1024 / 1024);
                $_SESSION['error'] = 'Τα αρχεία που επιλέξατε είναι πολύ μεγάλα. Το συνολικό μέγεθος δεν μπορεί να ξεπεράσει τα ' . $limitMB . ' MB. Παρακαλώ μειώστε τον αριθμό ή το μέγεθος των φωτογραφιών.';
                header('Location: ' . BASE_URL . '/maintenances/edit/' . (int)$id);
                exit;
            }
        }

        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        // Validate required fields
        $required = [
            'customer_name' => 'Όνομα Πελάτη',
            'maintenance_date' => 'Ημερομηνία Συντήρησης'
        ];
        
        $errors = [];
        foreach ($required as $field => $label) {
            if (empty($_POST[$field])) {
                $errors[] = "Το πεδίο '{$label}' είναι υποχρεωτικό";
            }
        }
        
        // Validate transformers data
        if (empty($_POST['transformers']) || !is_array($_POST['transformers'])) {
            $errors[] = "Πρέπει να προσθέσετε τουλάχιστον έναν μετασχηματιστή";
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            header("Location: " . BASE_URL . "/maintenances/edit/{$id}");
            exit;
        }
        
        // Get existing transformers data
        $existingTransformersData = [];
        if (!empty($maintenance['transformers_data'])) {
            $existingTransformersData = json_decode($maintenance['transformers_data'], true);
            if (!is_array($existingTransformersData)) {
                $existingTransformersData = [];
            }
        }
        
        // Prepare transformers data as JSON with photo uploads
        $transformersData = [];
        $transformerDbIndex = 0; // Database uses 0-based index
        foreach ($_POST['transformers'] as $formIndex => $transformer) {
            // Get existing photos for this transformer (using DB index, not form index)
            $existingPhotos = [];
            if (isset($existingTransformersData[$transformerDbIndex]['photos']) && is_array($existingTransformersData[$transformerDbIndex]['photos'])) {
                $existingPhotos = $existingTransformersData[$transformerDbIndex]['photos'];
            }
            
            // Handle photo uploads for this specific transformer
            $transformerPhotos = $existingPhotos;
            
            // Check if files were uploaded for this transformer (form uses formIndex for file input names)
            $hasFiles = false;
            if (isset($_FILES['transformer_photos']['name'][$formIndex])) {
                if (is_array($_FILES['transformer_photos']['name'][$formIndex])) {
                    // Multiple files - check if any are not empty
                    foreach ($_FILES['transformer_photos']['name'][$formIndex] as $fileName) {
                        if (!empty($fileName)) {
                            $hasFiles = true;
                            break;
                        }
                    }
                } else {
                    // Single file
                    $hasFiles = !empty($_FILES['transformer_photos']['name'][$formIndex]);
                }
            }
            
            if ($hasFiles) {
                $newPhotos = $this->handleTransformerPhotoUploads($_FILES['transformer_photos'], $formIndex);
                $transformerPhotos = array_merge($existingPhotos, $newPhotos);
            }
            
            $transformersData[] = [
                'power' => $transformer['power'],
                'type' => $transformer['type'] ?? 'oil',
                'insulation' => $transformer['insulation'],
                'coil_resistance' => $transformer['coil_resistance'],
                'grounding' => $transformer['grounding'],
                'oil_v1' => $transformer['oil_v1'] ?? null,
                'oil_v2' => $transformer['oil_v2'] ?? null,
                'oil_v3' => $transformer['oil_v3'] ?? null,
                'oil_v4' => $transformer['oil_v4'] ?? null,
                'oil_v5' => $transformer['oil_v5'] ?? null,
                'materials' => $transformer['materials'] ?? null,
                'observations' => $transformer['observations'] ?? null,
                'photos' => $transformerPhotos
            ];
            
            $transformerDbIndex++; // Increment for next iteration
        }
        $firstTransformer = $transformersData[0];
        
        // Prepare data
        $data = [
            'customer_name' => $_POST['customer_name'],
            'address' => $_POST['address'] ?? null,
            'phone' => $_POST['phone'] ?? null,
            'other_details' => $_POST['other_details'] ?? null,
            'maintenance_date' => $_POST['maintenance_date'],
            'transformer_power' => $firstTransformer['power'],
            'transformer_type' => $firstTransformer['type'],
            'insulation_measurements' => $firstTransformer['insulation'],
            'coil_resistance_measurements' => $firstTransformer['coil_resistance'],
            'grounding_measurement' => $firstTransformer['grounding'],
            'oil_breakdown_v1' => $firstTransformer['oil_v1'],
            'oil_breakdown_v2' => $firstTransformer['oil_v2'],
            'oil_breakdown_v3' => $firstTransformer['oil_v3'],
            'oil_breakdown_v4' => $firstTransformer['oil_v4'],
            'oil_breakdown_v5' => $firstTransformer['oil_v5'],
            'observations' => $firstTransformer['observations'] ?? null,
            'photos' => $firstTransformer['photos'] ?? [],
            'transformers_data' => json_encode($transformersData),
            'created_by' => $_POST['created_by'] ?? $maintenance['created_by'],
            'additional_technicians' => !empty($_POST['additional_technicians']) ? $_POST['additional_technicians'] : []
        ];
        
        if ($this->maintenanceModel->update($id, $data)) {
            $_SESSION['success'] = 'Η συντήρηση ενημερώθηκε επιτυχώς';
            header("Location: " . BASE_URL . "/maintenances/view/{$id}");
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά την ενημέρωση της συντήρησης';
            header("Location: " . BASE_URL . "/maintenances/edit/{$id}");
        }
        exit;
    }
    
    /**
     * Delete maintenance (System Admin only)
     */
    public function delete($id) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('TransformerMaintenanceController::delete - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        // STRICTLY SYSTEM ADMIN ONLY
        if (!$this->isAdmin()) {
            $_SESSION['error'] = 'Δεν έχετε δικαίωμα διαγραφής συντήρησης. Η ενέργεια επιτρέπεται αποκλειστικά στον γενικό διαχειριστή συστήματος.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        // Get maintenance info for logging & rechaining
        $maintenance = $this->maintenanceModel->find($id);
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        $customerName = $maintenance['customer_name'] ?? '';

        // Soft delete the maintenance
        $userId = $_SESSION['user_id'];
        $db = new Database();
        $conn = $db->connect();
        
        $sql = "UPDATE transformer_maintenances SET deleted_at = ?, deleted_by = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $success = $stmt->execute([date('Y-m-d H:i:s'), $userId, $id]);
        
        if ($success) {
            // Re-chain remaining customer maintenances so chronological history stays consistent
            if (!empty($customerName)) {
                $this->maintenanceModel->rechainCustomerMaintenances($customerName);
            }
            $_SESSION['success'] = 'Η συντήρηση διαγράφηκε επιτυχώς και το ιστορικό του εργοστασίου ενημερώθηκε.';
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά τη διαγραφή της συντήρησης';
        }
        
        $redirectTo = $_POST['redirect_to'] ?? '';
        if (!empty($redirectTo) && strpos($redirectTo, BASE_URL) === 0) {
            header('Location: ' . $redirectTo);
        } else {
            header('Location: ' . BASE_URL . '/maintenances');
        }
        exit;
    }

    /**
     * Transfer or detach maintenance from customer history (System Admin only)
     */
    public function transfer($id) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('TransformerMaintenanceController::transfer - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        // STRICTLY SYSTEM ADMIN ONLY
        if (!$this->isAdmin()) {
            $_SESSION['error'] = 'Δεν έχετε δικαίωμα αποδέσμευσης ή μεταφοράς συντήρησης. Η ενέργεια επιτρέπεται αποκλειστικά στον γενικό διαχειριστή συστήματος.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        $id = (int)$id;
        $maintenance = $this->maintenanceModel->find($id);
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        $actionType = $_POST['transfer_type'] ?? '';
        $targetCustomer = '';

        if ($actionType === 'standalone') {
            $targetCustomer = trim($_POST['new_customer_name'] ?? '');
            if (empty($targetCustomer)) {
                $_SESSION['error'] = 'Παρακαλώ συμπληρώστε το νέο / σωστό όνομα του εργοστασίου για την αποδέσμευση.';
                $this->redirect('/maintenances/view/' . $id);
                return;
            }
        } elseif ($actionType === 'transfer_existing') {
            $targetCustomer = trim($_POST['target_customer_name'] ?? '');
            if (empty($targetCustomer)) {
                $_SESSION['error'] = 'Παρακαλώ επιλέξτε την εταιρεία στην οποία θα μεταφερθεί η συντήρηση.';
                $this->redirect('/maintenances/view/' . $id);
                return;
            }
            if (mb_strtolower($targetCustomer) === mb_strtolower(trim($maintenance['customer_name'] ?? ''))) {
                $_SESSION['error'] = 'Η συντήρηση ανήκει ήδη σε αυτή την εταιρεία.';
                $this->redirect('/maintenances/view/' . $id);
                return;
            }
        } else {
            $_SESSION['error'] = 'Μη έγκυρη ενέργεια αποδέσμευσης / μεταφοράς.';
            $this->redirect('/maintenances/view/' . $id);
            return;
        }

        $result = $this->maintenanceModel->transferMaintenance($id, $actionType, $targetCustomer);
        if ($result) {
            if ($actionType === 'standalone') {
                $_SESSION['success'] = "Η συντήρηση αποδεσμεύτηκε επιτυχώς και εμφανίζεται ως ξεχωριστή συντήρηση για το εργοστάσιο '{$targetCustomer}'.";
            } else {
                $_SESSION['success'] = "Η συντήρηση μεταφέρθηκε επιτυχώς στο ιστορικό της εταιρείας '{$targetCustomer}'.";
            }
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά την αποδέσμευση / μεταφορά της συντήρησης.';
        }

        $redirectTo = $_POST['redirect_to'] ?? '';
        if (!empty($redirectTo) && strpos($redirectTo, BASE_URL) === 0) {
            header('Location: ' . $redirectTo);
        } else {
            header('Location: ' . BASE_URL . '/maintenances/view/' . $id);
        }
        exit;
    }
    
    /**
     * Handle multiple photo uploads (same as DailyTaskController)
     */
    private function handlePhotoUploads($files) {
        $uploadDir = 'uploads/maintenances/';
        
        // Create directory if it doesn't exist
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $uploadedPhotos = [];
        $fileCount = count($files['name']);
        
        for ($i = 0; $i < $fileCount; $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $tmpName = $files['tmp_name'][$i];
                $name = $files['name'][$i];
                $size = $files['size'][$i];
                
                // Validate file type
                $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
                $fileType = mime_content_type($tmpName);
                
                if (!in_array($fileType, $allowedTypes)) {
                    continue;
                }
                
                // Validate file size (max 10MB for upload, will be resized)
                if ($size > 10 * 1024 * 1024) {
                    continue;
                }
                
                // Generate unique filename
                $extension = pathinfo($name, PATHINFO_EXTENSION);
                $filename = uniqid('maintenance_' . time() . '_') . '.jpg'; // Always save as JPG
                $destination = $uploadDir . $filename;
                
                // Resize and optimize the image
                if ($this->resizeImage($tmpName, $destination, 1920, 1080, 85)) {
                    $uploadedPhotos[] = $destination;
                }
            }
        }
        
        return $uploadedPhotos;
    }
    
    /**
     * Resize and optimize image
     */
    private function resizeImage($sourcePath, $destinationPath, $maxWidth = 1920, $maxHeight = 1080, $quality = 85) {
        require_once __DIR__ . '/../classes/PhotoService.php';
        return PhotoService::resize($sourcePath, $destinationPath, $maxWidth, $maxHeight, $quality, true);
    }
    
    /**
     * Convert PHP ini size string (e.g. "200M") to bytes
     */
    private function parseSize(string $size): int {
        $unit = strtoupper(substr(trim($size), -1));
        $value = (int) $size;
        switch ($unit) {
            case 'G': return $value * 1024 * 1024 * 1024;
            case 'M': return $value * 1024 * 1024;
            case 'K': return $value * 1024;
            default:  return $value;
        }
    }

    /**
     * Handle photo uploads for a specific transformer
     */
    private function handleTransformerPhotoUploads($files, $transformerIndex) {
        $uploadDir = 'uploads/maintenances/';
        
        // Create directory if it doesn't exist
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $uploadedPhotos = [];
        
        // Check if this transformer has photos
        if (!isset($files['name'][$transformerIndex]) || empty($files['name'][$transformerIndex])) {
            return $uploadedPhotos;
        }
        
        $transformerFiles = [
            'name' => $files['name'][$transformerIndex],
            'type' => $files['type'][$transformerIndex],
            'tmp_name' => $files['tmp_name'][$transformerIndex],
            'error' => $files['error'][$transformerIndex],
            'size' => $files['size'][$transformerIndex]
        ];
        
        // If it's an array of files for this transformer
        if (is_array($transformerFiles['name'])) {
            $fileCount = count($transformerFiles['name']);
            
            for ($i = 0; $i < $fileCount; $i++) {
                if ($transformerFiles['error'][$i] === UPLOAD_ERR_OK) {
                    $tmpName = $transformerFiles['tmp_name'][$i];
                    $name = $transformerFiles['name'][$i];
                    $size = $transformerFiles['size'][$i];
                    
                    // Validate file type
                    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
                    $fileType = mime_content_type($tmpName);
                    
                    if (!in_array($fileType, $allowedTypes)) {
                        continue;
                    }
                    
                    // Validate file size (max 10MB for upload, will be resized)
                    if ($size > 10 * 1024 * 1024) {
                        continue;
                    }
                    
                    // Generate unique filename
                    $extension = pathinfo($name, PATHINFO_EXTENSION);
                    $filename = uniqid('transformer_' . $transformerIndex . '_' . time() . '_') . '.jpg'; // Always save as JPG
                    $destination = $uploadDir . $filename;
                    
                    // Resize and optimize the image
                    if ($this->resizeImage($tmpName, $destination, 1920, 1080, 85)) {
                        $uploadedPhotos[] = $destination;
                    }
                }
            }
        }
        
        return $uploadedPhotos;
    }
    
    /**
     * Upload photo
     */
    private function uploadPhoto($file) {
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        
        // Validate file type
        if (!in_array($file['type'], $allowedTypes)) {
            return ['success' => false, 'error' => 'Μη έγκυρος τύπος αρχείου. Επιτρέπονται μόνο εικόνες (JPG, PNG, GIF)'];
        }
        
        // Validate file size
        if ($file['size'] > $maxSize) {
            return ['success' => false, 'error' => 'Το αρχείο είναι πολύ μεγάλο. Μέγιστο μέγεθος: 5MB'];
        }
        
        // Create uploads directory if not exists
        $uploadDir = __DIR__ . '/../uploads/maintenances/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid('maintenance_') . '.' . $extension;
        $filepath = $uploadDir . $filename;
        
        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return ['success' => true, 'path' => 'uploads/maintenances/' . $filename];
        } else {
            return ['success' => false, 'error' => 'Σφάλμα κατά τη μεταφορά του αρχείου'];
        }
    }
    
    /**
     * Export to Excel using template
     */
    public function exportExcel($id) {
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        require_once 'vendor/autoload.php';
        
        // Parse transformers data
        $transformers = [];
        if (!empty($maintenance['transformers_data'])) {
            $transformers = json_decode($maintenance['transformers_data'], true);
        }
        
        // Fallback to legacy single transformer fields
        if (empty($transformers)) {
            $transformers = [[
                'power' => $maintenance['transformer_power'],
                'type' => $maintenance['transformer_type'] ?? 'oil', // Include type for legacy records
                'insulation' => $maintenance['insulation_measurements'],
                'coil_resistance' => $maintenance['coil_resistance_measurements'],
                'grounding' => $maintenance['grounding_measurement'],
                'oil_v1' => $maintenance['oil_breakdown_v1'],
                'oil_v2' => $maintenance['oil_breakdown_v2'],
                'oil_v3' => $maintenance['oil_breakdown_v3'],
                'oil_v4' => $maintenance['oil_breakdown_v4'],
                'oil_v5' => $maintenance['oil_breakdown_v5']
            ]];
        }
        
        $totalTransformers = count($transformers);
        
        // Determine transformer types across all transformers
        $hasDryType = false;
        $hasOilType = false;
        foreach ($transformers as $transformer) {
            $type = $transformer['type'] ?? 'oil';
            if ($type === 'dry') {
                $hasDryType = true;
            } else {
                $hasOilType = true;
            }
        }
        $allDryType = $hasDryType && !$hasOilType;
        $isMixedType = $hasDryType && $hasOilType;
        
        // Select appropriate template:
        // - All dry -> dry templates (keeps exact dry design)
        // - All oil OR mixed (oil + dry) -> oil templates (preserves oil cells for oil units;
        //   dry units are converted to "ΞΗΡΟΥ ΤΥΠΟΥ" individually below)
        if ($allDryType) {
            if ($totalTransformers == 1) {
                $templatePath = __DIR__ . '/../templates/maintenance_dry_template_1.xlsx';
            } elseif ($totalTransformers == 2) {
                $templatePath = __DIR__ . '/../templates/maintenance_dry_template_2.xlsx';
            } else {
                $templatePath = __DIR__ . '/../templates/maintenance_dry_template_3.xlsx';
            }
        } else {
            if ($totalTransformers == 1) {
                $templatePath = __DIR__ . '/../templates/maintenance_template_1.xlsx';
            } elseif ($totalTransformers == 2) {
                $templatePath = __DIR__ . '/../templates/maintenance_template _2.xlsx';
            } else {
                $templatePath = __DIR__ . '/../templates/maintenance_template_3.xlsx';
            }
        }
        
        // Load the selected template
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($templatePath);
        
        // Remove all sheets except the first one
        while ($spreadsheet->getSheetCount() > 1) {
            $spreadsheet->removeSheetByIndex(1);
        }
        
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Συντηρηση MS');
        
        // Fill in the common data (customer info, dates) - same for all transformers
        // Search and replace placeholders in the first 10 rows
        for ($row = 1; $row <= 10; $row++) {
            foreach (range('A', 'K') as $col) {
                $cellValue = $sheet->getCell($col . $row)->getValue();
                if ($cellValue && is_string($cellValue)) {
                    // Replace placeholders with actual data
                    $cellValue = str_replace('"Πεδίο 1"', $maintenance['customer_name'], $cellValue);
                    $cellValue = str_replace('"Πεδίο 2"', $maintenance['address'] ?? '', $cellValue);
                    $cellValue = str_replace('"Πεδίο 3"', $maintenance['phone'] ?? '', $cellValue);
                    $cellValue = str_replace('"Πεδίο 4"', $maintenance['other_details'] ?? '', $cellValue);
                    $cellValue = str_replace('"Πεδίο 5"', date('d/m/Y', strtotime($maintenance['maintenance_date'])), $cellValue);
                    $cellValue = str_replace('"Πεδίο 6"', date('d/m/Y', strtotime($maintenance['next_maintenance_date'])), $cellValue);
                    $sheet->setCellValue($col . $row, $cellValue);
                }
            }
        }
        
        // Also set fixed positions as fallback (if templates don't have placeholders)
        $sheet->setCellValue('D1', $maintenance['customer_name']);
        $sheet->setCellValue('D2', $maintenance['address'] ?? '');
        $sheet->setCellValue('D3', $maintenance['phone'] ?? '');
        $sheet->setCellValue('D4', $maintenance['other_details'] ?? '');
        $sheet->setCellValue('C6', date('d/m/Y', strtotime($maintenance['maintenance_date'])));
        $sheet->setCellValue('H6', date('d/m/Y', strtotime($maintenance['next_maintenance_date'])));
        
        // Clarify oil-only checklist items when a site has both oil and dry transformers
        if ($isMixedType) {
            foreach ([8, 9, 11, 12, 13, 18] as $oilChecklistRow) {
                $currentCheck = trim((string)$sheet->getCell('D' . $oilChecklistRow)->getValue());
                if ($currentCheck !== '') {
                    $sheet->setCellValue('D' . $oilChecklistRow, $currentCheck . ' (Μ/Σ ΕΛΑΙΟΥ)');
                }
            }
        }
        
        // Define the base rows for each transformer in the templates
        // These are the starting rows where each transformer section begins
        $transformerBaseRows = [];
        
        if ($allDryType) {
            // Exact row offsets for maintenance_dry_template_{1,2,3}.xlsx
            if ($totalTransformers == 1) {
                $transformerBaseRows = [39]; // Header row 41
            } elseif ($totalTransformers == 2) {
                $transformerBaseRows = [39, 70]; // Header rows 41, 72
            } elseif ($totalTransformers == 3) {
                $transformerBaseRows = [39, 69, 100]; // Header rows 41, 71, 102
            } else {
                $transformerBaseRows = [39, 69, 100];
                for ($i = 3; $i < $totalTransformers; $i++) {
                    $transformerBaseRows[] = 100 + (31 * ($i - 2));
                }
            }
        } else {
            // Exact row offsets for maintenance_template_{1,2,3}.xlsx (all-oil or mixed)
            if ($totalTransformers == 1) {
                $transformerBaseRows = [39]; // Header row 41
            } elseif ($totalTransformers == 2) {
                $transformerBaseRows = [39, 81]; // Header rows 41, 83
            } elseif ($totalTransformers == 3) {
                $transformerBaseRows = [39, 81, 122]; // Header rows 41, 83, 124
            } else {
                $transformerBaseRows = [39];
                for ($i = 1; $i < $totalTransformers; $i++) {
                    $transformerBaseRows[] = 39 + (41 * $i) + $i;
                }
            }
        }
        
        // Fill data for each transformer
        foreach ($transformers as $index => $transformer) {
            // Get the base row for this transformer
            $baseRow = $transformerBaseRows[$index];
            $type = $transformer['type'] ?? 'oil';
            
            // Πεδίο 7 / XXX: Ισχύς Μ/Σ - replace strictly on this transformer's header row (baseRow + 2)
            // so it never bleeds into the next transformer's header row
            $headerRow = $baseRow + 2;
            $currentValue = $sheet->getCell('A' . $headerRow)->getValue();
            if ($currentValue && is_string($currentValue)) {
                $newHeader = str_replace(['"Πεδίο 7"', 'XXX'], $transformer['power'], $currentValue);
                $sheet->setCellValue('A' . $headerRow, $newHeader);
            }
            
            // Πεδίο 8: Μετρήσεις Μόνωσης
            $insulation = $transformer['insulation'];
            $sheet->setCellValue('D' . ($baseRow + 6), $insulation);
            $sheet->setCellValue('D' . ($baseRow + 7), $insulation);
            $sheet->setCellValue('D' . ($baseRow + 8), $insulation);
            $sheet->setCellValue('B' . ($baseRow + 20), $insulation);
            $sheet->setCellValue('E' . ($baseRow + 20), $insulation);
            $sheet->setCellValue('H' . ($baseRow + 20), $insulation);
            $sheet->setCellValue('B' . ($baseRow + 23), $insulation);
            $sheet->setCellValue('E' . ($baseRow + 23), $insulation);
            $sheet->setCellValue('H' . ($baseRow + 23), $insulation);
            
            // Πεδίο 9: Μετρήσεις Αντίστασης Πηνίων
            $coilResistance = $transformer['coil_resistance'];
            $sheet->setCellValue('B' . ($baseRow + 11), $coilResistance); // VU
            $sheet->setCellValue('E' . ($baseRow + 11), $coilResistance); // UW
            $sheet->setCellValue('H' . ($baseRow + 11), $coilResistance); // WV
            
            // Πεδίο 10: Μέτρηση Γείωσης
            $sheet->setCellValue('B' . ($baseRow + 17), $transformer['grounding']);
            
            // Πεδίο 11-15: Διηλεκτρική Αντοχή Λαδιού (per transformer type)
            $oilRow = $baseRow + 27;
            if ($type === 'dry') {
                // On all-dry templates A:I is already merged with "ΞΗΡΟΥ ΤΥΠΟΥ" - leave it intact.
                // On mixed (oil) templates, convert this specific transformer's oil row to "ΞΗΡΟΥ ΤΥΠΟΥ".
                if (!$allDryType) {
                    foreach (["B{$oilRow}:C{$oilRow}", "D{$oilRow}:E{$oilRow}", "F{$oilRow}:G{$oilRow}", "H{$oilRow}:I{$oilRow}"] as $range) {
                        if (isset($sheet->getMergeCells()[$range])) {
                            $sheet->unmergeCells($range);
                        }
                    }
                    $fullRange = "A{$oilRow}:I{$oilRow}";
                    if (!isset($sheet->getMergeCells()[$fullRange])) {
                        $sheet->mergeCells($fullRange);
                    }
                    $sheet->setCellValue('A' . $oilRow, 'ΞΗΡΟΥ ΤΥΠΟΥ');
                    $sheet->getStyle('A' . $oilRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
            } else {
                $sheet->setCellValue('A' . $oilRow, $transformer['oil_v1'] ?? '');
                $sheet->setCellValue('B' . $oilRow, $transformer['oil_v2'] ?? '');
                $sheet->setCellValue('D' . $oilRow, $transformer['oil_v3'] ?? '');
                $sheet->setCellValue('F' . $oilRow, $transformer['oil_v4'] ?? '');
                $sheet->setCellValue('H' . $oilRow, $transformer['oil_v5'] ?? '');
            }
        }
        
        // Calculate search area based on template type and number of transformers
        if ($allDryType) {
            // Dry type templates positioning
            if ($totalTransformers == 1) {
                $searchStartRow = 75; // After single transformer section
            } elseif ($totalTransformers == 2) {
                $searchStartRow = 105; // After 2nd transformer at row 70 (Πεδίο 16 at row 109)
            } else {
                $searchStartRow = 135; // After 3rd transformer at row 100 (Πεδίο 16 at row 146)
            }
        } else {
            // Oil type templates positioning (all-oil or mixed)
            $searchStartRow = ($totalTransformers == 1) ? 85 : 
                             (($totalTransformers == 2) ? 120 : 160);
        }
        
        $searchEndRow = $searchStartRow + 50;
        
        // Collect all materials and observations from all transformers
        $allMaterials = [];
        $allObservations = [];
        
        foreach ($transformers as $index => $transformer) {
            $transformerNum = $index + 1;
            
            // Collect materials
            if (!empty($transformer['materials'])) {
                $materials = trim($transformer['materials']);
                $materialLines = explode("\n", $materials);
                foreach ($materialLines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $allMaterials[] = "Μ/Σ {$transformerNum}: " . $line;
                    }
                }
            }
            
            // Collect observations
            if (!empty($transformer['observations'])) {
                $observations = trim($transformer['observations']);
                $observationLines = explode("\n", $observations);
                foreach ($observationLines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $allObservations[] = "Μ/Σ {$transformerNum}: " . $line;
                    }
                }
            }
        }
        
        // Find "Πεδίο 16" placeholder in the template
        $pedio16Row = null;
        $pedio16Col = null;
        
        for ($r = $searchStartRow; $r < $searchEndRow; $r++) {
            foreach (range('A', 'K') as $col) {
                $cellValue = $sheet->getCell($col . $r)->getValue();
                if ($cellValue && is_string($cellValue) && 
                    (stripos($cellValue, 'Πεδίο 16') !== false || stripos($cellValue, 'Πεδιο 16') !== false)) {
                    $pedio16Row = $r;
                    $pedio16Col = $col;
                    break 2;
                }
            }
        }
        
        // If we found "Πεδίο 16", start adding materials and observations from there
        if ($pedio16Row !== null) {
            $currentRow = $pedio16Row;
            
            // Add Materials Section
            if (!empty($allMaterials)) {
                $sheet->setCellValue($pedio16Col . $currentRow, 'ΥΛΙΚΑ:');
                $sheet->getStyle($pedio16Col . $currentRow)->getFont()->setBold(true)->setSize(12);
                $currentRow++;
                
                foreach ($allMaterials as $materialLine) {
                    $sheet->setCellValue($pedio16Col . $currentRow, $materialLine);
                    $sheet->getStyle($pedio16Col . $currentRow)->getAlignment()->setWrapText(true);
                    $sheet->getRowDimension($currentRow)->setRowHeight(20);
                    $currentRow++;
                }
                
                $currentRow++; // Add spacing
            }
            
            // Add Observations Section
            if (!empty($allObservations)) {
                $sheet->setCellValue($pedio16Col . $currentRow, 'ΠΑΡΑΤΗΡΗΣΕΙΣ:');
                $sheet->getStyle($pedio16Col . $currentRow)->getFont()->setBold(true)->setSize(12);
                $currentRow++;
                
                foreach ($allObservations as $observationLine) {
                    $sheet->setCellValue($pedio16Col . $currentRow, $observationLine);
                    $sheet->getStyle($pedio16Col . $currentRow)->getAlignment()->setWrapText(true);
                    $sheet->getRowDimension($currentRow)->setRowHeight(20);
                    $currentRow++;
                }
            }
            
            // Replace placeholder when there are no materials and no observations
            if (empty($allMaterials) && empty($allObservations)) {
                $sheet->setCellValue($pedio16Col . $pedio16Row, 'Καμία παρατήρηση');
            }
        } else {
            error_log("WARNING: Could not find 'Πεδίο 16' placeholder in template");
        }
        
        // Note: Photo is only for viewing in the app, not exported to Excel
        
        // Set the first sheet as active
        $spreadsheet->setActiveSheetIndex(0);
        
        // Output - Format: Συντήρηση υποσταθμού_ονομαπελατη_dd_mm_yyyy.xlsx
        // Use customer name as is (browsers handle UTF-8 filenames)
        $customerName = $maintenance['customer_name'];
        $dateFormatted = date('d_m_Y', strtotime($maintenance['maintenance_date']));
        
        // Debug: Log the customer name to see what we're getting
        error_log("DEBUG - Customer name from DB: '" . $maintenance['customer_name'] . "'");
        error_log("DEBUG - Customer name used: '" . $customerName . "'");
        
        $filename = 'Συντήρηση υποσταθμού_' . $customerName . '_' . $dateFormatted . '.xlsx';
        
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }
    
    /**
     * Export to PDF using Word template
     */
    public function exportPDF($id) {
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        require_once 'vendor/autoload.php';
        
        // Parse transformers data
        $transformers = [];
        if (!empty($maintenance['transformers_data'])) {
            $transformers = json_decode($maintenance['transformers_data'], true);
        }
        
        // Fallback to legacy single transformer
        if (empty($transformers)) {
            $transformers = [[
                'power' => $maintenance['transformer_power'],
                'insulation' => $maintenance['insulation_measurements'],
                'coil_resistance' => $maintenance['coil_resistance_measurements'],
                'grounding' => $maintenance['grounding_measurement'],
                'oil_v1' => $maintenance['oil_breakdown_v1'],
                'oil_v2' => $maintenance['oil_breakdown_v2'],
                'oil_v3' => $maintenance['oil_breakdown_v3'],
                'oil_v4' => $maintenance['oil_breakdown_v4'],
                'oil_v5' => $maintenance['oil_breakdown_v5']
            ]];
        }
        
        $templatePath = __DIR__ . '/../templates/maintenance certificate template.docx';
        
        // Load the Word template
        $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor($templatePath);
        
        // Replace placeholders with actual data using PhpWord setValue method
        $templateProcessor->setValue('DATENOW', date('d/m/Y'));
        $templateProcessor->setValue('Όνομα_Πελάτη', $maintenance['customer_name']);
        $templateProcessor->setValue('Διεύθυνση', $maintenance['address'] ?? '');
        $templateProcessor->setValue('Ημερομηνία_Συντήρησης', date('d/m/Y', strtotime($maintenance['maintenance_date'])));
        
        // Generate filename
        $customerName = $maintenance['customer_name'];
        $dateFormatted = date('d_m_Y', strtotime($maintenance['maintenance_date']));
        $filename = 'Πιστοποιητικό συντήρησης_' . $customerName . '_' . $dateFormatted . '.docx';
        
        // Send Word file directly (since PDF conversion requires LibreOffice)
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        
        $templateProcessor->saveAs('php://output');
        exit;
    }
    
    /**
     * Build the maintenance report PDF (shared between direct export and email attachment)
     */
    private function buildMaintenancePdf(array $maintenance): CustomMaintenancePDF {
        require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';

        CustomMaintenancePDF::$footerText = (function() {
            try {
                $n = Settings::get('company_name',    'ECOWATT Ενεργειακές Λύσεις');
                $w = Settings::get('company_website', 'ecowatt-energy.gr');
                $e = Settings::get('company_email',   'info@ecowatt-energy.gr');
                $p = Settings::get('company_phone',   '');
            } catch (\Exception $ex) {
                $n = 'ECOWATT Ενεργειακές Λύσεις'; $w = 'ecowatt-energy.gr';
                $e = 'info@ecowatt-energy.gr'; $p = '';
            }
            return implode(' | ', array_filter([$n, $w, $e, $p ? 'Τηλ: '.$p : '']));
        })();

        $pdf = new CustomMaintenancePDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('ECOWATT HandyCRM');
        $pdf->SetAuthor('ECOWATT Ενεργειακές Λύσεις');
        $pdf->SetTitle('Αναφορά Συντήρησης - ' . ($maintenance['customer_name'] ?? ''));
        $pdf->SetSubject('Maintenance Report');
        $pdf->SetFont('freesans', '', 10, '', true);
        $pdf->setHeaderData('', 0, 'ECOWATT HandyCRM', 'Αναφορά Συντήρησης Υποσταθμού', array(0, 102, 204), array(0, 64, 128));
        $pdf->setHeaderFont(Array('freesans', '', 10, '', true));
        $pdf->setFooterFont(Array('freesans', '', 8, '', true));
        $pdf->SetMargins(15, 24, 15);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(20);
        $pdf->SetAutoPageBreak(TRUE, 22);
        $pdf->AddPage();

        $html = $this->generateMaintenanceReportHTML($maintenance);
        $pdf->writeHTMLCell(0, 0, '', '', $html, 0, 1, 0, true, '', true);

        return $pdf;
    }

    /**
     * Direct PDF export (inline view, or download with ?download=1)
     */
    public function exportReportPDF($id) {
        $maintenance = $this->maintenanceModel->find($id);

        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }

        $pdf = $this->buildMaintenancePdf($maintenance);
        $dateFormatted = date('d_m_Y', strtotime($maintenance['maintenance_date']));
        $safeCustomer = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', ' ', (string)$maintenance['customer_name']));
        $filename = 'Αναφορά Συντήρησης_' . $safeCustomer . '_' . $dateFormatted . '.pdf';
        $output = $pdf->Output('', 'S');

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $disposition = isset($_GET['download']) ? 'attachment' : 'inline';
        header('Content-Type: application/pdf');
        header("Content-Disposition: {$disposition}; filename=\"maintenance-report.pdf\"; filename*=UTF-8''" . rawurlencode($filename));
        header('Content-Length: ' . strlen($output));
        header('Cache-Control: max-age=0');
        echo $output;
        exit;
    }

    /**
     * Send maintenance report by email
     */
    public function sendEmail($id) {
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = __('maintenances.email_sent_error', 'Σφάλμα κατά την αποστολή email');
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            require_once __DIR__ . '/../classes/EmailService.php';
            require_once __DIR__ . '/../classes/Database.php';
            
            try {
                $database = new Database();
                $pdo = $database->connect();
                $emailService = new EmailService($pdo);
                
                // Get form data
                $recipientEmail = $_POST['recipient_email'] ?? $maintenance['email'];
                $subject = $_POST['email_subject'] ?? '';
                $message = $_POST['email_message'] ?? '';
                $sendCopy = isset($_POST['send_copy_to_me']);
                
                // Replace placeholders in message
                $message = str_replace(
                    ['{customer_name}', '{maintenance_date}'],
                    [$maintenance['customer_name'], date('d/m/Y', strtotime($maintenance['maintenance_date']))],
                    $message
                );
                
                // Generate PDF attachment with TCPDF
                $customerName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $maintenance['customer_name']);
                $dateFormatted = date('d_m_Y', strtotime($maintenance['maintenance_date']));
                $filename = 'Maintenance_Report_' . $customerName . '_' . $dateFormatted . '.pdf';
                $tempPdfPath = sys_get_temp_dir() . '/' . $filename;
                
                $pdf = $this->buildMaintenancePdf($maintenance);
                $pdf->Output($tempPdfPath, 'F');
                
                // Send email with PHPMailer
                $mail = $emailService->createMailer();
                $mail->addAddress($recipientEmail, $maintenance['customer_name']);
                
                if ($sendCopy && isset($_SESSION['email'])) {
                    $mail->addCC($_SESSION['email']);
                }
                
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = nl2br(htmlspecialchars($message));
                $mail->addAttachment($tempPdfPath, $filename);
                
                if ($mail->send()) {
                    // Log the email
                    $stmt = $pdo->prepare("
                        INSERT INTO email_notifications (type, recipient_email, subject, content, status, created_at)
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute(['maintenance_report', $recipientEmail, $subject, $message, 'sent']);
                    
                    // Delete temp file
                    unlink($tempPdfPath);
                    
                    $_SESSION['success'] = __('maintenances.email_sent_success', 'Το email στάλθηκε επιτυχώς');
                } else {
                    throw new Exception('Email sending failed');
                }
                
            } catch (Exception $e) {
                error_log('Email sending failed in TransformerMaintenanceController::sendEmail: ' . $e->getMessage());
                $_SESSION['error'] = __('maintenances.email_sent_error', 'Σφάλμα κατά την αποστολή email') . ': ' . $e->getMessage();
            }
            
            header('Location: ' . BASE_URL . '/maintenances/view/' . $id);
            exit;
        }
    }
    
    /**
     * Generate HTML for maintenance report (for TCPDF)
     */
    private function generateMaintenanceReportHTML($maintenance) {
        $esc = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

        $customerName = $esc($maintenance['customer_name'] ?? '-');
        $address = $esc(!empty($maintenance['address']) ? $maintenance['address'] : '-');
        $phone = $esc(!empty($maintenance['phone']) ? $maintenance['phone'] : '-');
        $otherDetails = $esc(!empty($maintenance['other_details']) ? $maintenance['other_details'] : '-');
        
        // Parse transformers data - same logic as Excel export
        $transformers = [];
        if (!empty($maintenance['transformers_data'])) {
            $transformers = json_decode($maintenance['transformers_data'], true);
        }
        
        // Fallback to legacy single transformer fields
        if (empty($transformers)) {
            $transformers = [[
                'power' => $maintenance['transformer_power'],
                'type' => $maintenance['transformer_type'] ?? 'oil',
                'insulation' => $maintenance['insulation_measurements'],
                'coil_resistance' => $maintenance['coil_resistance_measurements'],
                'grounding' => $maintenance['grounding_measurement'],
                'oil_v1' => $maintenance['oil_breakdown_v1'] ?? '',
                'oil_v2' => $maintenance['oil_breakdown_v2'] ?? '',
                'oil_v3' => $maintenance['oil_breakdown_v3'] ?? '',
                'oil_v4' => $maintenance['oil_breakdown_v4'] ?? '',
                'oil_v5' => $maintenance['oil_breakdown_v5'] ?? ''
            ]];
        }

        $oilCount = 0;
        $dryCount = 0;
        foreach ($transformers as $t) {
            if (($t['type'] ?? 'oil') === 'dry') {
                $dryCount++;
            } else {
                $oilCount++;
            }
        }
        $summaryParts = [];
        if ($oilCount > 0) $summaryParts[] = $oilCount . ' Ελαίου';
        if ($dryCount > 0) $summaryParts[] = $dryCount . ' Ξηρού Τύπου';
        $transformersSummary = count($transformers) . ' (' . implode(', ', $summaryParts) . ')';
        
        $html = '
        <style>
            body { font-family: freesans; color: #1f2a37; }
            h1 { color: #0066cc; font-size: 16px; font-weight: bold; margin-bottom: 10px; text-align: center; }
            .customer-info { background-color: #f8f9fa; padding: 8px; margin-bottom: 12px; border: 1px solid #cbd5e1; }
            .customer-info table { width: 100%; }
            .customer-info th { text-align: left; width: 22%; font-size: 8.5px; padding: 3px; color: #475569; }
            .customer-info td { font-size: 8.5px; padding: 3px; font-weight: bold; width: 28%; }
            .transformer-section { margin-bottom: 14px; border: 1.5px solid #0066cc; padding: 8px; }
            .transformer-header { background-color: #0066cc; color: #ffffff; padding: 6px; font-size: 11px; font-weight: bold; text-align: center; }
            .transformer-header-dry { background-color: #d97706; color: #ffffff; padding: 6px; font-size: 11px; font-weight: bold; text-align: center; }
            .section-title { background-color: #e9ecef; padding: 4px 6px; font-size: 9px; font-weight: bold; margin-top: 6px; margin-bottom: 4px; border-left: 3px solid #0066cc; }
            table.measurements { width: 100%; border-collapse: collapse; margin: 3px 0; }
            table.measurements th, table.measurements td { padding: 4px 5px; border: 1px solid #cbd5e1; text-align: left; font-size: 9px; }
            table.measurements th { background-color: #f1f5f9; font-weight: bold; width: 38%; }
            table.measurements td { background-color: #ffffff; width: 62%; }
            .oil-table { width: 100%; border-collapse: collapse; margin: 3px 0; }
            .oil-table th, .oil-table td { padding: 4px; border: 1px solid #cbd5e1; text-align: center; font-size: 9px; }
            .oil-table th { background-color: #fff3cd; font-weight: bold; }
            .dry-note { background-color: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 5px; font-size: 8.5px; text-align: center; margin-top: 4px; }
            .empty-note { border: 1px solid #cbd5e1; padding: 6px; font-size: 9px; background-color: #f8f9fa; color: #475569; }
            .materials-list, .observations-list { font-size: 9px; line-height: 1.5; margin: 4px 0; padding-left: 15px; }
        </style>
        
        <h1>ΑΝΑΦΟΡΑ ΣΥΝΤΗΡΗΣΗΣ ΥΠΟΣΤΑΘΜΟΥ</h1>
        
        <div class="customer-info">
            <table cellpadding="3">
                <tr>
                    <th>Όνομα Πελάτη:</th>
                    <td>' . $customerName . '</td>
                    <th>Ημερομηνία Συντήρησης:</th>
                    <td>' . date('d/m/Y', strtotime($maintenance['maintenance_date'])) . '</td>
                </tr>
                <tr>
                    <th>Διεύθυνση:</th>
                    <td>' . $address . '</td>
                    <th>Επόμενη Συντήρηση:</th>
                    <td>' . date('d/m/Y', strtotime($maintenance['next_maintenance_date'])) . '</td>
                </tr>
                <tr>
                    <th>Τηλέφωνο:</th>
                    <td>' . $phone . '</td>
                    <th>Μετασχηματιστές:</th>
                    <td>' . $esc($transformersSummary) . '</td>
                </tr>
                <tr>
                    <th>Λοιπά Στοιχεία:</th>
                    <td colspan="3">' . nl2br($otherDetails) . '</td>
                </tr>
            </table>
        </div>';
        
        // Loop through each transformer - handles all oil/dry combinations independently
        foreach ($transformers as $index => $transformer) {
            $transformerNum = $index + 1;
            $power = $esc($transformer['power'] ?? '-');
            $isDry = ($transformer['type'] ?? 'oil') === 'dry';
            $typeLabel = $isDry ? 'Ξηρού Τύπου' : 'Ελαίου';
            $headerClass = $isDry ? 'transformer-header-dry' : 'transformer-header';
            
            $html .= '
        <div class="transformer-section" nobr="true">
            <div class="' . $headerClass . '">ΜΕΤΑΣΧΗΜΑΤΙΣΤΗΣ #' . $transformerNum . ' - ' . $power . ' kVA (' . $typeLabel . ')</div>
            
            <div class="section-title">ΜΕΤΡΗΣΕΙΣ ΜΟΝΩΣΗΣ</div>
            <table class="measurements" cellpadding="4" cellspacing="0">
                <tr>
                    <th>Μετρήσεις Αντίστασης Μόνωσης</th>
                    <td>' . nl2br($esc(!empty($transformer['insulation']) ? $transformer['insulation'] : '-')) . '</td>
                </tr>
            </table>
            
            <div class="section-title">ΜΕΤΡΗΣΕΙΣ ΑΝΤΙΣΤΑΣΗΣ ΠΗΝΙΩΝ</div>
            <table class="measurements" cellpadding="4" cellspacing="0">
                <tr>
                    <th>Αντιστάσεις Πηνίων (VU, UW, WV)</th>
                    <td>' . nl2br($esc(!empty($transformer['coil_resistance']) ? $transformer['coil_resistance'] : '-')) . '</td>
                </tr>
            </table>
            
            <div class="section-title">ΜΕΤΡΗΣΗ ΓΕΙΩΣΗΣ</div>
            <table class="measurements" cellpadding="4" cellspacing="0">
                <tr>
                    <th>Αντίσταση Γείωσης</th>
                    <td>' . $esc(!empty($transformer['grounding']) ? $transformer['grounding'] : '-') . '</td>
                </tr>
            </table>';
            
            if ($isDry) {
                $html .= '
            <div class="section-title">ΔΙΗΛΕΚΤΡΙΚΗ ΑΝΤΟΧΗ ΛΑΔΙΟΥ (kV)</div>
            <div class="dry-note"><strong>ΞΗΡΟΥ ΤΥΠΟΥ</strong></div>';
            } else {
                $html .= '
            <div class="section-title">ΔΙΗΛΕΚΤΡΙΚΗ ΑΝΤΟΧΗ ΛΑΔΙΟΥ (kV)</div>
            <table class="oil-table" cellpadding="4" cellspacing="0">
                <tr>
                    <th>V1</th>
                    <th>V2</th>
                    <th>V3</th>
                    <th>V4</th>
                    <th>V5</th>
                </tr>
                <tr>
                    <td>' . $esc(!empty($transformer['oil_v1']) ? $transformer['oil_v1'] : '-') . '</td>
                    <td>' . $esc(!empty($transformer['oil_v2']) ? $transformer['oil_v2'] : '-') . '</td>
                    <td>' . $esc(!empty($transformer['oil_v3']) ? $transformer['oil_v3'] : '-') . '</td>
                    <td>' . $esc(!empty($transformer['oil_v4']) ? $transformer['oil_v4'] : '-') . '</td>
                    <td>' . $esc(!empty($transformer['oil_v5']) ? $transformer['oil_v5'] : '-') . '</td>
                </tr>
            </table>';
            }
            
            $html .= '
        </div>';
        }
        
        // Collect all materials and observations from all transformers
        $allMaterials = [];
        $allObservations = [];
        
        foreach ($transformers as $index => $transformer) {
            $transformerNum = $index + 1;
            
            if (!empty($transformer['materials'])) {
                foreach (explode("\n", trim($transformer['materials'])) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $allMaterials[] = '<li><strong>Μ/Σ ' . $transformerNum . ':</strong> ' . $esc($line) . '</li>';
                    }
                }
            }
            
            if (!empty($transformer['observations'])) {
                foreach (explode("\n", trim($transformer['observations'])) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $allObservations[] = '<li><strong>Μ/Σ ' . $transformerNum . ':</strong> ' . $esc($line) . '</li>';
                    }
                }
            }
        }
        
        if (!empty($allMaterials)) {
            $html .= '
        <div class="section-title">ΥΛΙΚΑ</div>
        <ul class="materials-list">' . implode('', $allMaterials) . '</ul>';
        }
        
        $html .= '
        <div class="section-title">ΠΑΡΑΤΗΡΗΣΕΙΣ</div>';
        if (!empty($allObservations)) {
            $html .= '<ul class="observations-list">' . implode('', $allObservations) . '</ul>';
        } else {
            $html .= '<div class="empty-note">Καμία παρατήρηση</div>';
        }
        
        return $html;
    }
    
    /**
     * Toggle invoiced or report sent status (AJAX endpoint)
     */
    public function toggleStatus($id) {
        // Set JSON header
        header('Content-Type: application/json');
        
        // Only allow POST requests
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit;
        }
        
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['type']) || !isset($input['status'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
            exit;
        }
        
        $type = $input['type'];
        $status = (int)$input['status'];
        
        // Validate type
        if (!in_array($type, ['invoiced', 'report'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid status type']);
            exit;
        }
        
        try {
            // Update the appropriate field
            if ($type === 'invoiced') {
                $result = $this->maintenanceModel->updateInvoicedStatus($id, $status);
            } else {
                $result = $this->maintenanceModel->updateReportSentStatus($id, $status);
            }
            
            if ($result) {
                echo json_encode(['success' => true]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Database update failed']);
            }
        } catch (Exception $e) {
            error_log('Update maintenance date failed in TransformerMaintenanceController::updateMaintenanceDate: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        
        exit;
    }
    
    /**
     * Delete a photo from maintenance (AJAX endpoint)
     */
    public function deletePhoto($id) {
        // Suppress any output before JSON
        ob_start();
        
        // Set JSON header
        header('Content-Type: application/json');
        
        // Only allow POST requests
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            ob_end_clean();
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit;
        }
        
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['photo'])) {
            ob_end_clean();
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing photo parameter']);
            exit;
        }
        
        $photoToDelete = $input['photo'];
        
        // Get maintenance record
        $maintenance = $this->maintenanceModel->find($id);
        if (!$maintenance) {
            ob_end_clean();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Maintenance not found']);
            exit;
        }
        
        // Get transformers data
        $transformersData = !empty($maintenance['transformers_data']) ? json_decode($maintenance['transformers_data'], true) : [];
        
        // Find and remove the photo from transformers data
        $photoFound = false;
        foreach ($transformersData as $index => &$transformer) {
            if (!empty($transformer['photos']) && is_array($transformer['photos'])) {
                $photoIndex = array_search($photoToDelete, $transformer['photos']);
                if ($photoIndex !== false) {
                    // Delete physical file
                    $photoPath = __DIR__ . '/../' . $photoToDelete;
                    if (file_exists($photoPath)) {
                        @unlink($photoPath); // Suppress warnings
                    }
                    
                    // Remove from array
                    array_splice($transformer['photos'], $photoIndex, 1);
                    $transformer['photos'] = array_values($transformer['photos']);
                    $photoFound = true;
                    break;
                }
            }
        }
        unset($transformer); // Break reference
        
        if (!$photoFound) {
            ob_end_clean();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Photo not found in maintenance record']);
            exit;
        }
        
        // Also update legacy photos field for backward compatibility
        $legacyPhotos = !empty($maintenance['photos']) ? json_decode($maintenance['photos'], true) : [];
        if (!is_array($legacyPhotos)) {
            $legacyPhotos = [];
        }
        $legacyPhotoIndex = array_search($photoToDelete, $legacyPhotos);
        if ($legacyPhotoIndex !== false) {
            array_splice($legacyPhotos, $legacyPhotoIndex, 1);
        }
        
        try {
            // Use direct SQL to update ONLY the photo fields
            // Don't touch other fields to avoid JSON encoding issues
            $sql = "UPDATE transformer_maintenances 
                    SET transformers_data = ?, 
                        photos = ?, 
                        updated_at = NOW() 
                    WHERE id = ?";
            
            $stmt = $this->maintenanceModel->execute($sql, [
                json_encode($transformersData),
                json_encode(array_values($legacyPhotos)),
                $id
            ]);
            
            ob_end_clean();
            if ($stmt) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Update failed']);
            }
        } catch (Exception $e) {
            error_log('Soft delete maintenance failed in TransformerMaintenanceController::softDelete: ' . $e->getMessage());
            ob_end_clean();
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Exception: ' . $e->getMessage()]);
        }
        
        exit;
    }

    /**
     * Merge duplicate maintenance customers (Admin only)
     */
    public function mergeCustomers() {
        if (!$this->isAdmin()) {
            $_SESSION['error'] = 'Μόνο οι διαχειριστές μπορούν να συγχωνεύσουν πελάτες συντηρήσεων.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        $this->validateCsrfToken();
        
        $source = trim($_POST['source_customer'] ?? '');
        $target = trim($_POST['target_customer'] ?? '');
        
        if (empty($source) || empty($target)) {
            $_SESSION['error'] = 'Πρέπει να επιλέξετε και τον εσφαλμένο και τον σωστό πελάτη.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        if (mb_strtolower($source) === mb_strtolower($target)) {
            $_SESSION['error'] = 'Δεν μπορείτε να συγχωνεύσετε έναν πελάτη με τον εαυτό του.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        $result = $this->maintenanceModel->mergeCustomers($source, $target);
        
        if ($result !== false && $result > 0) {
            $_SESSION['success'] = "Επιτυχής συγχώνευση! {$result} συντηρήσεις του πελάτη '{$source}' μεταφέρθηκαν στον πελάτη '{$target}' και το ιστορικό τους αναδιατάχθηκε.";
        } elseif ($result === 0) {
            $_SESSION['error'] = "Δεν βρέθηκαν συντηρήσεις για συγχώνευση από τον πελάτη '{$source}'.";
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά τη συγχώνευση πελατών.';
        }
        
        header('Location: ' . BASE_URL . '/maintenances');
        exit;
    }

    /**
     * Manually mark a maintenance as renewed / completed
     */
    public function markRenewed($id) {
        $this->validateCsrfToken();
        
        $id = (int)$id;
        $maintenance = $this->maintenanceModel->find($id);
        
        if (!$maintenance) {
            $_SESSION['error'] = 'Η συντήρηση δεν βρέθηκε.';
            header('Location: ' . BASE_URL . '/maintenances');
            exit;
        }
        
        if ($this->maintenanceModel->markAsRenewed($id)) {
            $_SESSION['success'] = "Η συντήρηση του πελάτη '{$maintenance['customer_name']}' σημειώθηκε ως ανανεωμένη και αρχειοθετήθηκε.";
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά την ενημέρωση της συντήρησης.';
        }
        
        header('Location: ' . BASE_URL . '/maintenances');
        exit;
    }
}

