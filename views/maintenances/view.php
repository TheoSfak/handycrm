<?php $pageTitle = __('maintenances.view'); ?>

<div class="container-fluid py-1">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center py-1">
                    <h6 class="mb-0"><i class="fas fa-eye"></i> <?= __('maintenances.view_maintenance') ?></h6>
                    <div>
                        <a href="<?= BASE_URL ?>/maintenances/edit/<?= $maintenance['id'] ?>" class="btn btn-warning btn-sm">
                            <i class="fas fa-edit"></i> <?= __('maintenances.edit') ?>
                        </a>
                        <a href="<?= BASE_URL ?>/maintenances" class="btn btn-secondary btn-sm">
                            <i class="fas fa-arrow-left"></i> <?= __('common.back') ?>
                        </a>
                    </div>
                </div>
                <div class="card-body py-1">
                    
                    <!-- Export & Action Buttons -->
                    <div class="row mb-2">
                        <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                            <div class="btn-group">
                                <a href="<?= BASE_URL ?>/maintenances/exportPDF/<?= $maintenance['id'] ?>" class="btn btn-primary btn-sm" target="_blank">
                                    <i class="fas fa-file-word"></i> <?= __('maintenances.issue_certificate') ?>
                                </a>
                                <a href="<?= BASE_URL ?>/maintenances/exportReportPDF/<?= $maintenance['id'] ?>" class="btn btn-danger btn-sm" target="_blank">
                                    <i class="fas fa-file-pdf"></i> Έκδοση PDF
                                </a>
                                <a href="<?= BASE_URL ?>/maintenances/exportExcel/<?= $maintenance['id'] ?>" class="btn btn-success btn-sm">
                                    <i class="fas fa-file-excel"></i> <?= __('maintenances.export_maintenance_report') ?>
                                </a>
                                <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#sendEmailModal">
                                    <i class="fas fa-envelope"></i> <?= __('maintenances.send_by_email', 'Αποστολή με Email') ?>
                                </button>
                            </div>

                            <a href="<?= BASE_URL ?>/maintenances/create?renew_id=<?= $maintenance['id'] ?>" 
                               class="btn btn-success btn-sm btn-renew"
                               data-id="<?= $maintenance['id'] ?>"
                               data-customer="<?= htmlspecialchars($maintenance['customer_name'], ENT_QUOTES) ?>"
                               data-date="<?= $maintenance['maintenance_date'] ?>">
                                <i class="fas fa-arrow-right me-1"></i> Δήλωση Επόμενης Χρονιάς (Ανανέωση)
                            </a>

                            <?php if (!empty($isAdmin)): ?>
                                <button type="button" 
                                        class="btn btn-outline-warning btn-sm" 
                                        onclick="openTransferModal(<?= (int)$maintenance['id'] ?>, '<?= htmlspecialchars($maintenance['customer_name'], ENT_QUOTES) ?>', '<?= date('d/m/Y', strtotime($maintenance['maintenance_date'])) ?>', true)"
                                        title="Αποδέσμευση ή Μεταφορά σε άλλο εργοστάσιο">
                                    <i class="fas fa-exchange-alt me-1"></i> Αποδέσμευση / Μεταφορά
                                </button>
                                <button type="button" 
                                        class="btn btn-outline-danger btn-sm" 
                                        onclick="confirmDeleteHistory(<?= (int)$maintenance['id'] ?>, '<?= date('d/m/Y', strtotime($maintenance['maintenance_date'])) ?>', '<?= htmlspecialchars($maintenance['customer_name'], ENT_QUOTES) ?>', true)"
                                        title="Διαγραφή Συντήρησης">
                                    <i class="fas fa-trash me-1"></i> Διαγραφή
                                </button>
                            <?php endif; ?>

                            <?php if (empty($maintenance['is_renewed'])): ?>
                                <form method="POST" action="<?= BASE_URL ?>/maintenances/mark-renewed/<?= $maintenance['id'] ?>" class="d-inline" onsubmit="return confirm('Σίγουρα θέλετε να σημειώσετε αυτή τη συντήρηση ως ολοκληρωμένη/ανανεωμένη;');">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm" title="Σήμανση ότι έχει εκτελεστεί η επόμενη συντήρηση">
                                        <i class="fas fa-check-circle me-1"></i> Σήμανση ως Ανανεωμένη
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="badge bg-secondary p-2">
                                    <i class="fas fa-check-circle text-success me-1"></i> Ανανεώθηκε
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <hr class="my-1">

                    <!-- Section 1: Customer Info -->
                    <h6 class="mb-1 text-primary"><i class="fas fa-user"></i> <?= __('customers.customer_info') ?></h6>
                    <div class="row mb-1">
                        <div class="col-md-6">
                            <strong><?= __('maintenances.customer_name') ?>:</strong>
                            <span><?= htmlspecialchars($maintenance['customer_name']) ?></span>
                        </div>
                        <div class="col-md-6">
                            <strong><?= __('maintenances.phone') ?>:</strong>
                            <span><?= htmlspecialchars($maintenance['phone'] ?? '-') ?></span>
                        </div>
                    </div>
                    <div class="row mb-1">
                        <div class="col-md-6">
                            <strong><?= __('maintenances.address') ?>:</strong>
                            <span><?= htmlspecialchars($maintenance['address'] ?? '-') ?></span>
                        </div>
                        <div class="col-md-6">
                            <strong><?= __('maintenances.other_details') ?>:</strong>
                            <span><?= nl2br(htmlspecialchars($maintenance['other_details'] ?? '-')) ?></span>
                        </div>
                    </div>
                    <hr class="my-1">

                    <!-- Section 2: Maintenance Info -->
                    <h6 class="mb-1 text-primary"><i class="fas fa-calendar"></i> <?= __('maintenances.maintenance_info') ?></h6>
                    <div class="row mb-1">
                        <div class="col-md-4">
                            <strong><?= __('maintenances.maintenance_date') ?>:</strong>
                            <span><?= date('d/m/Y', strtotime($maintenance['maintenance_date'])) ?></span>
                        </div>
                        <div class="col-md-4">
                            <strong><?= __('maintenances.next_maintenance_date') ?>:</strong>
                            <?php if (!empty($maintenance['is_renewed'])): ?>
                                <span class="badge bg-secondary">
                                    <?= date('d/m/Y', strtotime($maintenance['next_maintenance_date'])) ?>
                                </span>
                                <small class="text-muted d-block"><i class="fas fa-check-circle text-success me-1"></i>Ανανεώθηκε από νεότερη συντήρηση</small>
                            <?php else: ?>
                                <?php
                                $nextDate = new DateTime($maintenance['next_maintenance_date']);
                                $today = new DateTime();
                                $interval = $today->diff($nextDate);
                                $daysUntil = $interval->days;
                                $isUpcoming = !$interval->invert && $daysUntil <= 30;
                                $isPast = $interval->invert;
                                ?>
                                <span class="badge bg-<?= $isPast ? 'danger' : ($isUpcoming ? 'warning' : 'success') ?>">
                                    <?= date('d/m/Y', strtotime($maintenance['next_maintenance_date'])) ?>
                                </span>
                                <?php if ($isPast): ?>
                                    <small class="text-danger d-block">⚠️ <?= __('maintenances.overdue_label') ?></small>
                                <?php elseif ($isUpcoming): ?>
                                    <small class="text-warning d-block">⏰ <?= __('maintenances.in_days', ['days' => $daysUntil]) ?></small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <strong><i class="fas fa-user-cog"></i> Υπεύθυνος Τεχνικός:</strong>
                            <span class="badge bg-primary"><?= htmlspecialchars($maintenance['created_by_name'] ?? 'N/A') ?></span>
                        </div>
                    </div>
                    
                    <!-- Additional Technicians -->
                    <?php 
                    if (!empty($maintenance['additional_technicians'])):
                        $additionalTechs = json_decode($maintenance['additional_technicians'], true);
                        if (!empty($additionalTechs)):
                            // Get technician names
                            $userModel = new User();
                            $techNames = [];
                            foreach ($additionalTechs as $techId) {
                                $tech = $userModel->find($techId);
                                if ($tech) {
                                    $techNames[] = $tech['first_name'] . ' ' . $tech['last_name'];
                                }
                            }
                            if (!empty($techNames)):
                    ?>
                    <div class="row mb-1">
                        <div class="col-md-12">
                            <strong><i class="fas fa-users"></i> Επιπλέον Τεχνικοί:</strong>
                            <?php foreach ($techNames as $name): ?>
                                <span class="badge bg-info me-1"><?= htmlspecialchars($name) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php 
                            endif;
                        endif;
                    endif; 
                    ?>

                    <!-- History Timeline Box -->
                    <?php if (!empty($history) && count($history) >= 1): ?>
                    <div class="card bg-light border mb-2 mt-2 shadow-sm">
                        <div class="card-header bg-white py-1 px-3 d-flex justify-content-between align-items-center">
                            <span class="fw-bold text-primary" style="font-size: 0.85rem;">
                                <i class="fas fa-history me-1"></i> Ιστορικό Ετήσιων Συντηρήσεων (<?= count($history) ?>)
                            </span>
                            <small class="text-muted"><?= htmlspecialchars($maintenance['customer_name']) ?></small>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0" style="font-size: 0.82rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Ημερομηνία Συντήρησης</th>
                                            <th>Επόμενη Προγραμματισμένη</th>
                                            <th>Τεχνικός</th>
                                            <th>Κατάσταση</th>
                                            <th class="text-end">Ενέργεια</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $h): ?>
                                            <tr class="<?= !empty($h['is_current']) ? 'table-primary fw-semibold' : '' ?>">
                                                <td>
                                                    <i class="fas fa-calendar-day me-1 text-muted"></i>
                                                    <?= date('d/m/Y', strtotime($h['maintenance_date'])) ?>
                                                    <?php if (!empty($h['is_current'])): ?>
                                                        <span class="badge bg-primary ms-1" style="font-size: 0.68rem;">Τρέχουσα</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= date('d/m/Y', strtotime($h['next_maintenance_date'])) ?></td>
                                                <td><?= htmlspecialchars($h['technician_name'] ?? '-') ?></td>
                                                <td>
                                                    <?php if (!empty($h['is_renewed'])): ?>
                                                        <span class="badge bg-secondary"><i class="fas fa-check-circle me-1"></i>Ανανεώθηκε</span>
                                                    <?php else: ?>
                                                        <?php 
                                                        $hNext = new DateTime($h['next_maintenance_date']);
                                                        $hDiff = (new DateTime())->diff($hNext);
                                                        $hOverdue = $hDiff->invert;
                                                        ?>
                                                        <span class="badge bg-<?= $hOverdue ? 'danger' : 'success' ?>">
                                                            <?= $hOverdue ? 'Εκκρεμεί / Ληξιπρόθεσμη' : 'Ενεργή' ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <div class="btn-group btn-group-sm">
                                                        <?php if (empty($h['is_current'])): ?>
                                                            <a href="<?= BASE_URL ?>/maintenances/view/<?= $h['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size: 0.75rem;" title="Προβολή">
                                                                <i class="fas fa-eye me-1"></i>Προβολή
                                                            </a>
                                                        <?php else: ?>
                                                            <span class="badge bg-light text-dark border align-self-center py-1 px-2" style="font-size: 0.75rem;">Ανοιχτή</span>
                                                        <?php endif; ?>

                                                        <?php if (!empty($isAdmin)): ?>
                                                            <button type="button" 
                                                                    class="btn btn-outline-warning btn-sm py-0 px-2 ms-1" 
                                                                    style="font-size: 0.75rem;" 
                                                                    onclick="openTransferModal(<?= (int)$h['id'] ?>, '<?= htmlspecialchars($h['customer_name'], ENT_QUOTES) ?>', '<?= date('d/m/Y', strtotime($h['maintenance_date'])) ?>', <?= !empty($h['is_current']) ? 'true' : 'false' ?>)"
                                                                    title="Αποδέσμευση ή Μεταφορά σε άλλο εργοστάσιο">
                                                                <i class="fas fa-exchange-alt"></i>
                                                            </button>
                                                            <button type="button" 
                                                                    class="btn btn-outline-danger btn-sm py-0 px-2 ms-1" 
                                                                    style="font-size: 0.75rem;" 
                                                                    onclick="confirmDeleteHistory(<?= (int)$h['id'] ?>, '<?= date('d/m/Y', strtotime($h['maintenance_date'])) ?>', '<?= htmlspecialchars($h['customer_name'], ENT_QUOTES) ?>', <?= !empty($h['is_current']) ? 'true' : 'false' ?>)"
                                                                    title="Διαγραφή">
                                                                <i class="fas fa-trash"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <hr class="my-1">

                    <!-- Section 3: Transformers Data -->
                    <?php
                    // Parse transformers data from JSON or fall back to legacy fields
                    $transformers = [];
                    if (!empty($maintenance['transformers_data'])) {
                        $transformers = json_decode($maintenance['transformers_data'], true);
                    }
                    
                    // Make transformersData available for photo indexing
                    $transformersData = $transformers;
                    
                    // Fallback to legacy single transformer fields
                    if (empty($transformers)) {
                        $transformers = [[
                            'power' => $maintenance['transformer_power'],
                            'type' => $maintenance['transformer_type'] ?? 'oil', // Include type from legacy field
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
                    ?>

                    <h6 class="mb-1 text-primary">
                        <i class="fas fa-bolt"></i> <?= __('maintenances.transformers') ?> 
                        <span class="badge bg-info"><?= count($transformers) ?></span>
                    </h6>

                    <?php foreach ($transformers as $index => $transformer): ?>
                    <div class="card mb-1 border-primary">
                        <div class="card-header bg-primary text-white py-1">
                            <h6 class="mb-0 small"><i class="fas fa-bolt"></i> <?= str_replace('{number}', $index + 1, __('maintenances.transformer_number')) ?></h6>
                        </div>
                        <div class="card-body py-1">
                            <!-- Transformer Power and Type -->
                            <div class="row mb-1">
                                <div class="col-md-8">
                                    <strong><?= __('maintenances.transformer_power') ?>:</strong>
                                    <span class="text-info"><?= htmlspecialchars($transformer['power']) ?> kVA</span>
                                </div>
                                <div class="col-md-4">
                                    <strong><?= __('maintenances.transformer_type') ?>:</strong>
                                    <?php 
                                    $type = $transformer['type'] ?? 'oil';
                                    $typeLabel = $type === 'dry' ? __('maintenances.dry_type') : __('maintenances.oil_type');
                                    $badgeClass = $type === 'dry' ? 'bg-warning' : 'bg-info';
                                    ?>
                                    <span class="badge <?= $badgeClass ?>"><?= $typeLabel ?></span>
                                </div>
                            </div>

                            <!-- Measurements in single row to save space -->
                            <div class="row mb-1">
                                <div class="col-md-4">
                                    <strong><?= __('maintenances.insulation_measurements') ?>:</strong>
                                    <div class="bg-light p-1 rounded small text-truncate" style="max-height: 40px; overflow-y: auto;">
                                        <?= nl2br(htmlspecialchars($transformer['insulation'])) ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <strong><?= __('maintenances.coil_resistance_measurements') ?>:</strong>
                                    <div class="bg-light p-1 rounded small text-truncate" style="max-height: 40px; overflow-y: auto;">
                                        <?= nl2br(htmlspecialchars($transformer['coil_resistance'])) ?>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <strong><?= __('maintenances.grounding_measurement') ?>:</strong>
                                    <span class="small"><?= htmlspecialchars($transformer['grounding']) ?> Ω</span>
                                </div>
                            </div>

                            <!-- Oil Breakdown (only for oil type transformers) -->
                            <?php if (($transformer['type'] ?? 'oil') === 'oil'): ?>
                            <div class="row">
                                <div class="col-md-12">
                                    <strong><?= __('maintenances.oil_breakdown') ?>:</strong>
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-sm small">
                                            <thead class="table-light">
                                                <tr>
                                                    <th class="p-1"><?= __('maintenances.oil_breakdown_v1') ?></th>
                                                    <th class="p-1"><?= __('maintenances.oil_breakdown_v2') ?></th>
                                                    <th class="p-1"><?= __('maintenances.oil_breakdown_v3') ?></th>
                                                    <th class="p-1"><?= __('maintenances.oil_breakdown_v4') ?></th>
                                                    <th class="p-1"><?= __('maintenances.oil_breakdown_v5') ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td class="p-1"><?= htmlspecialchars($transformer['oil_v1'] ?? '-') ?> kV</td>
                                                    <td class="p-1"><?= htmlspecialchars($transformer['oil_v2'] ?? '-') ?> kV</td>
                                                    <td class="p-1"><?= htmlspecialchars($transformer['oil_v3'] ?? '-') ?> kV</td>
                                                    <td class="p-1"><?= htmlspecialchars($transformer['oil_v4'] ?? '-') ?> kV</td>
                                                    <td class="p-1"><?= htmlspecialchars($transformer['oil_v5'] ?? '-') ?> kV</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Materials for this transformer -->
                            <?php if (!empty($transformer['materials'])): ?>
                            <div class="row mb-1 mt-2">
                                <div class="col-md-12">
                                    <strong><i class="fas fa-tools"></i> Υλικά:</strong>
                                    <div class="bg-light p-2 rounded small">
                                        <?= nl2br(htmlspecialchars($transformer['materials'])) ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Observations for this transformer -->
                            <?php if (!empty($transformer['observations'])): ?>
                            <div class="row mb-1">
                                <div class="col-md-12">
                                    <strong><i class="fas fa-comment-alt"></i> <?= __('maintenances.observations') ?>:</strong>
                                    <div class="bg-light p-2 rounded small">
                                        <?= nl2br(htmlspecialchars($transformer['observations'])) ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Photos for this transformer -->
                            <?php if (!empty($transformer['photos']) && is_array($transformer['photos']) && count($transformer['photos']) > 0): ?>
                            <div class="row mb-1">
                                <div class="col-md-12">
                                    <strong><i class="fas fa-images"></i> Φωτογραφίες (<?= count($transformer['photos']) ?>):</strong>
                                    <div class="row g-2 mt-1">
                                        <?php 
                                        // Calculate global photo index for lightbox
                                        $globalPhotoIndex = 0;
                                        foreach ($transformersData as $prevIndex => $prevTransformer) {
                                            if ($prevIndex < $index) {
                                                if (!empty($prevTransformer['photos'])) {
                                                    $globalPhotoIndex += count($prevTransformer['photos']);
                                                }
                                            }
                                        }
                                        
                                        foreach ($transformer['photos'] as $photoIndex => $photo): 
                                            $currentGlobalIndex = $globalPhotoIndex + $photoIndex;
                                        ?>
                                            <div class="col-md-2">
                                                <div class="position-relative">
                                                    <img src="<?= BASE_URL ?>/<?= htmlspecialchars($photo) ?>" 
                                                         class="img-thumbnail w-100" 
                                                         style="height: 120px; object-fit: cover; cursor: pointer;"
                                                         onclick="openLightbox(<?= $currentGlobalIndex ?>)"
                                                         alt="Φωτογραφία Μ/Σ <?= $index + 1 ?> - <?= $photoIndex + 1 ?>">
                                                    <div class="position-absolute bottom-0 start-0 bg-dark bg-opacity-50 text-white px-2 py-1 small">
                                                        #<?= $photoIndex + 1 ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <hr class="my-4">

                    <!-- Section 6: Metadata -->
                    <h5 class="mb-3 text-primary"><i class="fas fa-info-circle"></i> <?= __('maintenances.registration_info') ?></h5>
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <strong><?= __('maintenances.technician') ?>:</strong>
                            <p><?= htmlspecialchars($maintenance['technician_name'] ?? '') ?></p>
                        </div>
                        <div class="col-md-4">
                            <strong><?= __('maintenances.created_at') ?>:</strong>
                            <p><?= date('d/m/Y H:i', strtotime($maintenance['created_at'])) ?></p>
                        </div>
                        <div class="col-md-4">
                            <strong><?= __('maintenances.updated_at') ?>:</strong>
                            <p><?= date('d/m/Y H:i', strtotime($maintenance['updated_at'])) ?></p>
                        </div>
                    </div>

                    <hr class="my-4">

                    <!-- Action Buttons -->
                    <div class="row">
                        <div class="col-12">
                            <a href="<?= BASE_URL ?>/maintenances/edit/<?= $maintenance['id'] ?>" class="btn btn-warning btn-lg">
                                <i class="fas fa-edit"></i> <?= __('maintenances.edit') ?>
                            </a>
                            <button type="button" class="btn btn-danger btn-lg" 
                                    onclick="confirmDelete(<?= $maintenance['id'] ?>)">
                                <i class="fas fa-trash"></i> <?= __('maintenances.delete') ?>
                            </button>
                            <a href="<?= BASE_URL ?>/maintenances" class="btn btn-secondary btn-lg">
                                <i class="fas fa-arrow-left"></i> <?= __('maintenances.return_to_list') ?>
                            </a>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- Send Email Modal -->
<div class="modal fade" id="sendEmailModal" tabindex="-1" aria-labelledby="sendEmailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST" action="<?= BASE_URL ?>/maintenances/sendEmail/<?= $maintenance['id'] ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="sendEmailModalLabel">
                        <i class="fas fa-envelope"></i> <?= __('maintenances.send_report_by_email', 'Αποστολή Αναφοράς με Email') ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> 
                        <?= __('maintenances.email_will_include_pdf', 'Το email θα περιλαμβάνει την αναφορά συντήρησης σε μορφή PDF') ?>
                    </div>
                    
                    <div class="mb-3">
                        <label for="recipient_email" class="form-label"><?= __('maintenances.recipient_email', 'Email Παραλήπτη') ?> *</label>
                        <input type="email" class="form-control" id="recipient_email" name="recipient_email" 
                               placeholder="example@email.com" required>
                        <small class="form-text text-muted">Γράψε το email του πελάτη για αποστολή της αναφοράς</small>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email_subject" class="form-label"><?= __('maintenances.email_subject', 'Θέμα Email') ?>:</label>
                        <input type="text" class="form-control" id="email_subject" name="email_subject" 
                               value="<?= __('maintenances.default_email_subject', 'Αναφορά Συντήρησης') ?> - <?= htmlspecialchars($maintenance['customer_name']) ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label for="email_message" class="form-label"><?= __('maintenances.email_message', 'Μήνυμα') ?>:</label>
                        <textarea class="form-control" id="email_message" name="email_message" rows="5" required><?= __('maintenances.default_email_body', 'Αγαπητέ/ή {customer_name},

Σας αποστέλλουμε την αναφορά συντήρησης που πραγματοποιήθηκε στις {maintenance_date}.

Με εκτίμηση,
HandyCRM Team') ?></textarea>
                    </div>
                    
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="send_copy_to_me" name="send_copy_to_me" value="1">
                        <label class="form-check-label" for="send_copy_to_me">
                            <?= __('maintenances.send_copy_to_me', 'Αποστολή αντιγράφου σε εμένα') ?>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <?= __('common.cancel', 'Ακύρωση') ?>
                    </button>
                    <button type="submit" class="btn btn-info">
                        <i class="fas fa-paper-plane"></i> <?= __('maintenances.send_email', 'Αποστολή Email') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Confirmation -->
<form id="deleteForm" method="POST" style="display: none;">
    <input type="hidden" name="_method" value="DELETE">
    <input type="hidden" name="<?= CSRF_TOKEN_NAME ?>" value="<?= $this->generateCsrfToken() ?>">
</form>

<script>
const BASE_URL_JS = <?= json_encode(isset($BASE_URL) ? $BASE_URL : (defined('BASE_URL') ? BASE_URL : '')) ?>;
console.log('BASE_URL from PHP:', BASE_URL_JS);
console.log('BASE_URL empty?', BASE_URL_JS === '');

function confirmDelete(id) {
    if (confirm('<?= __('maintenances.confirm_delete_message') ?>')) {
        const form = document.getElementById('deleteForm');
        form.action = BASE_URL_JS + '/maintenances/delete/' + id;
        console.log('Full Delete URL:', form.action);
        form.submit();
    }
}
</script>

<!-- Lightbox Modal -->
<div class="modal fade" id="lightboxModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark">
            <div class="modal-header border-0">
                <h5 class="modal-title text-white" id="lightboxTitle">Φωτογραφία</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="lightboxImage" src="" class="img-fluid" style="max-height: 80vh;">
            </div>
            <div class="modal-footer border-0 justify-content-between">
                <button type="button" class="btn btn-secondary" onclick="navigateLightbox(-1)">
                    <i class="fas fa-chevron-left"></i> Προηγούμενη
                </button>
                <div class="d-flex align-items-center gap-3">
                    <span class="text-white" id="lightboxCounter"></span>
                    <button type="button" class="btn btn-danger" onclick="deleteCurrentPhoto()">
                        <i class="fas fa-trash"></i> Διαγραφή
                    </button>
                </div>
                <button type="button" class="btn btn-secondary" onclick="navigateLightbox(1)">
                    Επόμενη <i class="fas fa-chevron-right"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Build photos array from transformers data
const photos = [];
<?php 
$transformersData = json_decode($maintenance['transformers_data'] ?? '[]', true);
foreach ($transformersData as $transformerIndex => $transformer) {
    if (!empty($transformer['photos']) && is_array($transformer['photos'])) {
        foreach ($transformer['photos'] as $photoIndex => $photoPath) {
            echo "photos.push({ path: " . json_encode($photoPath) . ", transformer: " . ($transformerIndex + 1) . ", index: " . ($photoIndex + 1) . " });\n";
        }
    }
}
?>

let currentPhotoIndex = 0;

function openLightbox(globalIndex) {
    currentPhotoIndex = globalIndex;
    updateLightbox();
    const modal = new bootstrap.Modal(document.getElementById('lightboxModal'));
    modal.show();
}

function navigateLightbox(direction) {
    currentPhotoIndex += direction;
    
    // Loop around
    if (currentPhotoIndex < 0) {
        currentPhotoIndex = photos.length - 1;
    } else if (currentPhotoIndex >= photos.length) {
        currentPhotoIndex = 0;
    }
    
    updateLightbox();
}

function updateLightbox() {
    if (photos.length > 0) {
        const photo = photos[currentPhotoIndex];
        document.getElementById('lightboxImage').src = '<?= BASE_URL ?>/' + photo.path;
        document.getElementById('lightboxTitle').textContent = `Μ/Σ ${photo.transformer} - Φωτογραφία ${photo.index}`;
        document.getElementById('lightboxCounter').textContent = `${currentPhotoIndex + 1} / ${photos.length}`;
    }
}

function deleteCurrentPhoto() {
    if (photos.length === 0) return;
    
    if (!confirm('Είστε σίγουροι ότι θέλετε να διαγράψετε αυτή τη φωτογραφία;')) {
        return;
    }
    
    const photo = photos[currentPhotoIndex];
    
    // Send AJAX request to delete the photo
    fetch('<?= BASE_URL ?>/maintenances/deletePhoto/<?= $maintenance['id'] ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            photo: photo.path
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Close modal first
            const modal = bootstrap.Modal.getInstance(document.getElementById('lightboxModal'));
            if (modal) {
                modal.hide();
            }
            
            // Wait a bit for modal to close, then reload
            setTimeout(() => {
                location.reload();
            }, 300);
        } else {
            alert('Σφάλμα κατά τη διαγραφή της φωτογραφίας: ' + (data.message || 'Άγνωστο σφάλμα'));
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('Σφάλμα κατά τη διαγραφή της φωτογραφίας');
    });
}

// Keyboard navigation for lightbox
document.addEventListener('keydown', function(e) {
    const modal = bootstrap.Modal.getInstance(document.getElementById('lightboxModal'));
    if (modal && modal._isShown) {
        if (e.key === 'ArrowLeft') {
            navigateLightbox(-1);
        } else if (e.key === 'ArrowRight') {
            navigateLightbox(1);
        } else if (e.key === 'Escape') {
            modal.hide();
        }
    }
});

// Check before renewing if maintenance was performed today or recent
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.btn-renew').forEach(btn => {
        btn.addEventListener('click', function(e) {
            const maintDate = this.getAttribute('data-date');
            const customerName = this.getAttribute('data-customer') || 'το επιλεγμένο εργοστάσιο';
            const targetUrl = this.getAttribute('href');
            
            if (!maintDate) return;
            
            const today = new Date();
            today.setHours(0,0,0,0);
            const recordDate = new Date(maintDate);
            recordDate.setHours(0,0,0,0);
            
            const diffTime = today.getTime() - recordDate.getTime();
            const diffDays = Math.round(diffTime / (1000 * 3600 * 24));
            
            // If maintenance was done today, in the future, or within the last 180 days (~6 months)
            if (diffDays <= 180) {
                e.preventDefault();
                
                const day = String(recordDate.getDate()).padStart(2, '0');
                const month = String(recordDate.getMonth() + 1).padStart(2, '0');
                const year = recordDate.getFullYear();
                const formattedDate = `${day}/${month}/${year}`;
                
                let warningText = '';
                if (diffDays === 0) {
                    warningText = `<p class="fw-semibold text-danger mb-2">⚠️ Προσοχή: Πιθανή διπλή καταχώρηση την ίδια ημέρα!</p>
                    <p>Έχετε ήδη καταχωρημένη συντήρηση <strong>σήμερα (${formattedDate})</strong> για το εργοστάσιο <strong>${customerName}</strong>.</p>
                    <p>Οι συντηρήσεις είναι <strong>ετήσιες</strong>. Δεν μπορεί κανονικά να γίνουν δύο (2) συντηρήσεις την ίδια ημέρα στο ίδιο μέρος.</p>
                    <p class="mb-0">Είστε σίγουροι ότι θέλετε να προχωρήσετε σε νέα συντήρηση;</p>`;
                } else if (diffDays < 0) {
                    warningText = `<p class="fw-semibold text-warning mb-2">⚠️ Προσοχή: Μελλοντική ημερομηνία!</p>
                    <p>Η προηγούμενη συντήρηση για το εργοστάσιο <strong>${customerName}</strong> έχει μελλοντική ημερομηνία (${formattedDate}).</p>
                    <p class="mb-0">Είστε σίγουροι ότι θέλετε να δηλώσετε νέα ετήσια συντήρηση;</p>`;
                } else {
                    warningText = `<p class="fw-semibold text-warning mb-2">⚠️ Προσοχή: Πρόσφατη συντήρηση!</p>
                    <p>Η προηγούμενη συντήρηση για το εργοστάσιο <strong>${customerName}</strong> έγινε στις <strong>${formattedDate}</strong> (πριν από μόλις <strong>${diffDays} ημέρες</strong>).</p>
                    <p>Οι συντηρήσεις είναι <strong>ετήσιες</strong> και κανονικά εκτελούνται μετά από 1 έτος.</p>
                    <p class="mb-0">Είστε σίγουροι ότι θέλετε να δηλώσετε νέα ετήσια συντήρηση τόσο σύντομα;</p>`;
                }
                
                document.getElementById('renewWarningModalText').innerHTML = warningText;
                document.getElementById('renewWarningConfirmBtn').setAttribute('href', targetUrl);
                const renewModal = new bootstrap.Modal(document.getElementById('renewWarningModal'));
                renewModal.show();
            }
        });
    });
});

<?php if (!empty($isAdmin)): ?>
function confirmDeleteHistory(id, dateStr, customerName, isCurrent) {
    document.getElementById('deleteMaintDate').textContent = dateStr;
    document.getElementById('deleteCustomerName').textContent = customerName;
    const form = document.getElementById('deleteHistoryForm');
    form.action = '<?= BASE_URL ?>/maintenances/delete/' + id;
    document.getElementById('deleteRedirectTo').value = isCurrent ? '<?= BASE_URL ?>/maintenances' : '<?= BASE_URL ?>/maintenances/view/<?= $maintenance['id'] ?>';
    const modal = new bootstrap.Modal(document.getElementById('deleteHistoryModal'));
    modal.show();
}

function openTransferModal(id, customerName, dateStr, isCurrent) {
    document.getElementById('transferMaintIdDisplay').textContent = id;
    document.getElementById('transferMaintDateDisplay').textContent = dateStr;
    document.getElementById('transferCurrentCustomerDisplay').textContent = customerName;
    
    const form = document.getElementById('transferMaintenanceForm');
    form.action = '<?= BASE_URL ?>/maintenances/transfer/' + id;
    document.getElementById('transferRedirectTo').value = isCurrent ? '<?= BASE_URL ?>/maintenances/view/' + id : '<?= BASE_URL ?>/maintenances/view/<?= $maintenance['id'] ?>';
    
    document.getElementById('transferTypeStandalone').checked = true;
    document.getElementById('new_customer_name_input').value = customerName;
    toggleTransferFields();
    
    const modal = new bootstrap.Modal(document.getElementById('transferMaintenanceModal'));
    modal.show();
}

function toggleTransferFields() {
    const isStandalone = document.getElementById('transferTypeStandalone').checked;
    const standaloneBox = document.getElementById('standaloneFieldBox');
    const existingBox = document.getElementById('existingFieldBox');
    const newNameInput = document.getElementById('new_customer_name_input');
    const targetSelect = document.getElementById('target_customer_name_select');
    
    if (isStandalone) {
        standaloneBox.classList.remove('d-none');
        existingBox.classList.add('d-none');
        newNameInput.required = true;
        targetSelect.required = false;
    } else {
        standaloneBox.classList.add('d-none');
        existingBox.classList.remove('d-none');
        newNameInput.required = false;
        targetSelect.required = true;
    }
}
<?php endif; ?>
</script>

<!-- Modal Ελέγχου Ετήσιας Συντήρησης (Προειδοποίηση για πρόσφατη / ίδιας ημέρας συντήρηση) -->
<div class="modal fade" id="renewWarningModal" tabindex="-1" aria-labelledby="renewWarningModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-warning">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="renewWarningModalLabel">
                    <i class="fas fa-exclamation-triangle me-2"></i>Έλεγχος Ετήσιας Συντήρησης
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="renewWarningModalText" class="mb-3"></div>
                <div class="alert alert-light border small text-muted mb-0">
                    <i class="fas fa-info-circle me-1 text-primary"></i>
                    Αν πρόκειται πράγματι για τη συντήρηση της νέας/επόμενης χρονιάς, πατήστε <strong>Συνέχεια στην Ανανέωση</strong>.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i>Ακύρωση
                </button>
                <a href="#" id="renewWarningConfirmBtn" class="btn btn-success">
                    <i class="fas fa-arrow-right me-1"></i>Ναι, Συνέχεια στην Ανανέωση
                </a>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($isAdmin)): ?>
<!-- Modal Διαγραφής Συντήρησης από το Ιστορικό (Admin only) -->
<div class="modal fade" id="deleteHistoryModal" tabindex="-1" aria-labelledby="deleteHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-danger">
            <form id="deleteHistoryForm" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="redirect_to" id="deleteRedirectTo" value="">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="deleteHistoryModalLabel">
                        <i class="fas fa-trash me-2"></i>Διαγραφή Συντήρησης
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Είστε σίγουροι ότι θέλετε να διαγράψετε τη συντήρηση της <strong id="deleteMaintDate"></strong> για το εργοστάσιο <strong id="deleteCustomerName"></strong>;</p>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        Η ενέργεια θα διαγράψει τη συντήρηση και θα <strong>επανασυνδέσει αυτόματα το ιστορικό</strong> των υπόλοιπων συντηρήσεων του εργοστασίου.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Ακύρωση</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-trash me-1"></i>Οριστική Διαγραφή
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Αποδέσμευσης / Μεταφοράς Συντήρησης (Admin only) -->
<div class="modal fade" id="transferMaintenanceModal" tabindex="-1" aria-labelledby="transferMaintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <form id="transferMaintenanceForm" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="redirect_to" id="transferRedirectTo" value="">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="transferMaintenanceModalLabel">
                        <i class="fas fa-exchange-alt me-2"></i>Αποδέσμευση / Μεταφορά Συντήρησης
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light border py-2 mb-3 small">
                        <div><strong>Συντήρηση:</strong> #<span id="transferMaintIdDisplay"></span> (<span id="transferMaintDateDisplay"></span>)</div>
                        <div><strong>Τρέχον Εργοστάσιο:</strong> <span id="transferCurrentCustomerDisplay" class="fw-bold text-primary"></span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Επιλέξτε Ενέργεια <span class="text-danger">*</span></label>
                        
                        <div class="form-check p-3 border rounded mb-2 bg-light">
                            <input class="form-check-input" type="radio" name="transfer_type" id="transferTypeStandalone" value="standalone" checked onchange="toggleTransferFields()">
                            <label class="form-check-label fw-semibold" for="transferTypeStandalone">
                                <i class="fas fa-unlink text-warning me-1"></i> Αποδέσμευση ως Ξεχωριστή Συντήρηση (Αυτόνομη)
                            </label>
                            <div class="text-muted small mt-1">
                                Αποσυνδέει τη συντήρηση από το ιστορικό του τρέχοντος εργοστασίου και τη φέρνει ως ξεχωριστή αυτόνομη συντήρηση στην κύρια λίστα.
                            </div>
                        </div>

                        <div class="form-check p-3 border rounded bg-light">
                            <input class="form-check-input" type="radio" name="transfer_type" id="transferTypeExisting" value="transfer_existing" onchange="toggleTransferFields()">
                            <label class="form-check-label fw-semibold" for="transferTypeExisting">
                                <i class="fas fa-building text-primary me-1"></i> Μεταφορά στο Ιστορικό Άλλης Εταιρείας
                            </label>
                            <div class="text-muted small mt-1">
                                Εντάσσει τη συντήρηση στο χρονολογικό ιστορικό μιας άλλης υπάρχουσας εταιρείας.
                            </div>
                        </div>
                    </div>

                    <!-- Field for Standalone Detach -->
                    <div id="standaloneFieldBox" class="mb-3">
                        <label class="form-label fw-semibold">Όνομα Νέου / Σωστού Εργοστασίου <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="new_customer_name" id="new_customer_name_input" placeholder="π.χ. Νέο Εργοστάσιο ΑΕ" required>
                        <small class="text-muted">Πληκτρολογήστε την επωνυμία του εργοστασίου στο οποίο πράγματι ανήκει η συντήρηση.</small>
                    </div>

                    <!-- Field for Transfer to Existing Customer -->
                    <div id="existingFieldBox" class="mb-3 d-none">
                        <label class="form-label fw-semibold">Επιλογή Υπάρχοντος Εργοστασίου <span class="text-danger">*</span></label>
                        <select class="form-select" name="target_customer_name" id="target_customer_name_select">
                            <option value="">-- Επιλέξτε Εταιρεία / Εργοστάσιο --</option>
                            <?php foreach ($maintenanceCustomers ?? [] as $mc): ?>
                                <option value="<?= htmlspecialchars($mc['customer_name']) ?>">
                                    <?= htmlspecialchars($mc['customer_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Η συντήρηση θα ενταχθεί αυτόματα στο ιστορικό της επιλεγμένης εταιρείας.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Ακύρωση</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-check me-1"></i>Εκτέλεση
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
