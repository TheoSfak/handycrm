<!-- Success/Error Messages -->
<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fas fa-check-circle me-2"></i>
        <?= htmlspecialchars($_SESSION['success']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?= htmlspecialchars($_SESSION['error']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<!-- Project Header -->
<div class="card mb-3 mb-md-4 shadow-sm border-0 project-hero-card">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-stretch align-items-lg-start gap-3">
            <div class="project-hero-identity flex-grow-1" style="min-width: 0;">
                <div class="d-flex align-items-center gap-3 mb-1">
                    <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 project-hero-icon">
                        <i class="fas fa-project-diagram text-white"></i>
                    </div>
                    <div style="min-width: 0;">
                        <h2 class="project-hero-title mb-1 fw-bold text-break"><?= htmlspecialchars($project['title']) ?></h2>
                        <div class="d-flex flex-wrap gap-1 align-items-center">
                            <?php
                            $statusLabels = [
                                'new' => __('projects.new'),
                                'in_progress' => __('projects.in_progress'),
                                'completed' => __('projects.completed'),
                                'cancelled' => __('projects.cancelled')
                            ];
                            $statusColors = [
                                'new' => 'info',
                                'in_progress' => 'warning',
                                'completed' => 'success',
                                'cancelled' => 'danger'
                            ];
                            $priorityLabels = [
                                'low' => __('projects.low'),
                                'medium' => __('projects.medium'),
                                'high' => __('projects.high'),
                                'urgent' => __('projects.urgent')
                            ];
                            $priorityColors = [
                                'low' => 'secondary',
                                'medium' => 'info',
                                'high' => 'warning',
                                'urgent' => 'danger'
                            ];
                            ?>
                            <span class="badge bg-<?= $statusColors[$project['status']] ?? 'secondary' ?>">
                                <i class="fas fa-circle fa-xs me-1"></i><?= $statusLabels[$project['status']] ?? $project['status'] ?>
                            </span>
                            <span class="badge bg-<?= $priorityColors[$project['priority']] ?? 'secondary' ?>">
                                <i class="fas fa-flag me-1"></i><?= $priorityLabels[$project['priority']] ?? $project['priority'] ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="project-hero-actions">
                <!-- Delivery Note Scanner Button (primary quick field action) -->
                <button type="button" class="btn btn-warning fw-semibold project-action-btn" onclick="openDeliveryNoteScannerModal()" title="Σάρωση Δελτίου Αποστολής από Κάμερα">
                    <i class="fas fa-camera"></i><span>Δελτίο Αποστολής</span>
                </button>

                <!-- Contract (Word) Button -->
                <a href="?route=/projects/contract/<?= $project['id'] ?>"
                   class="btn btn-success project-action-btn"
                   title="Λήψη Συμφωνητικού Word">
                    <i class="fas fa-file-word"></i><span>Συμφωνητικό</span>
                </a>

                <!-- Project Report Button -->
                <button type="button" class="btn btn-info project-action-btn" data-bs-toggle="modal" data-bs-target="#reportModal">
                    <i class="fas fa-file-pdf"></i><span><?= __('projects.project_report') ?></span>
                </button>
                
                <!-- Quick Status Change -->
                <div class="btn-group project-status-group">
                    <button type="button" class="btn btn-success dropdown-toggle project-action-btn w-100" data-bs-toggle="dropdown">
                        <i class="fas fa-sync-alt"></i><span><?= __('projects.change_status') ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" style="z-index: 9999;">
                        <li>
                            <a class="dropdown-item" href="#" onclick="changeStatus('new', <?= $project['id'] ?>)">
                                <i class="fas fa-circle text-info"></i> <?= __('projects.new') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" onclick="changeStatus('in_progress', <?= $project['id'] ?>)">
                                <i class="fas fa-circle text-warning"></i> <?= __('projects.in_progress') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" onclick="changeStatus('completed', <?= $project['id'] ?>)">
                                <i class="fas fa-circle text-success"></i> <?= __('projects.completed') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" onclick="changeStatus('invoiced', <?= $project['id'] ?>)">
                                <i class="fas fa-circle text-primary"></i> <?= __('projects.invoiced') ?>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger" href="#" onclick="changeStatus('cancelled', <?= $project['id'] ?>)">
                                <i class="fas fa-circle text-danger"></i> <?= __('projects.cancelled') ?>
                            </a>
                        </li>
                    </ul>
                </div>
                
                <a href="<?= BASE_URL ?>/projects/edit/<?= $project['id'] ?>" class="btn btn-primary project-action-btn">
                    <i class="fas fa-edit"></i><span><?= __('projects.edit') ?></span>
                </a>
                <a href="?route=/projects" class="btn btn-outline-secondary project-action-btn">
                    <i class="fas fa-arrow-left"></i><span><?= __('projects.back_to_list') ?></span>
                </a>
            </div>
        </div>

        <?php if (!empty($project['description'])): ?>
        <div class="alert alert-light border-start border-primary border-4 mb-0 mt-3">
            <h6 class="text-muted mb-2"><i class="fas fa-file-alt"></i> <?= __('projects.description') ?></h6>
            <p class="mb-0"><?= nl2br(htmlspecialchars($project['description'])) ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tab Navigation -->
<ul class="nav nav-tabs mb-4" id="projectTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview" type="button" role="tab">
            <i class="fas fa-info-circle me-2"></i>Γενικά Στοιχεία
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tasks-tab" data-bs-toggle="tab" data-bs-target="#tasks" type="button" role="tab">
            <i class="fas fa-tasks me-2"></i>Εργασίες
            <?php if (!empty($tasksCount)): ?>
                <span class="badge bg-primary rounded-pill ms-1"><?= $tasksCount ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="labor-tab" data-bs-toggle="tab" data-bs-target="#labor" type="button" role="tab">
            <i class="fas fa-hard-hat me-2"></i>Ημερομίσθια
            <?php if (!empty($laborEntries) && count($laborEntries) > 0): ?>
                <?php $totalHmeromisthiaBadge = (int) ceil(array_sum(array_column($laborEntries, 'hours')) / 8); ?>
                <span class="badge bg-primary ms-1"><?= $totalHmeromisthiaBadge ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="materials-tab" data-bs-toggle="tab" data-bs-target="#materials" type="button" role="tab">
            <i class="fas fa-boxes me-2"></i>Υλικά
            <?php if (!empty($materialsSummary) && count($materialsSummary) > 0): ?>
                <span class="badge bg-primary ms-1"><?= count($materialsSummary) ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="photos-tab" data-bs-toggle="tab" data-bs-target="#photos" type="button" role="tab">
            <i class="fas fa-camera me-2"></i>Φωτογραφίες
            <?php if ($totalPhotos > 0): ?>
                <span class="badge bg-primary ms-1"><?= $totalPhotos ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="statistics-tab" data-bs-toggle="tab" data-bs-target="#statistics" type="button" role="tab">
            <i class="fas fa-chart-line me-2"></i>Στατιστικά
        </button>
    </li>
</ul>

<!-- Tab Content -->
<div class="tab-content" id="projectTabContent">
    <!-- Overview Tab -->
    <div class="tab-pane fade show active" id="overview" role="tabpanel" aria-labelledby="overview-tab">
            <div class="row">
                <!-- Left Column -->
                <div class="col-lg-4">
        <!-- Customer Card -->
        <div class="card mb-4 shadow-sm border-0">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-user-tie"></i> <?= __('projects.customer') ?></h5>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="bg-light rounded-circle p-2 me-3">
                        <i class="fas fa-<?= $project['customer_type'] === 'company' ? 'building' : 'user' ?> fa-2x text-primary"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="mb-0">
                            <a href="<?= BASE_URL ?>/customers/<?= $project['customer_slug'] ?>" class="text-decoration-none">
                                <?php
                                if ($project['customer_type'] === 'company' && !empty($project['customer_company_name'])) {
                                    echo htmlspecialchars($project['customer_company_name']);
                                } else {
                                    echo htmlspecialchars($project['customer_first_name'] . ' ' . $project['customer_last_name']);
                                }
                                ?>
                            </a>
                        </h6>
                        <small class="text-muted">
                            <?= $project['customer_type'] === 'company' ? __('customers.company') : __('customers.individual') ?>
                        </small>
                    </div>
                </div>

                <?php if (!empty($project['customer_phone']) || !empty($project['customer_email'])): ?>
                <div class="border-top pt-3">
                    <?php if (!empty($project['customer_phone'])): ?>
                    <div class="mb-2">
                        <a href="tel:<?= htmlspecialchars($project['customer_phone']) ?>" class="btn btn-outline-primary btn-sm w-100">
                            <i class="fas fa-phone"></i> <?= htmlspecialchars($project['customer_phone']) ?>
                        </a>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($project['customer_email'])): ?>
                    <div class="mb-2">
                        <a href="mailto:<?= htmlspecialchars($project['customer_email']) ?>" class="btn btn-outline-info btn-sm w-100">
                            <i class="fas fa-envelope"></i> <?= htmlspecialchars($project['customer_email']) ?>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($project['customer_address'])): ?>
                <div class="border-top pt-3 mt-2">
                    <small class="text-muted">
                        <i class="fas fa-map-marker-alt"></i>
                        <?= nl2br(htmlspecialchars($project['customer_address'])) ?>
                    </small>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Project Details Card -->
        <div class="card mb-4 shadow-sm border-0">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="fas fa-info-circle"></i> <?= __('projects.details') ?></h5>
            </div>
            <div class="card-body">
                <?php if (!empty($project['project_address'])): ?>
                <div class="mb-3 pb-3 border-bottom">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-map-marker-alt text-danger me-2"></i>
                        <small class="text-muted fw-bold"><?= strtoupper(__('projects.project_location')) ?></small>
                    </div>
                    <div class="ps-4"><?= nl2br(htmlspecialchars($project['project_address'])) ?></div>
                </div>
                <?php endif; ?>
                
                <div class="mb-3 pb-3 border-bottom">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-calendar-check text-success me-2"></i>
                        <small class="text-muted fw-bold"><?= strtoupper(__('projects.dates')) ?></small>
                    </div>
                    <div class="ps-4">
                        <div class="mb-1">
                            <small class="text-muted"><?= __('projects.start') ?>:</small>
                            <strong><?= formatDate($project['start_date']) ?></strong>
                        </div>
                        <?php if (!empty($project['completion_date'])): ?>
                        <div>
                            <small class="text-muted"><?= __('projects.completion') ?>:</small>
                            <strong><?= formatDate($project['completion_date']) ?></strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="mb-3 pb-3 border-bottom">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-euro-sign text-success me-2"></i>
                        <small class="text-muted fw-bold"><?= strtoupper(__('projects.cost')) ?></small>
                    </div>
                    <div class="ps-4">
                        <?php 
                        // Calculate real total from summary (materials + labor)
                        $realTotal = ((float)($summary['materials_total'] ?? 0)) + ((float)($summary['labor_total'] ?? 0));
                        ?>
                        <h4 class="mb-0 text-success"><?= formatCurrencyWithVAT($realTotal) ?></h4>
                    </div>
                </div>
                
                <div class="mb-0">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-user-cog text-primary me-2"></i>
                        <small class="text-muted fw-bold"><?= strtoupper(__('projects.technician')) ?></small>
                    </div>
                    <div class="ps-4">
                        <div class="d-flex align-items-center">
                            <div class="bg-light rounded-circle p-2 me-2">
                                <i class="fas fa-user text-primary"></i>
                            </div>
                            <div>
                                <strong><?= htmlspecialchars($project['tech_first_name'] . ' ' . $project['tech_last_name']) ?></strong>
                                <?php if (!empty($project['tech_phone'])): ?>
                                <br><a href="tel:<?= htmlspecialchars($project['tech_phone']) ?>" class="small text-decoration-none">
                                    <i class="fas fa-phone"></i> <?= htmlspecialchars($project['tech_phone']) ?>
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-light">
                <small class="text-muted">
                    <i class="fas fa-user"></i> <?= __('projects.created_by') ?> 
                    <strong><?= htmlspecialchars($project['creator_first_name'] . ' ' . $project['creator_last_name']) ?></strong>
                    <br>
                    <i class="fas fa-clock"></i> <?= formatDate($project['created_at']) ?>
                </small>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="fas fa-bolt"></i> <?= __('projects.quick_actions') ?></h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-2">
                    <a href="?route=/appointments/create&project_id=<?= $project['id'] ?>&customer_id=<?= $project['customer_id'] ?>" 
                       class="btn btn-outline-primary">
                        <i class="fas fa-calendar-plus"></i> <?= __('projects.new_appointment') ?>
                    </a>
                    <a href="?route=/quotes/create&project_id=<?= $project['id'] ?>&customer_id=<?= $project['customer_id'] ?>" 
                       class="btn btn-outline-info">
                        <i class="fas fa-file-invoice"></i> <?= __('projects.new_quote') ?>
                    </a>
                    <a href="?route=/invoices/create&project_id=<?= $project['id'] ?>&customer_id=<?= $project['customer_id'] ?>" 
                       class="btn btn-outline-success">
                        <i class="fas fa-file-invoice-dollar"></i> <?= __('projects.new_invoice') ?>
                    </a>
                </div>
            </div>
        </div>
                </div>

                <!-- Right Column -->
                <div class="col-lg-8">
        <!-- Tasks History Card -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Ιστορικό Εργασιών</h5>
                <a href="<?= BASE_URL ?>/projects/<?= $project['id'] ?>/tasks/add" class="btn btn-light btn-sm">
                    <i class="fas fa-plus me-1"></i>Νέα Εργασία
                </a>
            </div>
            <div class="card-body">
                <div class="row text-center mb-4">
                    <div class="col-md-4">
                        <div class="p-3 bg-light rounded">
                            <i class="fas fa-tasks fa-2x text-primary mb-2"></i>
                            <h3 class="mb-0"><?= $tasksCount ?? 0 ?></h3>
                            <small class="text-muted">Σύνολο Εργασιών</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 bg-light rounded">
                            <i class="fas fa-boxes fa-2x text-warning mb-2"></i>
                            <h3 class="mb-0"><?= formatCurrencyWithVAT((float)($summary['materials_total'] ?? 0)) ?></h3>
                            <small class="text-muted">Κόστος Υλικών</small>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="p-3 bg-light rounded">
                            <i class="fas fa-users fa-2x text-info mb-2"></i>
                            <h3 class="mb-0"><?= formatCurrencyWithVAT((float)($summary['labor_total'] ?? 0)) ?></h3>
                            <small class="text-muted">Κόστος Εργατικών</small>
                        </div>
                    </div>
                </div>
                
                <?php if (empty($tasksCount)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-clipboard-list fa-3x text-muted mb-3"></i>
                        <p class="text-muted">Δεν υπάρχουν εργασίες ακόμα</p>
                        <a href="<?= BASE_URL ?>/projects/<?= $project['id'] ?>/tasks/add" class="btn btn-primary">
                            <i class="fas fa-plus me-1"></i>Δημιουργία Εργασίας
                        </a>
                    </div>
                <?php else: ?>
                    <div class="d-grid gap-2">
                        <button class="btn btn-outline-primary btn-lg" onclick="document.getElementById('tasks-tab').click()">
                            <i class="fas fa-list me-2"></i>Προβολή Όλων των Εργασιών (<?= $tasksCount ?>)
                        </button>
                    </div>
                <?php endif; ?>
            </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Overview Tab -->    <!-- Tasks Tab -->
    <div class="tab-pane fade" id="tasks" role="tabpanel" aria-labelledby="tasks-tab">
        <?php
        // Include the tasks index view
        $isTabView = true; // Flag to indicate we're in a tab context

        // Load other projects for the Move Task modal
        if (!isset($otherProjects)) {
            require_once __DIR__ . '/../../models/Project.php';
            $_pm = new Project();
            $otherProjects = array_values(array_filter($_pm->getAll(), function($p) use ($project) {
                return $p['id'] != $project['id'] && empty($p['deleted_at']);
            }));
            unset($_pm);
        }

        if (file_exists(__DIR__ . '/tasks/index.php')) {
            include __DIR__ . '/tasks/index.php';
        } else {
            ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Το σύστημα εργασιών δεν είναι ακόμα διαθέσιμο.
            </div>
            <?php
        }
        ?>
    </div>
    <!-- End Tasks Tab -->

    <!-- Labor Tab -->
    <div class="tab-pane fade" id="labor" role="tabpanel" aria-labelledby="labor-tab">
        <?php if (!empty($laborEntries)): ?>
            <!-- Export Button -->
            <div class="mb-3 text-end">
                <button onclick="exportLaborToCSV()" class="btn btn-success">
                    <i class="fas fa-file-export me-2"></i>Export CSV
                </button>
            </div>
            <?php
            // Group labor entries by date/date range
            $groupedLabor = [];
            foreach ($laborEntries as $entry) {
                if ($entry['task_type'] === 'single_day') {
                    $dateKey = $entry['task_date'];
                    $dateLabel = date('d/m/Y', strtotime($entry['task_date']));
                } else {
                    $dateKey = $entry['date_from'] . '_to_' . $entry['date_to'];
                    $dateLabel = 'Από ' . date('d/m/Y', strtotime($entry['date_from'])) . ' έως ' . date('d/m/Y', strtotime($entry['date_to']));
                }
                
                if (!isset($groupedLabor[$dateKey])) {
                    $groupedLabor[$dateKey] = [
                        'label' => $dateLabel,
                        'type' => $entry['task_type'],
                        'entries' => []
                    ];
                }
                
                $groupedLabor[$dateKey]['entries'][] = $entry;
            }
            ?>
            
            <!-- Labor Cards in 4 Columns -->
            <div class="row g-3">
                <?php foreach ($groupedLabor as $dateKey => $group): ?>
                    <div class="col-lg-3 col-md-6">
                        <div class="card shadow-sm h-100 border-0">
                            <div class="card-header <?= $group['type'] === 'single_day' ? 'bg-primary' : 'bg-info' ?> text-white">
                                <h6 class="mb-0">
                                    <?php if ($group['type'] === 'single_day'): ?>
                                        <i class="fas fa-calendar-day me-2"></i>
                                    <?php else: ?>
                                        <i class="fas fa-calendar-week me-2"></i>
                                    <?php endif; ?>
                                    <?= $group['label'] ?>
                                </h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <tbody>
                                        <?php 
                                        $totalHours = 0;
                                        foreach ($group['entries'] as $entry): 
                                            $totalHours += $entry['hours'];
                                        ?>
                                            <tr>
                                                <td class="py-2">
                                                    <i class="fas fa-user-hard-hat text-muted me-2"></i>
                                                    <small><?php 
                                                        if (!empty($entry['last_name']) && !empty($entry['first_name'])) {
                                                            echo htmlspecialchars($entry['last_name'] . ' ' . $entry['first_name']);
                                                        } elseif (!empty($entry['technician_name'])) {
                                                            echo htmlspecialchars($entry['technician_name']);
                                                        } else {
                                                            echo 'N/A';
                                                        }
                                                    ?></small>
                                                </td>
                                                <td class="text-end py-2">
                                                    <span class="badge bg-info">
                                                        <?= number_format($entry['hours'], 1) ?>h
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                </div>
                            </div>
                            <div class="card-footer bg-light">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong><i class="fas fa-clock me-1"></i>Σύνολο:</strong>
                                    <span class="badge bg-success fs-6">
                                        <?= number_format($totalHours, 1) ?> ώρες
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Grand Total -->
            <div class="card shadow-sm mt-4 mb-0 border-success" style="background-color: #d1e7dd;">
                <div class="card-body py-3">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h5 class="mb-0 text-success">
                                <i class="fas fa-calculator me-2"></i>Συνολικές Ώρες Έργου
                            </h5>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <h3 class="mb-0">
                                <span class="badge bg-success fs-4">
                                    <?php 
                                    $grandTotal = array_sum(array_column($laborEntries, 'hours'));
                                    echo number_format($grandTotal, 1); 
                                    ?> ώρες
                                </span>
                                <span class="badge bg-primary fs-4 ms-2">
                                    <?= (int) ceil(array_sum(array_column($laborEntries, 'hours')) / 8) ?> ημερομίσθια
                                </span>
                            </h3>
                        </div>
                    </div>
                    <!-- Per-technician breakdown -->
                    <div class="row mt-3">
                        <?php
                        // Build per-tech display: name => [hours, hmeromisthia]
                        $techBreakdown = [];
                        foreach ($laborEntries as $e) {
                            $key = !empty($e['technician_id']) ? 'id_'.$e['technician_id'] : 'tmp_' . ($e['technician_name'] ?: 'other');
                            if (!isset($techBreakdown[$key])) {
                                if (!empty($e['last_name']) && !empty($e['first_name'])) {
                                    $displayName = $e['last_name'] . ' ' . $e['first_name'];
                                } else {
                                    $displayName = !empty($e['technician_name']) ? $e['technician_name'] : 'Άλλος Τεχνικός';
                                }
                                $techBreakdown[$key] = ['name' => $displayName, 'hours' => 0];
                            }
                            $techBreakdown[$key]['hours'] += $e['hours'];
                        }
                        foreach ($techBreakdown as $t):
                            $hmer = ceil($t['hours'] / 8);
                        ?>
                        <div class="col-auto">
                            <small class="text-success">
                                <strong><?= htmlspecialchars($t['name']) ?></strong>:
                                <?= number_format($t['hours'], 1) ?>h = <span class="badge bg-success"><?= $hmer ?></span>
                            </small>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-hard-hat fa-4x text-muted mb-3" style="opacity: 0.3;"></i>
                <h5 class="text-muted">Δεν υπάρχουν ημερομίσθια</h5>
                <p class="text-muted">Προσθέστε εργατικά στις εργασίες του έργου για να τα δείτε εδώ.</p>
                <a href="<?= BASE_URL ?>/projects/<?= $project['id'] ?>/tasks/add" class="btn btn-primary">
                    <i class="fas fa-plus me-2"></i>Δημιουργία Εργασίας
                </a>
            </div>
        <?php endif; ?>
    </div>
    <!-- End Labor Tab -->

    <!-- Materials Tab -->
    <div class="tab-pane fade" id="materials" role="tabpanel" aria-labelledby="materials-tab">
        <!-- Filters Card -->
        <div class="card shadow-sm mb-4 border-0">
            <div class="card-header bg-warning">
                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Φίλτρα Ημερομηνιών</h5>
            </div>
            <div class="card-body">
                <form method="GET" action="" id="materialsFilterForm">
                    <input type="hidden" name="slug" value="<?= htmlspecialchars($project['slug']) ?>">
                    <input type="hidden" name="tab" value="materials">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="materials_date_from" class="form-label">Από Ημερομηνία</label>
                            <input type="date" class="form-control" id="materials_date_from" name="materials_date_from" 
                                   value="<?= htmlspecialchars($_GET['materials_date_from'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-5">
                            <label for="materials_date_to" class="form-label">Έως Ημερομηνία</label>
                            <input type="date" class="form-control" id="materials_date_to" name="materials_date_to" 
                                   value="<?= htmlspecialchars($_GET['materials_date_to'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search me-2"></i>Αναζήτηση
                            </button>
                        </div>
                    </div>
                    <?php if (!empty($_GET['materials_date_from']) || !empty($_GET['materials_date_to'])): ?>
                    <div class="mt-3">
                        <a href="?slug=<?= htmlspecialchars($project['slug']) ?>&tab=materials" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-times me-2"></i>Καθαρισμός Φίλτρων
                        </a>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php if (!empty($materialsSummary)): ?>
            <!-- Export & Delivery Note Scanner Buttons -->
            <div class="d-flex flex-wrap justify-content-md-end gap-2 mb-3">
                <button type="button" class="btn btn-warning fw-semibold flex-fill flex-md-grow-0" onclick="openDeliveryNoteScannerModal()">
                    <i class="fas fa-camera me-2"></i>Σάρωση Δελτίου Αποστολής
                </button>
                <button onclick="exportMaterialsToCSV()" class="btn btn-success flex-fill flex-md-grow-0">
                    <i class="fas fa-file-export me-2"></i>Export CSV
                </button>
            </div>

            <!-- Date Range Info -->
            <?php if (!empty($_GET['materials_date_from']) || !empty($_GET['materials_date_to'])): ?>
            <div class="alert alert-info">
                <i class="fas fa-calendar-alt me-2"></i>
                <strong>Περίοδος:</strong> 
                <?php if (!empty($_GET['materials_date_from'])): ?>
                    Από <?= date('d/m/Y', strtotime($_GET['materials_date_from'])) ?>
                <?php endif; ?>
                <?php if (!empty($_GET['materials_date_to'])): ?>
                    έως <?= date('d/m/Y', strtotime($_GET['materials_date_to'])) ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Materials Summary Table -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-warning">
                    <h5 class="mb-0"><i class="fas fa-boxes me-2"></i>Συγκεντρωτικά Υλικά</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0" id="materialsTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 165px;">Κωδικός</th>
                                    <th>Υλικό</th>
                                    <th class="text-center">Μονάδα Μέτρησης</th>
                                    <th class="text-end">Συνολική Ποσότητα</th>
                                    <th class="text-end">Μέση Τιμή</th>
                                    <th class="text-end">Συνολική Αξία</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $grandTotalValue = 0;
                                foreach ($materialsSummary as $material): 
                                    $totalValue = isset($material['total_value'])
                                        ? (float)$material['total_value']
                                        : ((float)$material['total_quantity'] * (float)$material['avg_price']);
                                    $grandTotalValue += $totalValue;
                                    $occurrences = (int)($material['occurrences'] ?? 1);
                                ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <?php if (!empty($material['product_code'])): ?>
                                                <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($material['product_code']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars($material['name']) ?></strong>
                                            <?php if ($occurrences > 1): ?>
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle ms-1" title="Αυτόματο άθροισμα από <?= $occurrences ?> καταχωρήσεις/δελτία">×<?= $occurrences ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($material['category'])): ?>
                                                <br><small class="text-muted">
                                                    <i class="fas fa-tag fa-xs"></i> <?= htmlspecialchars($material['category']) ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-secondary"><?= htmlspecialchars($material['unit']) ?></span>
                                        </td>
                                        <td class="text-end">
                                            <strong><?= number_format($material['total_quantity'], 2) ?></strong>
                                        </td>
                                        <td class="text-end">
                                            <?= number_format($material['avg_price'], 2) ?> €
                                        </td>
                                        <td class="text-end">
                                            <strong class="text-success"><?= number_format($totalValue, 2) ?> €</strong>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot class="table-light">
                                <tr class="table-success">
                                    <td colspan="5" class="text-end"><strong><i class="fas fa-calculator me-2"></i>ΣΥΝΟΛΟ:</strong></td>
                                    <td class="text-end"><strong class="fs-5 text-success"><?= number_format($grandTotalValue, 2) ?> €</strong></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Materials Detail (by task) -->
            <?php if (!empty($materialsDetail)): ?>
            <div class="card shadow-sm mt-4 border-0">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0"><i class="fas fa-list me-2"></i>Λεπτομέρειες ανά Εργασία</h5>
                </div>
                <div class="card-body">
                    <div class="accordion" id="materialsAccordion">
                        <?php foreach ($materialsDetail as $index => $task): ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="heading<?= $index ?>">
                                <button class="accordion-button flex-wrap gap-2 <?= $index > 0 ? 'collapsed' : '' ?>" type="button" 
                                        data-bs-toggle="collapse" data-bs-target="#collapse<?= $index ?>">
                                    <span><i class="fas fa-calendar-day me-2 text-primary"></i><strong><?= date('d/m/Y', strtotime($task['task_date'])) ?></strong></span>
                                    <span class="text-muted text-break flex-grow-1" style="min-width: 140px;"><?= htmlspecialchars($task['description']) ?></span>
                                    <span class="badge bg-primary ms-auto me-2"><?= count($task['materials']) ?> υλικά</span>
                                </button>
                            </h2>
                            <div id="collapse<?= $index ?>" class="accordion-collapse collapse <?= $index === 0 ? 'show' : '' ?>" 
                                 data-bs-parent="#materialsAccordion">
                                <div class="accordion-body p-0">
                                    <div class="table-responsive">
                                    <table class="table table-sm mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 165px;">Κωδικός</th>
                                                <th>Υλικό</th>
                                                <th class="text-center">Μονάδα</th>
                                                <th class="text-end">Ποσότητα</th>
                                                <th class="text-end">Τιμή</th>
                                                <th class="text-end">Σύνολο</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($task['materials'] as $mat): ?>
                                            <tr>
                                                <td class="text-nowrap">
                                                    <?php if (!empty($mat['product_code'])): ?>
                                                        <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($mat['product_code']) ?></span>
                                                    <?php else: ?>
                                                        <span class="text-muted small">—</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($mat['name']) ?>
                                                </td>
                                                <td class="text-center"><small><?= htmlspecialchars($mat['unit']) ?></small></td>
                                                <td class="text-end"><?= number_format($mat['quantity'], 2) ?></td>
                                                <td class="text-end"><?= number_format($mat['unit_price'], 2) ?> €</td>
                                                <td class="text-end"><strong><?= number_format($mat['subtotal'], 2) ?> €</strong></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-boxes fa-4x text-muted mb-3" style="opacity: 0.3;"></i>
                <h5 class="text-muted">Δεν υπάρχουν υλικά</h5>
                <p class="text-muted">Προσθέστε υλικά στις εργασίες του έργου για να τα δείτε εδώ.</p>
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    <button type="button" class="btn btn-warning fw-semibold" onclick="openDeliveryNoteScannerModal()">
                        <i class="fas fa-camera me-2"></i>Σάρωση Δελτίου Αποστολής
                    </button>
                    <a href="<?= BASE_URL ?>/projects/<?= $project['id'] ?>/tasks/add" class="btn btn-primary">
                        <i class="fas fa-plus me-2"></i>Δημιουργία Εργασίας
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <!-- End Materials Tab -->

    <!-- Photos Tab -->
    <div class="tab-pane fade" id="photos" role="tabpanel" aria-labelledby="photos-tab">
        <?php if ($totalPhotos > 0): ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <strong>Σύνολο: <?= $totalPhotos ?> φωτογραφίες</strong>
                        <span class="ms-3">
                            Πριν: <?= count($projectPhotos['before']) ?> |
                            Κατά τη διάρκεια: <?= count($projectPhotos['during']) ?> |
                            Μετά: <?= count($projectPhotos['after']) ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <?php foreach (['before' => 'Πριν', 'during' => 'Κατά τη διάρκεια', 'after' => 'Μετά'] as $type => $label): ?>
                <?php if (!empty($projectPhotos[$type])): ?>
                    <h4 class="mb-3">
                        <i class="fas fa-camera me-2"></i><?= $label ?>
                        <span class="badge bg-primary"><?= count($projectPhotos[$type]) ?></span>
                    </h4>
                    
                    <div class="row g-3 mb-5">
                        <?php foreach ($projectPhotos[$type] as $photo): ?>
                            <div class="col-md-3 col-sm-6">
                                <div class="card">
                                    <a href="<?= BASE_URL ?>/<?= htmlspecialchars($photo['file_path']) ?>" 
                                       data-lightbox="project-<?= $project['id'] ?>"
                                       data-title="<?= htmlspecialchars($label . ' — ' . $photo['task_description']) ?>"
                                       data-caption="<?= htmlspecialchars($photo['caption'] ?? '') ?>">
                                        <img src="<?= BASE_URL ?>/<?= htmlspecialchars($photo['file_path']) ?>" 
                                             class="card-img-top" 
                                             alt="<?= htmlspecialchars($photo['caption']) ?>"
                                             style="height: 200px; object-fit: cover;">
                                    </a>
                                    <div class="card-body p-2">
                                        <p class="card-text small mb-1">
                                            <strong><?= htmlspecialchars($photo['task_description']) ?></strong>
                                        </p>
                                        <?php if (!empty($photo['caption'])): ?>
                                            <p class="card-text small text-muted mb-0">
                                                <?= htmlspecialchars($photo['caption']) ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-camera fa-4x text-muted mb-3"></i>
                <h5 class="text-muted">Δεν υπάρχουν φωτογραφίες</h5>
                <p class="text-muted">Προσθέστε φωτογραφίες στις εργασίες του έργου για να τις δείτε εδώ.</p>
            </div>
        <?php endif; ?>
    </div>
    <!-- End Photos Tab -->

    <!-- Statistics Tab -->
    <div class="tab-pane fade" id="statistics" role="tabpanel" aria-labelledby="statistics-tab">
        <?php
        // Include the statistics view
        if (file_exists(__DIR__ . '/statistics.php')) {
            include __DIR__ . '/statistics.php';
        } else {
            ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Τα στατιστικά δεν είναι διαθέσιμα.
            </div>
            <?php
        }
        ?>
    </div>
    <!-- End Statistics Tab -->

</div>
<!-- End Tab Content -->



<style>
.card {
    transition: box-shadow 0.2s;
}

.card:hover {
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15) !important;
}

.list-group-item {
    transition: background-color 0.2s;
}

.list-group-item:hover {
    background-color: #f8f9fa;
}
</style>

<script>
function changeStatus(newStatus, projectId) {
    event.preventDefault();
    
    const statusLabels = {
        'new': 'Νέο',
        'in_progress': 'Σε Εξέλιξη',
        'completed': 'Ολοκληρωμένο',
        'invoiced': 'Τιμολογημένο',
        'cancelled': 'Ακυρωμένο'
    };
    
    if (confirm(`Θέλετε να αλλάξετε το status του έργου σε "${statusLabels[newStatus]}";`)) {
        // Create form
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '?route=/projects/update-status';
        
        // Add CSRF token
        const csrfToken = document.createElement('input');
        csrfToken.type = 'hidden';
        csrfToken.name = '<?= CSRF_TOKEN_NAME ?>';
        csrfToken.value = '<?= $_SESSION[CSRF_TOKEN_NAME] ?>';
        form.appendChild(csrfToken);
        
        // Add project ID
        const projectIdInput = document.createElement('input');
        projectIdInput.type = 'hidden';
        projectIdInput.name = 'project_id';
        projectIdInput.value = projectId;
        form.appendChild(projectIdInput);
        
        // Add new status
        const statusInput = document.createElement('input');
        statusInput.type = 'hidden';
        statusInput.name = 'status';
        statusInput.value = newStatus;
        form.appendChild(statusInput);
        
        // Submit form
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<!-- Chart.js for Statistics Tab -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
let statisticsChartsInitialized = false;

// Initialize charts when Statistics tab is shown
document.getElementById('statistics-tab')?.addEventListener('shown.bs.tab', function (e) {
    if (statisticsChartsInitialized) return; // Already initialized
    
    statisticsChartsInitialized = true;
    
    <?php if (!empty($statistics) && $statistics['total_tasks'] > 0): ?>
    // Cost Pie Chart
    const ctxPie = document.getElementById('costPieChart');
    if (ctxPie) {
        new Chart(ctxPie.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Υλικά', 'Εργατικά'],
                datasets: [{
                    data: [<?= $statistics['materials_total'] ?? 0 ?>, <?= $statistics['labor_total'] ?? 0 ?>],
                    backgroundColor: ['#ffc107', '#17a2b8'],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }

    // Weekday Bar Chart
    const ctxWeekday = document.getElementById('weekdayChart');
    if (ctxWeekday) {
        const greekDays = {
            'Monday': 'Δευτέρα',
            'Tuesday': 'Τρίτη',
            'Wednesday': 'Τετάρτη',
            'Thursday': 'Πέμπτη',
            'Friday': 'Παρασκευή',
            'Saturday': 'Σάββατο',
            'Sunday': 'Κυριακή'
        };

        new Chart(ctxWeekday.getContext('2d'), {
            type: 'bar',
            data: {
                labels: Object.keys(greekDays).map(key => greekDays[key]),
                datasets: [{
                    label: 'Εργασίες',
                    data: [
                        <?= $statistics['tasks_by_weekday']['Monday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Tuesday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Wednesday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Thursday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Friday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Saturday'] ?? 0 ?>,
                        <?= $statistics['tasks_by_weekday']['Sunday'] ?? 0 ?>
                    ],
                    backgroundColor: [
                        '#007bff', '#007bff', '#007bff', '#007bff', '#007bff', '#ffc107', '#ffc107'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    }
    <?php endif; ?>
});
</script>

<script>
// Export Labor Data to CSV
function exportLaborToCSV() {
    try {
        const projectName = <?= json_encode($project['title'] ?? 'Project') ?>;
        const laborData = <?= json_encode($laborEntries ?? []) ?>;
        
        if (!laborData || laborData.length === 0) {
            alert('Δεν υπάρχουν δεδομένα για export');
            return;
        }
    
    // CSV Header
    let csv = '\uFEFF'; // BOM for proper Greek character encoding
    csv += 'Ημερομηνία,Τεχνικός,Ώρες\n';
    
    // Add data rows
    laborData.forEach(entry => {
        let dateStr = '';
        if (entry.task_type === 'single_day') {
            const date = new Date(entry.task_date);
            dateStr = date.toLocaleDateString('el-GR');
        } else {
            const dateFrom = new Date(entry.date_from);
            const dateTo = new Date(entry.date_to);
            dateStr = 'Από ' + dateFrom.toLocaleDateString('el-GR') + ' έως ' + dateTo.toLocaleDateString('el-GR');
        }
        
        const userFullName = [entry.last_name, entry.first_name].filter(Boolean).join(' ').trim();
        const technicianName = (userFullName || entry.technician_name || 'Άλλος Τεχνικός').trim().replace(/"/g, '""');
        const hours = parseFloat(entry.hours).toFixed(1);
        
        csv += `"${dateStr}","${technicianName}",${hours}\n`;
    });
    
    // Add total
    const totalHours = laborData.reduce((sum, entry) => sum + parseFloat(entry.hours), 0);
    csv += `\n"ΣΥΝΟΛΟ","",${totalHours.toFixed(1)}\n`;
    
    // Create download link
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    const url = URL.createObjectURL(blob);
    
    const filename = projectName + ' - Ημερομίσθια.csv';
    
    link.setAttribute('href', url);
    link.setAttribute('download', filename);
    link.style.visibility = 'hidden';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    } catch (error) {
        console.error('Export error:', error);
        alert('Σφάλμα κατά το export: ' + error.message);
    }
}

// Export Materials Data to CSV
function exportMaterialsToCSV() {
    try {
        const projectName = <?= json_encode($project['title'] ?? 'Project') ?>;
        const materialsData = <?= json_encode($materialsSummary ?? []) ?>;
        
        if (!materialsData || materialsData.length === 0) {
            alert('Δεν υπάρχουν δεδομένα για export');
            return;
        }
        
        // CSV Header
        let csv = '\uFEFF'; // BOM for proper Greek character encoding
        csv += 'Κωδικός,Υλικό,Μονάδα,Ποσότητα,Μέση Τιμή,Συνολική Αξία,Κατηγορία\n';
        
        let grandTotal = 0;
        
        // Add data rows
        materialsData.forEach(material => {
            const code = (material.product_code || '').replace(/"/g, '""');
            const name = (material.name || '').replace(/"/g, '""');
            const unit = material.unit || '';
            const quantity = parseFloat(material.total_quantity).toFixed(2);
            const avgPrice = parseFloat(material.avg_price).toFixed(2);
            const totalValue = (material.total_value !== undefined
                ? parseFloat(material.total_value)
                : parseFloat(material.total_quantity) * parseFloat(material.avg_price)).toFixed(2);
            const category = material.category || '-';
            
            grandTotal += parseFloat(totalValue);
            
            csv += `"${code}","${name}","${unit}",${quantity},${avgPrice},${totalValue},"${category}"\n`;
        });
        
        // Add grand total
        csv += `\n"ΓΕΝΙΚΟ ΣΥΝΟΛΟ","","","","",${grandTotal.toFixed(2)},""\n`;
        
        // Create download link
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        const url = URL.createObjectURL(blob);
        
        const filename = projectName + ' - Υλικά.csv';
        
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    } catch (error) {
        console.error('Export error:', error);
        alert('Σφάλμα κατά το export: ' + error.message);
    }
}

// Auto-activate materials tab if filter is applied
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    
    if (tab === 'materials') {
        const materialsTab = document.getElementById('materials-tab');
        if (materialsTab) {
            const bsTab = new bootstrap.Tab(materialsTab);
            bsTab.show();
        }
    }
});
</script>

<!-- Bootstrap Tab Fix v5 - Nuclear Option -->
<style>
/* Prevent horizontal viewport scrolling on mobile while keeping sticky/dropdowns working */
@media (max-width: 991.98px) {
  html, body {
    overflow-x: clip !important;
    max-width: 100% !important;
  }
}

.project-hero-card,
#projectTabContent,
#projectTabs {
  max-width: 100%;
}

.project-hero-icon {
  width: 54px;
  height: 54px;
  font-size: 1.4rem;
}

.project-hero-title {
  font-size: 1.5rem;
  line-height: 1.25;
}

.project-hero-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.45rem;
}

.project-action-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
}

@media (max-width: 991.98px) {
  .project-hero-icon {
    width: 42px;
    height: 42px;
    font-size: 1.1rem;
  }

  .project-hero-title {
    font-size: 1.22rem;
  }

  .project-hero-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.45rem;
    width: 100%;
  }

  .project-action-btn,
  .project-status-group {
    width: 100%;
    min-width: 0;
  }

  .project-action-btn {
    font-size: 0.82rem;
    padding: 0.52rem 0.45rem;
    line-height: 1.2;
    white-space: normal;
    text-align: center;
    border-radius: 0.5rem;
  }
}

/* Responsive Tab Bar */
#projectTabs {
  margin: 0 0 1rem 0 !important;
  padding: 0 !important;
  gap: 0.25rem;
}

#projectTabs .nav-link {
  margin-bottom: 0 !important;
}

@media (max-width: 767.98px) {
  #projectTabs {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem !important;
    padding: 0.4rem !important;
    background-color: #f1f5f9;
    border: 1px solid #e2e8f0 !important;
    border-radius: 0.75rem;
    margin-bottom: 1rem !important;
  }

  #projectTabs .nav-item {
    min-width: 0;
  }

  #projectTabs .nav-link {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    font-size: 0.8rem;
    font-weight: 600;
    padding: 0.5rem 0.4rem;
    border-radius: 0.5rem !important;
    border: 1px solid transparent !important;
    background: rgba(255, 255, 255, 0.55);
    color: #475569;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  #projectTabs .nav-link i {
    margin-right: 0.15rem !important;
  }

  #projectTabs .nav-link.active {
    background-color: #ffffff !important;
    color: #0d6efd !important;
    border-color: #cbd5e1 !important;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
  }
}

/* Tab content container - ZERO top gap while keeping bottom space cleanly */
.tab-content,
#projectTabContent {
  margin: 0 !important;
  padding: 0 !important;
  border: none !important;
}

.tab-content > .tab-pane,
#projectTabContent > .tab-pane {
  margin: 0 !important;
  padding: 0 !important;
  border: none !important;
}

.card.mb-4.shadow-sm.border-0 {
  margin-bottom: 1.25rem !important;
}
</style>

<style>
.task-selection-chevron {
    transition: transform 0.2s ease;
}
[aria-expanded="true"] .task-selection-chevron {
    transform: rotate(180deg);
}
</style>

<?php
if (!isset($reportTaskOptions)) {
    require_once __DIR__ . '/../../models/ProjectTask.php';
    $_ptm = new ProjectTask();
    $reportTaskOptions = $_ptm->getByProject($project['id'], []);
    unset($_ptm);
    // Match the PDF's own task ordering (oldest first, by task_date / date_from)
    // so checking/unchecking here lines up with the order tasks appear in the report.
    usort($reportTaskOptions, function($a, $b) {
        $aDate = (($a['task_type'] ?? 'single_day') === 'date_range') ? ($a['date_from'] ?? '') : ($a['task_date'] ?? '');
        $bDate = (($b['task_type'] ?? 'single_day') === 'date_range') ? ($b['date_from'] ?? '') : ($b['task_date'] ?? '');
        return strcmp($aDate, $bDate);
    });
}
?>

<!-- Report Modal -->
<div class="modal fade" id="reportModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="fas fa-file-pdf me-2"></i><?= __('projects.project_report') ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="<?= BASE_URL ?>/projects/report/<?= $project['id'] ?>" method="POST" id="reportForm" target="_blank">
                <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= $this->generateCsrfToken() ?>">
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        <?= __('projects.report_filters') ?>
                    </div>

                    <div class="mb-3">
                        <label for="report_subtitle" class="form-label"><strong>Υπότιτλος Αναφοράς (προαιρετικό)</strong></label>
                        <input type="text" class="form-control" id="report_subtitle" name="report_subtitle" placeholder="π.χ. Γραφεία" maxlength="80">
                        <small class="text-muted" id="reportNamePreview">Τίτλος αναφοράς: <?= htmlspecialchars($project['title']) ?></small>
                    </div>

                    <hr>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="allDatesCheck" checked onchange="toggleDateInputs()">
                        <label class="form-check-label" for="allDatesCheck">
                            <strong><?= __('projects.all_dates') ?></strong>
                        </label>
                    </div>
                    
                    <div id="dateInputs" style="display: none;">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="from_date" class="form-label"><?= __('projects.from_date') ?></label>
                                <input type="date" class="form-control" id="from_date" name="from_date">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="to_date" class="form-label"><?= __('projects.to_date') ?></label>
                                <input type="date" class="form-control" id="to_date" name="to_date">
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <a href="#taskSelectionCollapse" class="text-decoration-none text-body"
                               data-bs-toggle="collapse" role="button"
                               aria-expanded="false" aria-controls="taskSelectionCollapse">
                                <strong>Επιλογή Εργασιών</strong>
                                <i class="fas fa-chevron-down ms-1 small task-selection-chevron"></i>
                            </a>
                            <?php if (!empty($reportTaskOptions)): ?>
                            <div>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="selectAllTasksBtn">Επιλογή Όλων</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="selectNoneTasksBtn">Καμία</button>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="collapse" id="taskSelectionCollapse">
                            <?php if (empty($reportTaskOptions)): ?>
                                <div class="text-muted small">Το έργο δεν έχει καταχωρημένες εργασίες.</div>
                            <?php else: ?>
                                <div id="reportTasksList" style="max-height: 220px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 6px; padding: 10px;">
                                    <?php require_once __DIR__ . '/../../helpers/greek_weekday.php'; ?>
                                    <?php foreach ($reportTaskOptions as $rto):
                                        if (($rto['task_type'] ?? 'single_day') === 'date_range' && !empty($rto['date_from']) && !empty($rto['date_to'])) {
                                            $rtoFromTs = strtotime($rto['date_from']);
                                            $rtoToTs = strtotime($rto['date_to']);
                                            $rtoDisplayDate = date('d/m/Y', $rtoFromTs) . ' (' . getGreekWeekday($rtoFromTs) . ') έως ' . date('d/m/Y', $rtoToTs) . ' (' . getGreekWeekday($rtoToTs) . ')';
                                        } else {
                                            $rtoTs = strtotime($rto['task_date'] ?? $rto['date_from'] ?? 'now');
                                            $rtoDisplayDate = date('d/m/Y', $rtoTs) . ' (' . getGreekWeekday($rtoTs) . ')';
                                        }
                                    ?>
                                    <div class="form-check report-task-row"
                                         data-type="<?= htmlspecialchars($rto['task_type'] ?? 'single_day') ?>"
                                         data-date="<?= htmlspecialchars($rto['task_date'] ?? '') ?>"
                                         data-date-from="<?= htmlspecialchars($rto['date_from'] ?? '') ?>"
                                         data-date-to="<?= htmlspecialchars($rto['date_to'] ?? '') ?>">
                                        <input class="form-check-input report-task-checkbox" type="checkbox"
                                               name="task_ids[]" value="<?= (int)$rto['id'] ?>" checked>
                                        <label class="form-check-label">
                                            <?= htmlspecialchars($rtoDisplayDate) ?> — <?= htmlspecialchars($rto['description']) ?>
                                        </label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted" id="reportTasksCounter"></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <hr>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="hideLaborPricesCheck" name="hide_labor_prices" value="1">
                        <label class="form-check-label" for="hideLaborPricesCheck">
                            <strong>Απόκρυψη Τιμών Εργατικών</strong>
                            <br>
                            <small class="text-muted">Ωρομίσθια και κόστη εργατικών δεν θα εμφανίζονται</small>
                        </label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="hideMaterialsPricesCheck" name="hide_materials_prices" value="1">
                        <label class="form-check-label" for="hideMaterialsPricesCheck">
                            <strong>Απόκρυψη Τιμών Υλικών</strong>
                            <br>
                            <small class="text-muted">Τιμές και κόστη υλικών δεν θα εμφανίζονται</small>
                        </label>
                    </div>
                    
                    <hr>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Περιεχόμενο Αναφοράς</strong></label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="report_content" id="contentBoth" value="both" checked>
                            <label class="form-check-label" for="contentBoth">
                                Υλικά & Εργατικά
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="report_content" id="contentMaterials" value="materials">
                            <label class="form-check-label" for="contentMaterials">
                                Μόνο Υλικά
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="report_content" id="contentLabor" value="labor">
                            <label class="form-check-label" for="contentLabor">
                                Μόνο Εργατικά
                            </label>
                        </div>
                        <small class="text-muted">Επιλέξτε ποια στοιχεία θα εμφανίζονται στην αναφορά</small>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="showTasksCheck" name="show_tasks" value="1" checked>
                        <label class="form-check-label" for="showTasksCheck">
                            <strong>Εμφάνιση Εργασιών</strong>
                            <br>
                            <small class="text-muted">Πίνακας εργασιών με ημερομηνίες και περιγραφές</small>
                        </label>
                    </div>

                    <div class="form-check mb-3 ms-3">
                        <input class="form-check-input" type="checkbox" id="showTechnicianNamesCheck" name="show_technician_names" value="1">
                        <label class="form-check-label" for="showTechnicianNamesCheck">
                            <strong>Ονόματα τεχνικών ανά εργασία</strong>
                            <br>
                            <small class="text-muted">Σε κάθε ημέρα εμφανίζονται τα ονόματα των τεχνικών σε διπλανή στήλη, αντί για απλό αριθμό. Αν οι «Εργασίες» είναι κλειστές, βγαίνει πίνακας ημερομηνία / τεχνικός / ώρες / ημερομίσθια χωρίς περιγραφές (ισχύει όταν περιλαμβάνονται Εργατικά)</small>
                        </label>
                    </div>

                    <div id="projectTotalWrapper" class="mb-3" style="display:none;">
                        <hr>
                        <label for="project_total" class="form-label"><strong>Σύνολο Έργου</strong></label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="project_total" name="project_total" min="0" step="0.01" placeholder="π.χ. 1500.00">
                            <span class="input-group-text">€ (χωρίς ΦΠΑ)</span>
                        </div>
                        <small class="text-muted">Αν συμπληρωθεί, εμφανίζεται κάρτα στο τέλος της αναφοράς</small>
                    </div>

                    <hr>

                    <div class="mb-3">
                        <label for="report_notes" class="form-label"><strong><?= __('projects.report_notes') ?></strong></label>
                        <textarea class="form-control" id="report_notes" name="report_notes" rows="4" placeholder="<?= __('projects.report_notes_placeholder') ?>"></textarea>
                        <small class="text-muted"><?= __('projects.report_notes_description') ?></small>
                    </div>
                    
                    <hr>
                    
                    <div class="mb-3">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="sendByEmailCheck" name="send_by_email" value="1" onchange="toggleEmailInput()">
                            <label class="form-check-label" for="sendByEmailCheck">
                                <strong><i class="fas fa-envelope me-1"></i> Αποστολή με Email</strong>
                            </label>
                        </div>
                        <div id="emailInputs" style="display: none;">
                            <div class="mb-3">
                                <label for="recipient_email" class="form-label">Email Παραλήπτη *</label>
                                <input type="email" class="form-control" id="recipient_email" name="recipient_email" placeholder="example@email.com">
                                <small class="text-muted">Γράψε το email για αποστολή της αναφοράς</small>
                            </div>
                            <div class="mb-3">
                                <label for="email_subject" class="form-label">Θέμα Email</label>
                                <input type="text" class="form-control" id="email_subject" name="email_subject" value="Αναφορά Έργου - <?= htmlspecialchars($project['title'] ?? '') ?>">
                            </div>
                            <div class="mb-3">
                                <label for="email_message" class="form-label">Μήνυμα Email</label>
                                <textarea class="form-control" id="email_message" name="email_message" rows="3">Αγαπητέ/ή,

Σας αποστέλλουμε την αναφορά του έργου "<?= htmlspecialchars($project['title'] ?? '') ?>".

Με εκτίμηση,
Η Ομάδα ECOWATT</textarea>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="send_copy_to_me" name="send_copy_to_me" value="1">
                                <label class="form-check-label" for="send_copy_to_me">
                                    Αποστολή αντιγράφου σε μένα
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times"></i> <?= __('common.cancel') ?>
                    </button>
                    <button type="submit" class="btn btn-info" id="submitReportBtn">
                        <i class="fas fa-file-pdf"></i> <?= __('projects.generate_report') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleDateInputs() {
    const allDatesCheck = document.getElementById('allDatesCheck');
    const dateInputs = document.getElementById('dateInputs');
    const fromDate = document.getElementById('from_date');
    const toDate = document.getElementById('to_date');
    
    if (allDatesCheck.checked) {
        dateInputs.style.display = 'none';
        fromDate.value = '';
        toDate.value = '';
        fromDate.removeAttribute('required');
        toDate.removeAttribute('required');
    } else {
        dateInputs.style.display = 'block';
        fromDate.setAttribute('required', 'required');
        toDate.setAttribute('required', 'required');
    }
}

function toggleProjectTotal() {
    const isMaterialsOnly = document.getElementById('contentMaterials').checked;
    const hideMaterialsPrices = document.getElementById('hideMaterialsPricesCheck').checked;
    const wrapper = document.getElementById('projectTotalWrapper');
    if (isMaterialsOnly && hideMaterialsPrices) {
        wrapper.style.display = 'block';
    } else {
        wrapper.style.display = 'none';
        document.getElementById('project_total').value = '';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input[name="report_content"]').forEach(function(r) {
        r.addEventListener('change', toggleProjectTotal);
    });
    document.getElementById('hideMaterialsPricesCheck').addEventListener('change', toggleProjectTotal);
});

function toggleEmailInput() {
    const sendByEmailCheck = document.getElementById('sendByEmailCheck');
    const emailInputs = document.getElementById('emailInputs');
    const recipientEmail = document.getElementById('recipient_email');
    const submitBtn = document.getElementById('submitReportBtn');
    const reportForm = document.getElementById('reportForm');
    
    if (sendByEmailCheck.checked) {
        emailInputs.style.display = 'block';
        recipientEmail.setAttribute('required', 'required');
        submitBtn.innerHTML = '<i class="fas fa-envelope"></i> Αποστολή με Email';
        submitBtn.classList.remove('btn-info');
        submitBtn.classList.add('btn-success');
        // Remove target="_blank" for email sending (stay in same page)
        reportForm.removeAttribute('target');
    } else {
        emailInputs.style.display = 'none';
        recipientEmail.removeAttribute('required');
        recipientEmail.value = '';
        submitBtn.innerHTML = '<i class="fas fa-file-pdf"></i> <?= __("projects.generate_report") ?>';
        submitBtn.classList.remove('btn-success');
        submitBtn.classList.add('btn-info');
        // Set target="_blank" for PDF download (open in new tab)
        reportForm.setAttribute('target', '_blank');
    }
}

function getReportTaskRows() {
    return Array.prototype.slice.call(document.querySelectorAll('.report-task-row'));
}

function normalizeReportDateToYmd(val) {
    if (!val) return '';
    val = String(val).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(val)) {
        return val;
    }
    var m = val.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
    if (m) {
        var day = m[1].padStart(2, '0');
        var month = m[2].padStart(2, '0');
        return m[3] + '-' + month + '-' + day;
    }
    return '';
}

function taskRowMatchesDateFilter(row, allDates, fromDate, toDate) {
    var fromYmd = normalizeReportDateToYmd(fromDate);
    var toYmd = normalizeReportDateToYmd(toDate);
    if (allDates || !fromYmd || !toYmd) {
        return true;
    }
    var type = row.getAttribute('data-type');
    if (type === 'date_range') {
        var dFrom = normalizeReportDateToYmd(row.getAttribute('data-date-from'));
        var dTo = normalizeReportDateToYmd(row.getAttribute('data-date-to'));
        if (!dFrom || !dTo) return false;
        return dFrom <= toYmd && dTo >= fromYmd;
    }
    var d = normalizeReportDateToYmd(row.getAttribute('data-date'));
    if (!d) return false;
    return d >= fromYmd && d <= toYmd;
}

function updateTaskVisibility() {
    var allDatesCheck = document.getElementById('allDatesCheck');
    var fromDateEl = document.getElementById('from_date');
    var toDateEl = document.getElementById('to_date');
    var allDates = allDatesCheck.checked;
    var fromDate = fromDateEl.value;
    var toDate = toDateEl.value;

    getReportTaskRows().forEach(function(row) {
        var visible = taskRowMatchesDateFilter(row, allDates, fromDate, toDate);
        row.style.display = visible ? '' : 'none';
    });
    updateTaskCounter();
}

function updateTaskCounter() {
    var counter = document.getElementById('reportTasksCounter');
    if (!counter) return;
    var rows = getReportTaskRows();
    var visibleRows = rows.filter(function(row) { return row.style.display !== 'none'; });
    var checkedVisible = visibleRows.filter(function(row) {
        return row.querySelector('.report-task-checkbox').checked;
    });
    counter.textContent = checkedVisible.length + ' από ' + visibleRows.length + ' εργασίες επιλεγμένες';
}

document.addEventListener('DOMContentLoaded', function() {
    var allDatesCheck = document.getElementById('allDatesCheck');
    var fromDateEl = document.getElementById('from_date');
    var toDateEl = document.getElementById('to_date');

    if (allDatesCheck) allDatesCheck.addEventListener('change', updateTaskVisibility);
    if (fromDateEl) {
        fromDateEl.addEventListener('change', updateTaskVisibility);
        fromDateEl.addEventListener('input', updateTaskVisibility);
    }
    if (toDateEl) {
        toDateEl.addEventListener('change', updateTaskVisibility);
        toDateEl.addEventListener('input', updateTaskVisibility);
    }

    getReportTaskRows().forEach(function(row) {
        row.querySelector('.report-task-checkbox').addEventListener('change', updateTaskCounter);
    });

    updateTaskVisibility();

    var selectAllBtn = document.getElementById('selectAllTasksBtn');
    var selectNoneBtn = document.getElementById('selectNoneTasksBtn');
    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', function() {
            getReportTaskRows().forEach(function(row) {
                if (row.style.display !== 'none') {
                    row.querySelector('.report-task-checkbox').checked = true;
                }
            });
            updateTaskCounter();
        });
    }
    if (selectNoneBtn) {
        selectNoneBtn.addEventListener('click', function() {
            getReportTaskRows().forEach(function(row) {
                if (row.style.display !== 'none') {
                    row.querySelector('.report-task-checkbox').checked = false;
                }
            });
            updateTaskCounter();
        });
    }

    var reportForm = document.getElementById('reportForm');
    reportForm.addEventListener('submit', function(e) {
        updateTaskVisibility();
        var rows = getReportTaskRows();
        if (rows.length === 0) {
            return; // project has no tasks at all — nothing to guard
        }
        var visibleChecked = rows.filter(function(row) {
            return row.style.display !== 'none' && row.querySelector('.report-task-checkbox').checked;
        });
        if (visibleChecked.length === 0) {
            e.preventDefault();
            alert('Επιλέξτε τουλάχιστον μία εργασία για την αναφορά.');
        }
    });
});

document.addEventListener('DOMContentLoaded', function() {
    var subtitleInput = document.getElementById('report_subtitle');
    var preview = document.getElementById('reportNamePreview');
    var baseTitle = <?= json_encode($project['title']) ?>;
    var emailSubjectInput = document.getElementById('email_subject');
    var emailSubjectEditedManually = false;

    if (emailSubjectInput) {
        emailSubjectInput.addEventListener('input', function() {
            emailSubjectEditedManually = true;
        });
    }

    if (subtitleInput && preview) {
        subtitleInput.addEventListener('input', function() {
            var suffix = subtitleInput.value.trim();
            var combinedName = suffix !== '' ? baseTitle + ' - ' + suffix : baseTitle;
            preview.textContent = 'Τίτλος αναφοράς: ' + combinedName;
            if (emailSubjectInput && !emailSubjectEditedManually) {
                emailSubjectInput.value = 'Αναφορά Έργου - ' + combinedName;
            }
        });
    }
});


</script>

<style>
.tab-content::before,
.tab-content::after {
  display: none !important;
}
</style>
<?php include __DIR__ . '/_delivery_note_scanner_modal.php'; ?>