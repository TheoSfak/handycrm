<?php
/**
 * Quote Controller
 * Handles quote/proposal management operations
 */

require_once __DIR__ . '/../classes/AuthMiddleware.php';

class QuoteController extends BaseController {
    
    /**
     * Show quotes list
     */
    public function index() {
        // Check permission for viewing quotes
        if (!$this->isAdmin() && !$this->isSupervisor() && !can('quotes.view')) {
            $this->redirect('/dashboard?error=unauthorized');
        }
        
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        // Get filters from request
        $filters = [
            'status' => $_GET['status'] ?? '',
            'customer' => $_GET['customer'] ?? '',
            'search' => $_GET['search'] ?? ''
        ];
        
        // Get current page
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        
        // Get quotes
        $quoteModel = new Quote();
        $result = $quoteModel->getPaginated($page, ITEMS_PER_PAGE, $filters);
        
        // Get quote statuses (matching database enum values)
        $statuses = [
            'draft' => 'Πρόχειρο',
            'sent' => 'Απεσταλμένο',
            'accepted' => 'Αποδεκτό',
            'rejected' => 'Απορριφθέν',
            'expired' => 'Ληγμένο'
        ];
        
        $data = [
            'title' => __('quotes.title') . ' - ' . APP_NAME,
            'user' => $user,
            'quotes' => $result['data'],
            'pagination' => $result['pagination'],
            'filters' => $filters,
            'statuses' => $statuses
        ];
        
        parent::view('quotes/index', $data);
    }
    
    /**
     * Show quote details
     */
    public function details() {
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        // Support both slug and ID
        $slug = $_GET['slug'] ?? '';
        $id = $_GET['id'] ?? 0;
        
        if (!$slug && !$id) {
            $_SESSION['error'] = 'Μη έγκυρο αναγνωριστικό προσφοράς';
            $this->redirect('/quotes');
        }
        
        $quoteModel = new Quote();
        
        if ($slug) {
            $quote = $quoteModel->getBySlug($slug);
        } else {
            $quote = $quoteModel->getWithDetails($id);
        }
        
        if (!$quote) {
            $_SESSION['error'] = 'Η προσφορά δεν βρέθηκε';
            $this->redirect('/quotes');
        }
        
        $data = [
            'title' => __('quotes.title') . ': ' . $quote['quote_number'] . ' - ' . APP_NAME,
            'user' => $user,
            'quote' => $quote
        ];
        
        parent::view('quotes/view', $data);
    }
    
    /**
     * Show create quote form
     */
    public function create() {
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        // Get pre-selected customer ID from query string (if coming from customer page)
        $preselectedCustomerId = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
        
        // Get customers for dropdown
        $database = new Database();
        $db = $database->connect();
        
        $stmt = $db->query("SELECT * FROM customers WHERE is_active = 1 ORDER BY first_name, last_name");
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Generate quote number
        $quoteModel = new Quote();
        $quoteNumber = $quoteModel->generateQuoteNumber();
        
        $data = [
            'title' => __('quotes.new_quote') . ' - ' . APP_NAME,
            'user' => $user,
            'customers' => $customers,
            'quote_number' => $quoteNumber,
            'preselected_customer_id' => $preselectedCustomerId,
            'csrf_token' => $this->generateCsrfToken()
        ];
        
        parent::view('quotes/create', $data);
    }
    
    /**
     * Store new quote
     */
    public function store() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/quotes/create');
        }
        
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        // Validate input
        $errors = [];
        
        if (empty($_POST['title'])) {
            $errors[] = 'Το πεδίο τίτλος είναι υποχρεωτικό';
        }
        
        if (empty($_POST['customer_id'])) {
            $errors[] = 'Το πεδίο πελάτης είναι υποχρεωτικό';
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            $_SESSION['old_input'] = $_POST;
            $this->redirect('/quotes/create');
        }
        
        // Create quote
        $quoteData = [
            'quote_number' => $_POST['quote_number'],
            'title' => trim($_POST['title']),
            'description' => trim($_POST['description'] ?? ''),
            'customer_id' => (int)$_POST['customer_id'],
            'valid_until' => !empty($_POST['valid_until']) ? $_POST['valid_until'] : date('Y-m-d', strtotime('+30 days')),
            'subtotal' => (float)($_POST['subtotal'] ?? 0),
            'tax_rate' => (float)($_POST['tax_rate'] ?? 24),
            'tax_amount' => (float)($_POST['tax_amount'] ?? 0),
            'total_amount' => (float)($_POST['total_amount'] ?? 0),
            'status' => $_POST['status'] ?? 'draft',
            'notes' => trim($_POST['notes'] ?? ''),
            'terms' => trim($_POST['terms'] ?? ''),
            'payment_terms' => trim($_POST['payment_terms'] ?? ''),
            'created_by' => $user['id']
        ];
        
        $database = new Database();
        $db = $database->connect();
        
        try {
            $db->beginTransaction();

            $quoteModel = new Quote();
            $quoteId = $quoteModel->create($quoteData);
            
            if (!$quoteId) {
                throw new Exception('Σφάλμα κατά τη δημιουργία της προσφοράς');
            }
            
            // Generate slug from quote_number
            $quoteModel->generateSlug($quoteId, $quoteData['quote_number']);

            // Save quote items if provided
            if (!empty($_POST['items'])) {
                $sql = "INSERT INTO quote_items (quote_id, item_type, description, quantity, unit_price, total_price, sort_order) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $db->prepare($sql);
                
                foreach ($_POST['items'] as $index => $item) {
                    if (!empty($item['description'])) {
                        $stmt->execute([
                            $quoteId,
                            $item['item_type'] ?? 'service',
                            trim($item['description']),
                            (float)($item['quantity'] ?? 1),
                            (float)($item['unit_price'] ?? 0),
                            (float)($item['total_price'] ?? 0),
                            $index + 1
                        ]);
                    }
                }
            }
            
            $db->commit();
            
            $_SESSION['success'] = 'Η προσφορά δημιουργήθηκε με επιτυχία';
            $this->redirect('/quotes/details?id=' . $quoteId);
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('QuoteController::store error: ' . $e->getMessage());
            $_SESSION['error'] = 'Σφάλμα κατά τη δημιουργία της προσφοράς: ' . $e->getMessage();
            $_SESSION['old_input'] = $_POST;
            $this->redirect('/quotes/create');
        }
    }
    
    /**
     * Show edit quote form
     */
    public function edit() {
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        $id = $_GET['id'] ?? 0;
        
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
        
        // Get customers for dropdown
        $database = new Database();
        $db = $database->connect();
        
        $stmt = $db->query("SELECT * FROM customers WHERE is_active = 1 ORDER BY first_name, last_name");
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $data = [
            'title' => __('quotes.edit') . ' ' . __('quotes.title') . ' - ' . APP_NAME,
            'user' => $user,
            'quote' => $quote,
            'customers' => $customers,
            'csrf_token' => $this->generateCsrfToken()
        ];
        
        parent::view('quotes/edit', $data);
    }
    
    /**
     * Update existing quote
     */
    public function update() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/quotes');
        }
        
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        $id = $_POST['id'] ?? 0;
        
        if (!$id) {
            $_SESSION['error'] = 'Μη έγκυρο αναγνωριστικό προσφοράς';
            $this->redirect('/quotes');
        }
        
        // Validate input
        $errors = [];
        
        if (empty($_POST['title'])) {
            $errors[] = 'Το πεδίο τίτλος είναι υποχρεωτικό';
        }
        
        if (empty($_POST['customer_id'])) {
            $errors[] = 'Το πεδίο πελάτης είναι υποχρεωτικό';
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            $_SESSION['old_input'] = $_POST;
            $this->redirect('/quotes/edit?id=' . $id);
        }
        
        // Update quote
        $quoteData = [
            'title' => trim($_POST['title']),
            'description' => trim($_POST['description'] ?? ''),
            'customer_id' => (int)$_POST['customer_id'],
            'valid_until' => !empty($_POST['valid_until']) ? $_POST['valid_until'] : date('Y-m-d', strtotime('+30 days')),
            'subtotal' => (float)($_POST['subtotal'] ?? 0),
            'tax_rate' => (float)($_POST['tax_rate'] ?? 24),
            'tax_amount' => (float)($_POST['tax_amount'] ?? 0),
            'total_amount' => (float)($_POST['total_amount'] ?? 0),
            'status' => $_POST['status'] ?? 'draft',
            'notes' => trim($_POST['notes'] ?? ''),
            'terms' => trim($_POST['terms'] ?? ''),
            'payment_terms' => trim($_POST['payment_terms'] ?? '')
        ];
        
        $database = new Database();
        $db = $database->connect();
        
        try {
            $db->beginTransaction();

            $quoteModel = new Quote();
            // Perform header update
            $quoteModel->update($id, $quoteData);
            
            // Delete existing items
            $stmt = $db->prepare("DELETE FROM quote_items WHERE quote_id = ?");
            $stmt->execute([$id]);
            
            // Add new items
            if (!empty($_POST['items'])) {
                $sql = "INSERT INTO quote_items (quote_id, item_type, description, quantity, unit_price, total_price, sort_order) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $db->prepare($sql);
                
                foreach ($_POST['items'] as $index => $item) {
                    if (!empty($item['description'])) {
                        $stmt->execute([
                            $id,
                            $item['item_type'] ?? 'service',
                            trim($item['description']),
                            (float)($item['quantity'] ?? 1),
                            (float)($item['unit_price'] ?? 0),
                            (float)($item['total_price'] ?? 0),
                            $index + 1
                        ]);
                    }
                }
            }
            
            $db->commit();
            
            $_SESSION['success'] = 'Η προσφορά ενημερώθηκε με επιτυχία';
            $this->redirect('/quotes/details?id=' . $id);
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('QuoteController::update error: ' . $e->getMessage());
            $_SESSION['error'] = 'Σφάλμα κατά την ενημέρωση της προσφοράς: ' . $e->getMessage();
            $_SESSION['old_input'] = $_POST;
            $this->redirect('/quotes/edit?id=' . $id);
        }
    }
    
    /**
     * Delete quote
     */
    public function delete() {
        $user = $this->getCurrentUser();
        $this->generateCsrfToken();
        
        // Enforce POST method for destructive delete action
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/quotes');
        }
        
        // Validate CSRF token unconditionally
        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/quotes');
        }
        
        // Get ID from POST
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        
        if (!$id) {
            $_SESSION['error'] = 'Μη έγκυρο αναγνωριστικό προσφοράς';
            $this->redirect('/quotes');
        }
        
        $quoteModel = new Quote();
        $success = $quoteModel->delete($id);
        
        if ($success) {
            $_SESSION['success'] = 'Η προσφορά διαγράφηκε με επιτυχία';
        } else {
            $_SESSION['error'] = 'Σφάλμα κατά τη διαγραφή της προσφοράς';
        }
        
        $this->redirect('/quotes');
    }
}
