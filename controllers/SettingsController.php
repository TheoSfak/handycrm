<?php
/**
 * Settings Controller
 * Handles application settings (Admin only)
 */

require_once __DIR__ . '/../models/Settings.php';

class SettingsController extends BaseController {
    
    /**
     * Show settings page
     */
    public function index() {
        $user = $this->getCurrentUser();
        
        $database = new Database();
        $db = $database->connect();
        
        // Get all settings from settings table
        $stmt = $db->query("SELECT setting_key, setting_value FROM settings");
        $settingsArray = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Convert to key-value array
        $settings = [];
        foreach ($settingsArray as $setting) {
            $settings[$setting['setting_key']] = $setting['setting_value'];
        }
        
        // Set defaults if not exists
        $defaults = [
            'company_name' => '',
            'company_display_name' => '',
            'company_address' => '',
            'company_phone' => '',
            'company_email' => '',
            'company_tax_id' => '',
            'company_website' => '',
            'default_vat_rate' => '24',
            'display_vat_notes' => '1',
            'prices_include_vat' => '0',
            'currency' => 'EUR',
            'currency_symbol' => '€',
            'date_format' => 'd/m/Y',
            'items_per_page' => '20',
            'work_day_start' => '07:30',
            'work_day_end' => '15:30',
            'maintenance_price_1_transformer' => '400.00',
            'maintenance_price_2_transformers' => '600.00',
            'maintenance_price_3_transformers' => '900.00',
            'gemini_api_key' => '',
            'gemini_model' => 'gemini-3.8-flash',
            'deepseek_api_key' => '',
            'deepseek_model' => 'deepseek-flash',
            'ai_primary_provider' => 'gemini'
        ];
        
        foreach ($defaults as $key => $value) {
            if (!isset($settings[$key])) {
                $settings[$key] = $value;
            }
        }
        
        // Initialize language manager
        global $lang;
        
        $data = [
            'title' => __('settings.title') . ' - ' . APP_NAME,
            'user' => $user,
            'settings' => $settings,
            'lang' => $lang
        ];
        
        $this->view('settings/index', $data);
    }
    
    /**
     * Update settings
     */
    public function update() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/settings');
        }
        
        try {
                $this->validateCsrfToken();
            } catch (Exception $e) {
                error_log('CSRF validation failed in SettingsController::saveGeneral: ' . $e->getMessage());
                $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
                $this->redirect('/settings');
            }
        
        // Validate standard work day (HH:MM, start and end must differ) before writing anything
        if (isset($_POST['work_day_start']) || isset($_POST['work_day_end'])) {
            $workStart = trim($_POST['work_day_start'] ?? '');
            $workEnd = trim($_POST['work_day_end'] ?? '');
            if (!Settings::isValidTime($workStart) || !Settings::isValidTime($workEnd)) {
                $_SESSION['error'] = 'Μη έγκυρη ώρα στο ωράριο εργασίας (μορφή ΩΩ:ΛΛ)';
                $this->redirect('/settings');
            }
            if ($workStart === $workEnd) {
                $_SESSION['error'] = 'Η ώρα έναρξης και λήξης του ωραρίου δεν μπορεί να είναι ίδια';
                $this->redirect('/settings');
            }
        }

        $database = new Database();
        $db = $database->connect();

        try {
            $db->beginTransaction();

            // Handle logo upload
            $logoPath = null;
            if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
                $logoPath = $this->handleLogoUpload($_FILES['company_logo']);
                if ($logoPath === false) {
                    throw new Exception('Αποτυχία ανεβάσματος λογότυπου');
                }
            }
            
            // Handle logo removal
            if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
                $this->removeLogo($db);
                $logoPath = ''; // Clear logo
            }
            
            // List of allowed settings
            $allowedSettings = [
                'company_name',
                'company_display_name',
                'company_address',
                'company_phone',
                'company_email',
                'company_tax_id',
                'company_website',
                'default_vat_rate',
                'display_vat_notes',
                'prices_include_vat',
                'currency',
                'currency_symbol',
                'date_format',
                'items_per_page',
                'work_day_start',
                'work_day_end',
                'gemini_api_key',
                'gemini_model',
                'deepseek_api_key',
                'deepseek_model',
                'ai_primary_provider'
            ];
            
            // Maintenance pricing settings (stored in smtp_settings table)
            $maintenancePricing = [
                'maintenance_price_1_transformer',
                'maintenance_price_2_transformers',
                'maintenance_price_3_transformers'
            ];
            
            $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                                  ON DUPLICATE KEY UPDATE setting_value = ?");
            
            foreach ($allowedSettings as $key) {
                // Handle checkboxes specially
                if (in_array($key, ['display_vat_notes', 'prices_include_vat'])) {
                    $value = isset($_POST[$key]) ? '1' : '0';
                    $stmt->execute([$key, $value, $value]);
                } elseif (isset($_POST[$key])) {
                    $value = trim($_POST[$key]);
                    $stmt->execute([$key, $value, $value]);
                }
            }
            
            // Save maintenance pricing to settings table
            $settingsStmt = $db->prepare("INSERT INTO settings (setting_key, setting_value, setting_type) VALUES (?, ?, 'decimal') 
                                      ON DUPLICATE KEY UPDATE setting_value = ?");
            
            foreach ($maintenancePricing as $key) {
                if (isset($_POST[$key])) {
                    $value = floatval($_POST[$key]);
                    $settingsStmt->execute([$key, $value, $value]);
                }
            }
            
            // Save logo path if uploaded
            if ($logoPath !== null) {
                $stmt->execute(['company_logo', $logoPath, $logoPath]);
            }
            
            $db->commit();
            $_SESSION['success'] = __('settings.success');
            
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Settings update error: " . $e->getMessage());
            $_SESSION['error'] = __('settings.error') . ': ' . $e->getMessage();
        }
        
        $this->redirect('/settings');
    }

    /**
     * AJAX endpoint to test Google Gemini API key connectivity directly from Settings page.
     * POST /settings/test-gemini
     */
    public function testGemini() {
        $this->handleAiProviderTest('gemini');
    }

    /**
     * AJAX endpoint to test DeepSeek API key connectivity directly from Settings page.
     * POST /settings/test-deepseek
     */
    public function testDeepSeek() {
        $this->handleAiProviderTest('deepseek');
    }

    /**
     * Shared JSON handler for testing Gemini or DeepSeek API keys from Settings.
     */
    private function handleAiProviderTest(string $provider) {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρη μέθοδος.']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        if ($provider === 'deepseek') {
            require_once __DIR__ . '/../classes/DeepSeekDeliveryNoteService.php';
            $apiKey = trim((string)($_POST['deepseek_api_key'] ?? Settings::get('deepseek_api_key', '')));
            $model = trim((string)($_POST['deepseek_model'] ?? DeepSeekDeliveryNoteService::getConfiguredModel()));
            $res = DeepSeekDeliveryNoteService::testConnection($apiKey, $model);
        } else {
            require_once __DIR__ . '/../classes/GeminiDeliveryNoteService.php';
            $apiKey = trim((string)($_POST['gemini_api_key'] ?? Settings::get('gemini_api_key', '')));
            $model = trim((string)($_POST['gemini_model'] ?? GeminiDeliveryNoteService::getConfiguredModel()));
            $res = GeminiDeliveryNoteService::testConnection($apiKey, $model);
        }

        echo json_encode($res, JSON_UNESCAPED_UNICODE);
    }
    
    /**
     * Handle logo file upload
     */
    private function handleLogoUpload($file) {
        // Validate file
        $allowedTypes = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp'];
        $maxSize = 10 * 1024 * 1024; // 10MB (will be resized)
        
        if (!in_array($file['type'], $allowedTypes)) {
            $_SESSION['error'] = 'Μη έγκυρος τύπος αρχείου. Χρησιμοποιήστε PNG, JPG, GIF ή WebP';
            return false;
        }
        
        if ($file['size'] > $maxSize) {
            $_SESSION['error'] = 'Το αρχείο είναι πολύ μεγάλο. Μέγιστο μέγεθος: 10MB';
            return false;
        }
        
        // Create uploads directory if it doesn't exist
        $uploadDir = __DIR__ . '/../uploads/company/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        // Check if image has transparency (keep PNG if it does)
        $imageInfo = getimagesize($file['tmp_name']);
        $hasTransparency = false;
        $extension = 'jpg';
        
        if ($imageInfo[2] == IMAGETYPE_PNG) {
            // Check for transparency in PNG
            $img = imagecreatefrompng($file['tmp_name']);
            if ($img) {
                for ($x = 0; $x < min(imagesx($img), 100); $x += 10) {
                    for ($y = 0; $y < min(imagesy($img), 100); $y += 10) {
                        $rgba = imagecolorat($img, $x, $y);
                        $alpha = ($rgba & 0x7F000000) >> 24;
                        if ($alpha > 0) {
                            $hasTransparency = true;
                            $extension = 'png';
                            break 2;
                        }
                    }
                }
                imagedestroy($img);
            }
        }
        
        // Generate unique filename
        $filename = 'logo_' . time() . '_' . uniqid() . '.' . $extension;
        $targetPath = $uploadDir . $filename;
        
        // Resize and optimize logo (max 800x600 for logos)
        if ($this->resizeImageLogo($file['tmp_name'], $targetPath, 800, 600, $hasTransparency)) {
            return 'uploads/company/' . $filename;
        }
        
        return false;
    }
    
    /**
     * Resize and optimize logo image
     */
    private function resizeImageLogo($sourcePath, $destinationPath, $maxWidth = 800, $maxHeight = 600, $keepTransparency = false) {
        require_once __DIR__ . '/../classes/PhotoService.php';
        return PhotoService::resize($sourcePath, $destinationPath, $maxWidth, $maxHeight, 90, $keepTransparency);
    }
    
    /**
     * Remove company logo
     */
    private function removeLogo($db) {
        // Get current logo path
        $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'company_logo'");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['setting_value'])) {
            // Path is stored as "uploads/company/filename.ext"
            $logoPath = __DIR__ . '/../' . $result['setting_value'];
            if (file_exists($logoPath)) {
                unlink($logoPath);
            }
        }
    }
    
    /**
     * Show reset data page and handle reset
     */
    public function resetData() {
        $user = $this->getCurrentUser();
        
        // Only admin can reset data
        if ($user['role'] !== 'admin') {
            $_SESSION['error'] = 'Δεν έχετε δικαίωμα πρόσβασης';
            $this->redirect('/dashboard');
        }
        
        $database = new Database();
        $db = $database->connect();
        
        $success = false;
        $error = '';
        
        // Handle POST request (reset action)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $confirmation = $_POST['confirmation'] ?? '';
            
            if ($confirmation === 'RESET DATA') {
                try {
                    // Tables to clear (in order to respect foreign keys)
                    $tablesToClear = [
                        'invoice_items',
                        'invoices',
                        'quote_items',
                        'quotes',
                        'project_files',
                        'material_movements',
                        'notifications',
                        'projects',
                        'appointments',
                        'customer_communications',
                        'customers',
                        'materials'
                    ];
                    
                    // Disable foreign key checks for faster deletion
                    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
                    
                    // Delete all data
                    foreach ($tablesToClear as $table) {
                        $stmt = $db->prepare("DELETE FROM `$table`");
                        $stmt->execute();
                    }
                    
                    // Reset AUTO_INCREMENT for all tables
                    // Note: ALTER TABLE commits any active transaction automatically
                    foreach ($tablesToClear as $table) {
                        $stmt = $db->prepare("ALTER TABLE `$table` AUTO_INCREMENT = 1");
                        $stmt->execute();
                    }
                    
                    // Re-enable foreign key checks
                    $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                    
                    $success = true;
                    
                } catch (Exception $e) {
                    // Re-enable foreign key checks on error
                    try {
                        $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                    } catch (Exception $ex) {
                        // Ignore if already enabled
                    }
                    $error = $e->getMessage();
                    error_log("Reset data error: " . $e->getMessage());
                }
            } else {
                $error = 'Λάθος κωδικός επιβεβαίωσης! Πρέπει να πληκτρολογήσετε: RESET DATA';
            }
        }
        
        // Get counts for display
        $counts = [];
        if (!$success) {
            $tables = [
                'customers' => 'Πελάτες',
                'projects' => 'Έργα', 
                'invoices' => 'Τιμολόγια',
                'quotes' => 'Προσφορές',
                'appointments' => 'Ραντεβού',
                'materials' => 'Υλικά'
            ];
            
            foreach ($tables as $table => $label) {
                $stmt = $db->query("SELECT COUNT(*) as count FROM `$table`");
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $counts[$label] = $result['count'];
            }
        }
        
        $data = [
            'title' => 'Μηδενισμός Δεδομένων - ' . APP_NAME,
            'user' => $user,
            'counts' => $counts,
            'success' => $success,
            'error' => $error
        ];
        
        $this->view('settings/reset-data', $data);
    }
    
    /**
     * Change user language
     */
    public function changeLanguage() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/settings');
        }

        $language = $_POST['language'] ?? 'el';

        // Validate language exists
        $languagesPath = APP_ROOT . '/languages/';
        if (file_exists($languagesPath . $language . '.json')) {
            $_SESSION['language'] = $language;

            // Reload global language manager with new language
            global $lang;
            $lang = new LanguageManager($language);

            // If user is logged in, save to database
            if (isset($_SESSION['user_id'])) {
                $database = new Database();
                $db = $database->connect();

                try {
                    $stmt = $db->prepare("UPDATE users SET language = ? WHERE id = ?");
                    $stmt->execute([$language, $_SESSION['user_id']]);
                } catch (Exception $e) {
                    error_log("Error saving language preference: " . $e->getMessage());
                }
            }

            $_SESSION['success'] = __('settings.success');
        } else {
            $_SESSION['error'] = __('settings.error');
        }

        $this->redirect('/settings');
    }

    /**
     * Show translations management page
     */
    public function translations() {
        $selectedLanguage = $_GET['lang'] ?? 'el';

        $data = [
            'title' => __('settings.translations') . ' - ' . APP_NAME,
            'selectedLanguage' => $selectedLanguage
        ];

        $this->view('settings/translations', $data);
    }
    
    /**
     * Show updates page
     */
    public function updates() {
        $data = [
            'title' => __('settings.updates') . ' - ' . APP_NAME,
        ];

        $this->view('settings/update', $data);
    }
}
