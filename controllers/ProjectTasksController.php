<?php
/**
 * ProjectTasksController
 * 
 * Handles project tasks management (single day and date range)
 * with materials and labor tracking
 * 
 * @package HandyCRM
 * @version 1.1.0
 */

require_once 'classes/BaseController.php';
require_once 'models/ProjectTask.php';
require_once 'models/TaskMaterial.php';
require_once 'models/TaskLabor.php';
require_once 'models/User.php';
require_once 'models/Settings.php';
require_once 'classes/MaterialUnits.php';

class ProjectTasksController extends BaseController {
    private $taskModel;
    private $materialModel;
    private $laborModel;
    private $userModel;
    
    public function __construct() {
        parent::__construct();
        $this->taskModel = new ProjectTask();
        $this->materialModel = new TaskMaterial();
        $this->laborModel = new TaskLabor();
        $this->userModel = new User();
    }
    
    /**
     * List all tasks for a project
     * GET /projects/{project_id}/tasks
     */
    public function index($projectId) {
        $this->checkAuth();
        $this->generateCsrfToken();
        
        // Get filters from query params (accept both task_type and legacy type)
        $filters = [
            'task_type' => $_GET['task_type'] ?? ($_GET['type'] ?? ''),
            'date_from' => !empty($_GET['date_from']) ? ($this->normalizeDateToIso((string)$_GET['date_from']) ?? '') : '',
            'date_to' => !empty($_GET['date_to']) ? ($this->normalizeDateToIso((string)$_GET['date_to']) ?? '') : '',
            'search' => $_GET['search'] ?? '',
            'sort' => $_GET['sort'] ?? 'date_desc'
        ];
        
        // Get tasks with filters
        $tasks = $this->taskModel->getByProject($projectId, $filters);
        
        // Get summary statistics
        $summary = $this->taskModel->getSummary($projectId, $filters);
        
        // Get project info
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        if (!$project) {
            $_SESSION['error'] = 'Το έργο δεν βρέθηκε';
            $this->redirect('/projects');
            return;
        }
        
        // Get all other projects (for move-to modal)
        $otherProjects = $projectModel->getAll();
        $otherProjects = array_filter($otherProjects, function($p) use ($projectId) {
            return $p['id'] != $projectId && empty($p['deleted_at']);
        });

        parent::view('projects/tasks/index', [
            'title' => 'Εργασίες - ' . ($project['title'] ?? $project['name'] ?? 'Project'),
            'project' => $project,
            'tasks' => $tasks,
            'summary' => $summary,
            'filters' => $filters,
            'otherProjects' => array_values($otherProjects)
        ]);
    }
    
    /**
     * Show add task form
     * GET /projects/{project_id}/tasks/add
     */
    public function add($projectId) {
        $this->checkAuth();
        
        // Get project
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        if (!$project) {
            $_SESSION['error'] = 'Το έργο δεν βρέθηκε';
            $this->redirect('/projects');
            return;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->store($projectId);
        }
        
        // Get all active users (all roles)
        $technicians = $this->userModel->getAllActive();
        
        parent::view('projects/tasks/add', [
            'title' => 'Νέα Εργασία - ' . ($project['title'] ?? $project['name'] ?? 'Project'),
            'project' => $project,
            'technicians' => $technicians,
            'workDay' => Settings::getWorkDay()
        ]);
    }

    /**
     * Store new task
     * POST /projects/{project_id}/tasks/add
     */
    private function store($projectId) {
        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::store - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirectBack();
            return;
        }

        // Helper function to convert date formats (DD/MM/YYYY or YYYY-MM-DD to YYYY-MM-DD)
        $convertDate = function($dateStr) {
            if (empty($dateStr)) return null;
            
            // If already in YYYY-MM-DD format, return as-is
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                return $dateStr;
            }
            
            // If in DD/MM/YYYY format, convert to YYYY-MM-DD
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateStr, $matches)) {
                return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
            }
            
            return null;
        };
        
        // Collect task data
        $taskData = [
            'project_id' => $projectId,
            'task_type' => $_POST['task_type'] ?? 'single_day',
            'task_date' => $convertDate($_POST['task_date'] ?? null),
            'date_from' => $convertDate($_POST['date_from'] ?? null),
            'date_to' => $convertDate($_POST['date_to'] ?? null),
            'description' => trim($_POST['description'] ?? ''),
            'notes' => trim($_POST['notes'] ?? '')
        ];
        
        // Validate task data
        $errors = $this->validateTaskData($taskData);
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            $this->redirectBack();
            return;
        }
        
        // Collect materials
        $materials = $this->collectMaterials();
        
        // Collect labor
        $labor = $this->collectLabor();
        
        // Create task with all details
        $taskId = $this->taskModel->createWithDetails($taskData, $materials, $labor);
        
        if ($taskId) {
            $_SESSION['success'] = 'Η εργασία δημιουργήθηκε επιτυχώς!';
            $this->redirect('/projects/' . $projectId . '/tasks');
        } else {
            $_SESSION['error'] = 'Αποτυχία δημιουργίας εργασίας';
            $this->redirectBack();
        }
    }
    
    /**
     * Collect materials from POST data
     */
    private function collectMaterials() {
        $materials = [];
        
        if (!empty($_POST['materials'])) {
            foreach ($_POST['materials'] as $index => $material) {
                // Check for 'name' field (new form) or 'description' field (old form)
                $materialName = trim($material['name'] ?? $material['description'] ?? '');
                
                if (!empty($materialName)) {
                    $unit = MaterialUnits::normalize($material['unit'] ?? $material['unit_type'] ?? '');
                    $materials[] = [
                        'name' => $materialName,
                        'catalog_material_id' => !empty($material['catalog_material_id']) ? intval($material['catalog_material_id']) : null,
                        'unit' => $unit,
                        'unit_type' => $unit,
                        'unit_price' => max(0, floatval($material['unit_price'] ?? 0)),
                        'quantity' => max(0, floatval($material['quantity'] ?? 0))
                    ];
                }
            }
        }
        
        return $materials;
    }
    
    /**
     * Collect labor from POST data
     */
    private function collectLabor() {
        $labor = [];
        
        if (!empty($_POST['labor'])) {
            foreach ($_POST['labor'] as $index => $laborItem) {
                // Check if this labor entry has meaningful data (hours or rate)
                $hasHours = !empty($laborItem['hours_worked']) && floatval($laborItem['hours_worked']) > 0;
                $hasRate = !empty($laborItem['hourly_rate']) && floatval($laborItem['hourly_rate']) > 0;
                
                // Only include labor if it has hours or rate
                if ($hasHours || $hasRate) {
                    $norm = TaskLabor::normalizeFields($laborItem);
                    if ($norm['is_temporary'] && isset($laborItem['custom_technician_name']) && trim((string)$laborItem['custom_technician_name']) !== '') {
                        $norm['technician_name'] = mb_substr(trim((string)$laborItem['custom_technician_name']), 0, 100);
                    }
                    
                    // Calculate hours if time_from and time_to are both provided (allow 00:00 shifts)
                    $hoursWorked = max(0, floatval($norm['hours_worked']));
                    if ($norm['time_from'] !== null && $norm['time_from'] !== ''
                        && $norm['time_to'] !== null && $norm['time_to'] !== '') {
                        $hoursWorked = max(0, floatval($this->laborModel->calculateHoursFromTime(
                            $norm['time_from'], 
                            $norm['time_to']
                        )));
                    }
                    
                    $labor[] = [
                        'technician_id' => $norm['technician_id'],
                        'technician_name' => $norm['technician_name'],
                        'role_id' => $norm['role_id'],
                        'is_temporary' => $norm['is_temporary'],
                        'hours_worked' => $hoursWorked,
                        'time_from' => $norm['time_from'],
                        'time_to' => $norm['time_to'],
                        'hourly_rate' => max(0, floatval($norm['hourly_rate'])),
                        'notes' => $norm['notes'] ?? ''
                    ];
                }
            }
        }
        
        return $labor;
    }
    
    /**
     * Show edit task form
     * GET /projects/{project_id}/tasks/edit/{id}
     */
    public function edit($projectId, $taskId) {
        $this->checkAuth();
        
        $task = $this->taskModel->getById($taskId);
        
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return $this->update($projectId, $taskId);
        }
        
        // Get all active users (all roles)
        $technicians = $this->userModel->getAllActive();
        
        // Get project
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        parent::view('projects/tasks/edit', [
            'title' => 'Επεξεργασία Εργασίας - ' . ($project['title'] ?? $project['name'] ?? 'Project'),
            'project' => $project,
            'task' => $task,
            'materials' => $task['materials'] ?? [],
            'labor' => $task['labor'] ?? [],
            'technicians' => $technicians,
            'workDay' => Settings::getWorkDay()
        ]);
    }
    
    /**
     * Update task
     * POST /projects/{project_id}/tasks/edit/{id}
     */
    private function update($projectId, $taskId) {
        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::update - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirectBack();
            return;
        }

        // Helper function to convert date formats (DD/MM/YYYY or YYYY-MM-DD to YYYY-MM-DD)
        $convertDate = function($dateStr) {
            if (empty($dateStr)) return null;
            
            // If already in YYYY-MM-DD format, return as-is
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                return $dateStr;
            }
            
            // If in DD/MM/YYYY format, convert to YYYY-MM-DD
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $dateStr, $matches)) {
                return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
            }
            
            return null;
        };
        
        // Collect task data
        $taskData = [
            'task_type' => $_POST['task_type'] ?? 'single_day',
            'task_date' => $convertDate($_POST['task_date'] ?? null),
            'date_from' => $convertDate($_POST['date_from'] ?? null),
            'date_to' => $convertDate($_POST['date_to'] ?? null),
            'description' => trim($_POST['description'] ?? ''),
            'notes' => trim($_POST['notes'] ?? '')
        ];
        
        // Validate
        $errors = $this->validateTaskData($taskData);
        
        if (!empty($errors)) {
            $_SESSION['error'] = implode('<br>', $errors);
            $this->redirectBack();
            return;
        }
        
        // Collect materials and labor
        $materials = $this->collectMaterials();
        $labor = $this->collectLabor();
        
        // Update task
        if ($this->taskModel->updateWithDetails($taskId, $taskData, $materials, $labor)) {
            $_SESSION['success'] = 'Η εργασία ενημερώθηκε επιτυχώς!';
            $this->redirect('/projects/' . $projectId . '/tasks');
        } else {
            $_SESSION['error'] = 'Αποτυχία ενημέρωσης εργασίας';
            $this->redirectBack();
        }
    }
    
    /**
     * View task details
     * GET /projects/{project_id}/tasks/view/{id}
     */
    public function viewTask($projectId, $taskId) {
        $this->checkAuth();
        
        $task = $this->taskModel->getById($taskId);
        
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Get project
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        // Calculate additional info
        $task['total_days'] = $this->taskModel->getTotalDays($task);
        $task['daily_average'] = $this->taskModel->getDailyAverage($task);
        
        // Get photos for preview (limit 6 most recent)
        require_once 'models/TaskPhoto.php';
        $photoModel = new TaskPhoto();
        $recentPhotos = $photoModel->query(
            "SELECT tp.*, u.username, u.first_name, u.last_name 
             FROM task_photos tp
             LEFT JOIN users u ON tp.uploaded_by = u.id
             WHERE tp.task_id = ?
             ORDER BY tp.created_at DESC
             LIMIT 6",
            [$taskId]
        );
        $photoCount = $photoModel->getCountByType($taskId);
        $totalPhotos = $photoCount['total'];
        
        // Get other projects for move modal
        $otherProjects = $projectModel->getAll();
        $otherProjects = array_values(array_filter($otherProjects, function($p) use ($projectId) {
            return $p['id'] != $projectId && empty($p['deleted_at']);
        }));

        parent::view('projects/tasks/view', [
            'title' => 'Προβολή Εργασίας - ' . ($project['title'] ?? $project['name'] ?? 'Project'),
            'project' => $project,
            'task' => $task,
            'materials' => $task['materials'] ?? [],
            'labor' => $task['labor'] ?? [],
            'recentPhotos' => $recentPhotos,
            'totalPhotos' => $totalPhotos,
            'otherProjects' => $otherProjects
        ]);
    }
    
    /**
     * Show daily breakdown for date range tasks
     * GET /projects/{project_id}/tasks/{id}/breakdown
     */
    public function breakdown($projectId, $taskId) {
        $this->checkAuth();
        
        $task = $this->taskModel->getById($taskId);
        
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        if ($task['task_type'] !== 'date_range') {
            $_SESSION['error'] = 'Το αναλυτικό ημέρας είναι διαθέσιμο μόνο για εργασίες εύρους ημερομηνιών';
            $this->redirect('/projects/' . $projectId . '/tasks/view/' . $taskId);
            return;
        }
        
        // Get daily breakdown
        $breakdown = $this->taskModel->getDailyBreakdown($taskId);
        
        // Get project
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        parent::view('projects/tasks/breakdown', [
            'title' => 'Αναλυτικό Ημερών - ' . ($project['title'] ?? $project['name'] ?? 'Project'),
            'project' => $project,
            'task' => $task,
            'breakdown' => $breakdown
        ]);
    }
    
    /**
     * Copy task
     * POST /projects/{project_id}/tasks/copy/{id}
     */
    public function copy($projectId, $taskId) {
        $this->checkAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::copy - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirectBack();
            return;
        }

        $task = $this->taskModel->getById($taskId);

        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        // Copy with new date if provided
        $overrides = [];
        if (!empty($_POST['new_date'])) {
            if ($task['task_type'] === 'single_day') {
                $overrides['task_date'] = $_POST['new_date'];
            } else {
                // Calculate date range offset
                $originalFrom = new DateTime($task['date_from']);
                $newFrom = new DateTime($_POST['new_date']);
                $diff = $originalFrom->diff($newFrom);
                
                $newTo = new DateTime($task['date_to']);
                $newTo->add($diff);
                
                $overrides['date_from'] = $newFrom->format('Y-m-d');
                $overrides['date_to'] = $newTo->format('Y-m-d');
            }
        }
        
        $newTaskId = $this->taskModel->copyTask($taskId, $overrides);
        
        if ($newTaskId) {
            $_SESSION['success'] = 'Η εργασία αντιγράφηκε επιτυχώς!';
            $this->redirect('/projects/' . $projectId . '/tasks/edit/' . $newTaskId);
        } else {
            $_SESSION['error'] = 'Αποτυχία αντιγραφής εργασίας';
            $this->redirectBack();
        }
    }
    
    /**
     * Move task to another project
     * POST /projects/{project_id}/tasks/move
     */
    public function move($projectId, $taskId) {
        $this->checkAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::move - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        $task = $this->taskModel->getById($taskId);

        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        $targetProjectId = intval($_POST['target_project_id'] ?? 0);

        if (!$targetProjectId || $targetProjectId == $projectId) {
            $_SESSION['error'] = 'Μη έγκυρο έργο προορισμού';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        // Verify target project exists
        require_once 'models/Project.php';
        $projectModel = new Project();
        $targetProject = $projectModel->find($targetProjectId);

        if (!$targetProject) {
            $_SESSION['error'] = 'Το έργο προορισμού δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        $result = $this->taskModel->moveTask($taskId, $targetProjectId);

        if ($result) {
            $_SESSION['success'] = 'Η εργασία μεταφέρθηκε επιτυχώς στο έργο: ' . htmlspecialchars($targetProject['title'] ?? $targetProject['name'] ?? '');
            $this->redirect('/projects/' . $targetProjectId . '/tasks');
        } else {
            $_SESSION['error'] = 'Αποτυχία μεταφοράς εργασίας';
            $this->redirect('/projects/' . $projectId . '/tasks');
        }
    }

    /**
     * Delete task
     * POST /projects/{project_id}/tasks/delete
     */
    public function delete($projectId) {
        $this->checkAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::delete - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }

        $taskId = intval($_POST['task_id'] ?? 0);

        if (!$taskId) {
            $_SESSION['error'] = 'Μη έγκυρο ID εργασίας';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Verify task belongs to project
        $task = $this->taskModel->getById($taskId);
        
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Soft delete the task
        $userId = $_SESSION['user_id'];
        require_once __DIR__ . '/../classes/Database.php';
        $db = new Database();
        $conn = $db->connect();
        
        $sql = "UPDATE project_tasks SET deleted_at = ?, deleted_by = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $success = $stmt->execute([date('Y-m-d H:i:s'), $userId, $taskId]);
        
        if ($success) {
            // Log the deletion
            require_once __DIR__ . '/../models/Trash.php';
            $trashModel = new Trash($conn);
            $userName = $_SESSION['full_name'] ?? $_SESSION['username'];
            
            $_SESSION['success'] = 'Η εργασία μεταφέρθηκε στον κάδο απορριμμάτων';
        } else {
            $_SESSION['error'] = 'Αποτυχία διαγραφής εργασίας';
        }
        
        $this->redirect('/projects/' . $projectId . '/tasks');
    }
    
    /**
     * API: Check for overlapping tasks
     * POST /api/tasks/check-overlap
     */
    public function apiCheckOverlap() {
        $this->checkAuth();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid request method']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::apiCheckOverlap - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        $projectId = intval($_POST['project_id'] ?? 0);
        $dateFrom = $_POST['date_from'] ?? '';
        $dateTo = $_POST['date_to'] ?? '';
        $excludeId = intval($_POST['exclude_id'] ?? 0);
        
        if (!$projectId || !$dateFrom || !$dateTo) {
            echo json_encode(['error' => 'Missing required parameters']);
            return;
        }
        
        $overlapping = $this->taskModel->checkOverlap($projectId, $dateFrom, $dateTo, $excludeId ?: null);
        
        echo json_encode([
            'success' => true,
            'has_overlap' => !empty($overlapping),
            'count' => count($overlapping),
            'tasks' => $overlapping
        ]);
    }
    
    /**
     * Check if a technician has overlapping tasks
     * POST /api/tasks/check-technician-overlap
     */
    public function apiCheckTechnicianOverlap() {
        $this->checkAuth();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid request method']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::apiCheckTechnicianOverlap - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        $technicianId = intval($_POST['technician_id'] ?? 0);
        $dateFrom = $_POST['date_from'] ?? '';
        $dateTo = $_POST['date_to'] ?? '';
        $taskDate = $_POST['task_date'] ?? '';
        $excludeTaskId = intval($_POST['exclude_task_id'] ?? 0);
        
        if (!$technicianId) {
            echo json_encode(['error' => 'Technician ID required']);
            return;
        }
        
        // For single day tasks, use task_date for both from and to
        if ($taskDate && !$dateFrom) {
            $dateFrom = $dateTo = $taskDate;
        }
        
        if (!$dateFrom || !$dateTo) {
            echo json_encode(['error' => 'Date range required']);
            return;
        }
        
        $overlapping = $this->taskModel->checkTechnicianOverlap(
            $technicianId, 
            $dateFrom, 
            $dateTo, 
            $excludeTaskId ?: null
        );
        
        echo json_encode([
            'success' => true,
            'has_overlap' => !empty($overlapping),
            'count' => count($overlapping),
            'tasks' => $overlapping
        ]);
    }
    
    /**
     * Validate task data
     */
    private function validateTaskData($data) {
        $errors = [];
        
        if (empty($data['description'])) {
            $errors[] = 'Η περιγραφή εργασίας είναι υποχρεωτική';
        }
        
        if ($data['task_type'] === 'single_day') {
            if (empty($data['task_date'])) {
                $errors[] = 'Η ημερομηνία εργασίας είναι υποχρεωτική';
            }
        } else {
            if (empty($data['date_from']) || empty($data['date_to'])) {
                $errors[] = 'Το εύρος ημερομηνιών είναι υποχρεωτικό';
            } elseif (strtotime($data['date_from']) > strtotime($data['date_to'])) {
                $errors[] = 'Η ημερομηνία "Από" πρέπει να είναι πριν την ημερομηνία "Έως"';
            }
        }
        
        return $errors;
    }
    
    /**
     * Helper to render view (temporary until we fix BaseController)
     */
    private function render($view, $data = []) {
        // Extract data to variables
        extract($data);
        
        // Include view file
        $viewFile = __DIR__ . '/../views/' . $view . '.php';
        
        if (file_exists($viewFile)) {
            require_once __DIR__ . '/../views/includes/header.php';
            require $viewFile;
            require_once __DIR__ . '/../views/includes/footer.php';
        } else {
            die("View not found: $view");
        }
    }
    
    /**
     * Export tasks to CSV
     * GET /projects/{project_id}/tasks/export-csv
     */
    public function exportCsv($projectId) {
        $this->checkAuth();
        
        // Get project
        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find($projectId);
        
        if (!$project) {
            $_SESSION['error'] = 'Το έργο δεν βρέθηκε';
            $this->redirect('/projects');
            return;
        }
        
        // Get all tasks with filters (accept both task_type and legacy type)
        $filters = [
            'task_type' => $_GET['task_type'] ?? ($_GET['type'] ?? ''),
            'date_from' => !empty($_GET['date_from']) ? ($this->normalizeDateToIso((string)$_GET['date_from']) ?? '') : '',
            'date_to' => !empty($_GET['date_to']) ? ($this->normalizeDateToIso((string)$_GET['date_to']) ?? '') : '',
            'search' => $_GET['search'] ?? '',
            'sort' => $_GET['sort'] ?? 'date_desc'
        ];
        
        $tasks = $this->taskModel->getByProject($projectId, $filters);
        
        // Load materials and labor for each task
        foreach ($tasks as &$task) {
            $task['materials'] = $this->taskModel->getMaterials($task['id']);
            $task['labor'] = $this->taskModel->getLabor($task['id']);
        }
        
        $filename = $this->sanitizeFilename($project['title']) . '_' . date('Y-m-d_H-i-s') . '.csv';
        
        $headers = [
            'Ημερομηνία',
            'Τύπος',
            'Περιγραφή',
            'Ημέρες',
            'Υλικά (€)',
            'Εργατικά (€)',
            'Σύνολο (€)',
            'Τεχνικοί',
            'Σύνολο Ωρών',
            'Υλικά - Λεπτομέρειες',
            'Εργατικά - Λεπτομέρειες'
        ];
        
        $rows = [];
        foreach ($tasks as $task) {
            $taskType = $task['task_type'] === 'single_day' ? 'Μονοήμερη' : 'Πολυήμερη';
            $taskDate = $task['task_type'] === 'single_day' 
                ? date('d/m/Y', strtotime($task['task_date']))
                : date('d/m/Y', strtotime($task['date_from'])) . ' - ' . date('d/m/Y', strtotime($task['date_to']));
            
            $totalDays = $this->taskModel->getTotalDays($task);
            
            $technicians = [];
            $totalHours = 0;
            foreach ($task['labor'] as $labor) {
                if ($labor['technician_name']) {
                    $technicians[] = $labor['technician_name'];
                }
                $totalHours += $labor['hours_worked'];
            }
            $techniciansStr = implode(', ', array_unique($technicians));
            
            $materialsDetails = [];
            foreach ($task['materials'] as $material) {
                $materialsDetails[] = $material['description'] . ' (' . 
                    number_format($material['quantity'], 2) . ' ' . 
                    $this->getUnitLabel($material['unit_type']) . ' x ' . 
                    number_format($material['unit_price'], 2) . '€ = ' . 
                    number_format($material['subtotal'], 2) . '€)';
            }
            $materialsStr = implode('; ', $materialsDetails);
            
            $laborDetails = [];
            foreach ($task['labor'] as $labor) {
                $laborDetails[] = ($labor['technician_name'] ?: 'Άλλο') . ' - ' . 
                    number_format($labor['hours_worked'], 1) . 'h x ' . 
                    number_format($labor['hourly_rate'], 2) . '€ = ' . 
                    number_format($labor['subtotal'], 2) . '€';
            }
            $laborStr = implode('; ', $laborDetails);
            
            $rows[] = [
                $taskDate,
                $taskType,
                $task['description'],
                $totalDays,
                number_format($task['materials_total'], 2),
                number_format($task['labor_total'], 2),
                number_format($task['materials_total'] + $task['labor_total'], 2),
                $techniciansStr,
                number_format($totalHours, 1),
                $materialsStr,
                $laborStr
            ];
        }
        
        require_once __DIR__ . '/../classes/CsvExportService.php';
        CsvExportService::stream($filename, $headers, $rows);
    }
    
    /**
     * Get unit label in Greek
     */
    private function getUnitLabel($unit) {
        return MaterialUnits::label($unit);
    }
    
    /**
     * Sanitize filename for safe download
     */
    private function sanitizeFilename($filename) {
        // Remove special characters and replace spaces
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $filename);
        return $filename;
    }
    
    /**
     * Photo gallery for a task
     * GET /projects/{project_id}/tasks/{task_id}/photos
     */
    public function photos($projectId, $taskId) {
        $this->checkAuth();
        
        require_once 'models/TaskPhoto.php';
        require_once 'models/Project.php';
        $photoModel = new TaskPhoto();
        $projectModel = new Project();
        
        // Get project details
        $project = $projectModel->find($projectId);
        if (!$project) {
            $_SESSION['error'] = 'Το έργο δεν βρέθηκε';
            $this->redirect('/projects');
            return;
        }
        
        // Get task details
        $task = $this->taskModel->getById($taskId);
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Get photos grouped by type
        $photos = $photoModel->getGroupedByType($taskId);
        $counts = $photoModel->getCountByType($taskId);
        
        $this->view('projects/tasks/photos', [
            'project' => $project,
            'project_id' => $projectId,
            'task' => $task,
            'photos' => $photos,
            'counts' => $counts,
            'pageTitle' => 'Φωτογραφίες Εργασίας'
        ]);
    }
    
    /**
     * Upload photo
     * POST /projects/{project_id}/tasks/{task_id}/photos/upload
     */
    public function uploadPhoto($projectId, $taskId) {
        $this->checkAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        // Detect silent PHP discard when payload exceeds post_max_size
        if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $_SESSION['error'] = 'Τα αρχεία είναι πολύ μεγάλα (υπέρβαση ορίου post_max_size). Δοκιμάστε λιγότερες ή μικρότερες φωτογραφίες.';
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::uploadPhoto - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        require_once 'models/TaskPhoto.php';
        $photoModel = new TaskPhoto();

        // Verify task exists
        $task = $this->taskModel->getById($taskId);
        if (!$task || $task['project_id'] != $projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Check if files were uploaded
        if (empty($_FILES['photos']['name'][0])) {
            $_SESSION['error'] = 'Δεν επιλέχθηκαν φωτογραφίες';
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }
        
        $allowedPhotoTypes = ['before', 'after', 'during', 'issue', 'other'];
        $photoType = $_POST['photo_type'] ?? 'other';
        if (!in_array($photoType, $allowedPhotoTypes, true)) {
            $photoType = 'other';
        }
        $caption = trim((string)($_POST['caption'] ?? ''));
        $userId = $_SESSION['user_id'];
        
        $uploadedCount = 0;
        $errors = [];
        
        // Handle multiple file upload
        $fileCount = count($_FILES['photos']['name']);
        for ($i = 0; $i < $fileCount; $i++) {
            $errCode = $_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            $origName = $_FILES['photos']['name'][$i] ?? ('#' . ($i + 1));
            if ($errCode === UPLOAD_ERR_OK) {
                $file = [
                    'name' => $origName,
                    'type' => $_FILES['photos']['type'][$i],
                    'tmp_name' => $_FILES['photos']['tmp_name'][$i],
                    'error' => $errCode,
                    'size' => $_FILES['photos']['size'][$i]
                ];
                
                $photoId = $photoModel->uploadPhoto($taskId, $file, $photoType, $caption, $userId);
                
                if ($photoId) {
                    $uploadedCount++;
                } else {
                    $errors[] = $origName . ' (μη έγκυρη εικόνα ή σφάλμα επεξεργασίας)';
                }
            } elseif ($errCode !== UPLOAD_ERR_NO_FILE) {
                $errors[] = $origName . ' (σφάλμα αποστολής #' . $errCode . ')';
            }
        }
        
        if ($uploadedCount > 0) {
            $_SESSION['success'] = $uploadedCount . ' φωτογραφί' . ($uploadedCount == 1 ? 'α' : 'ες') . ' ανέβηκ' . ($uploadedCount == 1 ? 'ε' : 'αν') . ' επιτυχώς';
        }
        
        if (!empty($errors)) {
            $_SESSION['error'] = 'Αποτυχία ανεβάσματος: ' . implode(', ', $errors);
        }
        
        $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
    }
    
    /**
     * Delete photo
     * POST /projects/{project_id}/tasks/{task_id}/photos/{photo_id}/delete
     */
    public function deletePhoto($projectId, $taskId, $photoId) {
        $this->checkAuth();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::deletePhoto - Error: ' . $e->getMessage());
            $_SESSION['error'] = 'Μη έγκυρο token ασφαλείας';
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        require_once 'models/TaskPhoto.php';
        $photoModel = new TaskPhoto();

        // Verify task exists and belongs to project
        $task = $this->taskModel->getById($taskId);
        if (!$task || (int)$task['project_id'] !== (int)$projectId) {
            $_SESSION['error'] = 'Η εργασία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks');
            return;
        }
        
        // Verify photo belongs to this task (prevents cross-task/project IDOR)
        $photo = $photoModel->find($photoId);
        if (!$photo || (int)$photo['task_id'] !== (int)$taskId) {
            $_SESSION['error'] = 'Η φωτογραφία δεν βρέθηκε';
            $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
            return;
        }

        if ($photoModel->deletePhoto($photoId, $taskId)) {
            $_SESSION['success'] = 'Η φωτογραφία διαγράφηκε επιτυχώς';
        } else {
            $_SESSION['error'] = 'Αποτυχία διαγραφής φωτογραφίας';
        }
        
        $this->redirect('/projects/' . $projectId . '/tasks/' . $taskId . '/photos');
    }
    
    /**
     * Update photo details
     * POST /projects/{project_id}/tasks/{task_id}/photos/{photo_id}/update
     */
    public function updatePhotoDetails($projectId, $taskId, $photoId) {
        $this->checkAuth();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Invalid request']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::updatePhotoDetails - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        // Verify task belongs to project
        $task = $this->taskModel->getById($taskId);
        if (!$task || (int)$task['project_id'] !== (int)$projectId) {
            echo json_encode(['success' => false, 'message' => 'Η εργασία δεν βρέθηκε']);
            return;
        }

        require_once 'models/TaskPhoto.php';
        $photoModel = new TaskPhoto();

        // Verify photo belongs to task (prevents cross-task/project IDOR)
        $photo = $photoModel->find($photoId);
        if (!$photo || (int)$photo['task_id'] !== (int)$taskId) {
            echo json_encode(['success' => false, 'message' => 'Η φωτογραφία δεν βρέθηκε']);
            return;
        }

        $allowedTypes = ['before', 'after', 'during', 'issue', 'other'];
        $photoType = $_POST['photo_type'] ?? null;
        if ($photoType !== null && !in_array($photoType, $allowedTypes, true)) {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρος τύπος φωτογραφίας']);
            return;
        }

        $data = [
            'photo_type' => $photoType,
            'caption' => isset($_POST['caption']) ? trim((string)$_POST['caption']) : null
        ];
        
        if ($photoModel->updatePhoto($photoId, $data, $taskId)) {
            echo json_encode(['success' => true, 'message' => 'Ενημερώθηκε επιτυχώς']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Αποτυχία ενημέρωσης']);
        }
    }
    
    /**
     * Check for date overlap with existing tasks in the same project
     * Returns array with 'hasOverlap' and 'overlappingTasks' or false if no overlap
     */
    /**
     * Normalize date string from YYYY-MM-DD or DD/MM/YYYY to YYYY-MM-DD (or null if invalid).
     */
    private function normalizeDateToIso(string $raw): ?string {
        $raw = trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $raw : null;
        }
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $raw, $m)) {
            $d = (int)$m[1];
            $mo = (int)$m[2];
            $y = (int)$m[3];
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        return null;
    }

    /**
     * Get project tasks matching a given date (YYYY-MM-DD or DD/MM/YYYY) for Delivery Note import modal.
     * GET /projects/{project_id}/tasks/tasks-by-date?date=...
     */
    public function tasksByDate($projectId) {
        $this->checkAuth();
        header('Content-Type: application/json; charset=utf-8');

        $date = $this->normalizeDateToIso((string)($_GET['date'] ?? ''));
        if ($date === null) {
            echo json_encode(['success' => false, 'tasks' => [], 'message' => 'Μη έγκυρη ημερομηνία']);
            return;
        }

        try {
            $sql = "SELECT pt.id, pt.description, pt.task_type, pt.task_date, pt.date_from, pt.date_to,
                           (SELECT COUNT(*) FROM task_materials tm WHERE tm.task_id = pt.id) AS materials_count
                    FROM project_tasks pt
                    WHERE pt.project_id = ?
                      AND pt.deleted_at IS NULL
                      AND (
                          (pt.task_type = 'single_day' AND pt.task_date = ?)
                          OR (pt.task_type = 'date_range' AND pt.date_from <= ? AND pt.date_to >= ?)
                      )
                    ORDER BY pt.id ASC";
            $tasks = $this->taskModel->query($sql, [(int)$projectId, $date, $date, $date]) ?: [];
            echo json_encode(['success' => true, 'tasks' => $tasks]);
        } catch (Exception $e) {
            error_log('ProjectTasksController::tasksByDate - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'tasks' => [], 'message' => 'Σφάλμα φόρτωσης εργασιών']);
        }
    }

    /**
     * Extract text from an uploaded PDF delivery note using ContractParserService (smalot/pdfparser).
     * POST /projects/{project_id}/tasks/parse-pdf-delivery-note
     */
    public function parsePdfDeliveryNote($projectId) {
        $this->checkAuth();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρη μέθοδος']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        if (empty($_FILES['pdf_file']) || $_FILES['pdf_file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'message' => 'Δεν βρέθηκε έγκυρο αρχείο PDF.']);
            return;
        }

        require_once __DIR__ . '/../classes/ContractParserService.php';
        $parsed = ContractParserService::extractFromPdf($_FILES['pdf_file']['tmp_name'], $_FILES['pdf_file']['name'] ?? null);
        $text = trim((string)($parsed['text'] ?? ''));

        if ($text === '') {
            echo json_encode(['success' => false, 'message' => 'Το PDF δεν περιέχει αναγνώσιμο κείμενο (ενδέχεται να είναι σαρωμένη εικόνα).']);
            return;
        }

        echo json_encode(['success' => true, 'text' => $text]);
    }

    /**
     * Scan a delivery note image or PDF using Google Gemini Vision API (when configured).
     * Returns fallback=true when no key is saved or if Gemini fails so the UI falls back to Tesseract.js.
     * POST /projects/{project_id}/tasks/scan-delivery-note-ai
     */
    public function scanDeliveryNoteWithAi($projectId) {
        $this->checkAuth();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'fallback' => true, 'message' => 'Μη έγκυρη μέθοδος']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'fallback' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        require_once __DIR__ . '/../classes/GeminiDeliveryNoteService.php';
        require_once __DIR__ . '/../classes/DeepSeekDeliveryNoteService.php';
        require_once __DIR__ . '/../models/Settings.php';

        $hasGemini = GeminiDeliveryNoteService::isConfigured();
        $hasDeepSeek = DeepSeekDeliveryNoteService::isConfigured();

        if (!$hasGemini && !$hasDeepSeek) {
            echo json_encode([
                'success' => false,
                'fallback' => true,
                'message' => 'Δεν έχει ρυθμιστεί Gemini ή DeepSeek API key.'
            ]);
            return;
        }

        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode([
                'success' => false,
                'fallback' => true,
                'message' => 'Δεν βρέθηκε έγκυρο αρχείο εικόνας/PDF.'
            ]);
            return;
        }

        $maxBytes = 12 * 1024 * 1024;
        if ((int)($_FILES['file']['size'] ?? 0) > $maxBytes) {
            echo json_encode([
                'success' => false,
                'fallback' => true,
                'message' => 'Το αρχείο υπερβαίνει τα 12MB για αποστολή στο AI.'
            ]);
            return;
        }

        $tmpPath = $_FILES['file']['tmp_name'];
        $mimeType = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mimeType = (string)finfo_file($finfo, $tmpPath);
                finfo_close($finfo);
            }
        }
        if ($mimeType === '' && !empty($_FILES['file']['type'])) {
            $mimeType = (string)$_FILES['file']['type'];
        }
        if ($mimeType === 'image/jpg') {
            $mimeType = 'image/jpeg';
        }

        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
        if (!in_array($mimeType, $allowedMimes, true)) {
            echo json_encode([
                'success' => false,
                'fallback' => true,
                'message' => 'Μη υποστηριζόμενος τύπος αρχείου (' . $mimeType . ').'
            ]);
            return;
        }

        $binary = file_get_contents($tmpPath);
        if ($binary === false || $binary === '') {
            echo json_encode([
                'success' => false,
                'fallback' => true,
                'message' => 'Αποτυχία ανάγνωσης ανεβασμένου αρχείου.'
            ]);
            return;
        }

        $primary = trim((string)Settings::get('ai_primary_provider', 'gemini'));
        $providerOrder = ($primary === 'deepseek') ? ['deepseek', 'gemini'] : ['gemini', 'deepseek'];

        $attemptErrors = [];
        foreach ($providerOrder as $provider) {
            if ($provider === 'deepseek') {
                if (!$hasDeepSeek) {
                    continue;
                }
                $res = DeepSeekDeliveryNoteService::scanBinaryContent($binary, $mimeType);
                $label = 'DeepSeek';
            } else {
                if (!$hasGemini) {
                    continue;
                }
                $res = GeminiDeliveryNoteService::scanBinaryContent($binary, $mimeType);
                $label = 'Gemini';
            }

            if (!empty($res['success'])) {
                if (!empty($attemptErrors)) {
                    $res['fallback_from_error'] = implode(' | ', $attemptErrors);
                }
                echo json_encode($res, JSON_UNESCAPED_UNICODE);
                return;
            }

            $attemptErrors[] = $label . ': ' . ($res['error'] ?? 'Αποτυχία');
        }

        echo json_encode([
            'success' => false,
            'fallback' => true,
            'message' => !empty($attemptErrors) ? implode(' | ', $attemptErrors) : 'Αποτυχία AI αναγνώρισης.'
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Import scanned delivery note materials into an existing task or a new task on the chosen date.
     * POST /projects/{project_id}/tasks/import-delivery-note
     */
    public function importDeliveryNote($projectId) {
        $this->checkAuth();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρη μέθοδος']);
            return;
        }

        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            error_log('ProjectTasksController::importDeliveryNote - CSRF error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Μη έγκυρο token ασφαλείας.']);
            return;
        }

        require_once 'models/Project.php';
        $projectModel = new Project();
        $project = $projectModel->find((int)$projectId);
        if (!$project) {
            echo json_encode(['success' => false, 'message' => 'Το έργο δεν βρέθηκε.']);
            return;
        }

        $rawBody = file_get_contents('php://input');
        $payload = json_decode((string)$rawBody, true);
        if (!is_array($payload)) {
            $payload = $_POST;
            if (isset($payload['items']) && is_string($payload['items'])) {
                $payload['items'] = json_decode($payload['items'], true) ?: [];
            }
        }

        $taskDate = $this->normalizeDateToIso((string)($payload['task_date'] ?? ''));
        if ($taskDate === null) {
            echo json_encode(['success' => false, 'message' => 'Παρακαλώ επιλέξτε έγκυρη ημερομηνία.']);
            return;
        }

        $targetMode      = ($payload['target_mode'] ?? 'new') === 'existing' ? 'existing' : 'new';
        $targetTaskId    = (int)($payload['task_id'] ?? 0);
        $taskDescription = trim((string)($payload['task_description'] ?? ''));
        if ($taskDescription === '') {
            $taskDescription = 'Υλικά από Δελτίο Αποστολής';
        }

        $rawItems = $payload['items'] ?? [];
        if (!is_array($rawItems) || empty($rawItems)) {
            echo json_encode(['success' => false, 'message' => 'Δεν υπάρχουν υλικά προς αποθήκευση.']);
            return;
        }

        require_once __DIR__ . '/../classes/MaterialAggregator.php';
        MaterialAggregator::ensureProductCodeColumn();

        $existingProjectRows = $this->taskModel->query(
            "SELECT tm.product_code, tm.catalog_material_id, tm.name, tm.unit
             FROM task_materials tm
             INNER JOIN project_tasks pt ON tm.task_id = pt.id
             WHERE pt.project_id = ? AND pt.deleted_at IS NULL
             ORDER BY tm.id ASC",
            [(int)$projectId]
        ) ?: [];

        $materials = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) continue;
            $name = trim((string)($item['name'] ?? ''));
            if ($name === '') continue;

            $qty = isset($item['quantity']) && is_numeric($item['quantity']) ? (float)$item['quantity'] : 1.0;
            if ($qty <= 0) $qty = 1.0;

            $price = isset($item['unit_price']) && $item['unit_price'] !== '' && is_numeric($item['unit_price'])
                ? (float)$item['unit_price']
                : 0.0;
            if ($price < 0) $price = 0.0;

            $unit = MaterialUnits::normalize((string)($item['unit'] ?? 'τεμ'));
            if ($unit === '') $unit = 'τεμ';

            $catalogId = !empty($item['catalog_material_id']) ? (int)$item['catalog_material_id'] : null;
            $productCode = trim((string)($item['product_code'] ?? ''));

            $candidate = [
                'product_code'        => mb_substr($productCode, 0, 80),
                'name'                => mb_substr($name, 0, 255),
                'catalog_material_id' => $catalogId,
                'unit'                => $unit,
                'unit_type'           => $unit,
                'unit_price'          => $price,
                'quantity'            => $qty,
            ];

            $materials[] = MaterialAggregator::resolveAgainstProjectHistory($existingProjectRows, $candidate);
        }

        if (empty($materials)) {
            echo json_encode(['success' => false, 'message' => 'Παρακαλώ συμπληρώστε τουλάχιστον ένα έγκυρο υλικό.']);
            return;
        }

        try {
            $createdNewTask = false;
            if ($targetMode === 'existing' && $targetTaskId > 0) {
                $existingTask = $this->taskModel->getById($targetTaskId);
                if (!$existingTask || (int)$existingTask['project_id'] !== (int)$projectId) {
                    echo json_encode(['success' => false, 'message' => 'Η επιλεγμένη εργασία δεν βρέθηκε σε αυτό το έργο.']);
                    return;
                }

                $this->db->beginTransaction();
                foreach ($materials as $mat) {
                    $mat['task_id'] = $targetTaskId;
                    if (!$this->materialModel->create($mat)) {
                        throw new Exception('Αποτυχία προσθήκης υλικού');
                    }
                }
                $this->taskModel->calculateTotals($targetTaskId);
                $this->db->commit();

                $savedTaskId = $targetTaskId;
                $savedDesc   = (string)($existingTask['description'] ?? '');
            } else {
                $taskData = [
                    'project_id'  => (int)$projectId,
                    'task_type'   => 'single_day',
                    'task_date'   => $taskDate,
                    'date_from'   => null,
                    'date_to'     => null,
                    'description' => mb_substr($taskDescription, 0, 500),
                    'notes'       => 'Εισαγωγή από σάρωση δελτίου αποστολής',
                ];
                $savedTaskId = $this->taskModel->createWithDetails($taskData, $materials, []);
                if (!$savedTaskId) {
                    throw new Exception('Αποτυχία δημιουργίας εργασίας για τα υλικά');
                }
                $createdNewTask = true;
                $savedDesc      = $taskData['description'];
            }

            echo json_encode([
                'success'          => true,
                'task_id'          => (int)$savedTaskId,
                'task_description' => $savedDesc,
                'task_date'        => $taskDate,
                'created_new_task' => $createdNewTask,
                'inserted_count'   => count($materials),
                'message'          => 'Αποθηκεύτηκαν ' . count($materials) . ' υλικά για τις ' . date('d/m/Y', strtotime($taskDate)) . '.'
            ]);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            error_log('ProjectTasksController::importDeliveryNote - Error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Σφάλμα αποθήκευσης: ' . $e->getMessage()]);
        }
    }

    /**
     * Helper to redirect back
     */
    private function redirectBack() {
        $referrer = $_SERVER['HTTP_REFERER'] ?? '/';
        header('Location: ' . $referrer);
        exit;
    }
}
