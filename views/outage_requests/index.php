<?php require_once APP_ROOT . '/helpers/greek_weekday.php'; ?>
<div class="container-fluid py-4">
    <div class="d-flex justify-content-end mb-4">
        <a href="<?= BASE_URL ?>/outage-requests/create" class="btn btn-primary">
            <i class="fas fa-plus"></i> Νέα Αίτηση
        </a>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">Συνολικά: <?= count($requests) ?> αιτήσεις</h5></div>
        <div class="card-body p-0">
            <?php if (empty($requests)): ?>
                <div class="alert alert-info m-3">Δεν υπάρχουν ακόμα αιτήσεις διακοπής.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr><th>Επιχείρηση</th><th>Αρ. Παροχής</th><th>Διακοπή</th><th>Email</th><th class="text-end">Ενέργειες</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($requests as $r): $from = strtotime($r['date_from']); ?>
                            <tr>
                                <td><?= htmlspecialchars($r['business_name']) ?></td>
                                <td><?= htmlspecialchars($r['supply_number']) ?></td>
                                <td>
                                    <?= getGreekWeekday($from) ?> <?= date('d/m/Y', $from) ?> <?= substr($r['time_from'], 0, 5) ?>
                                    – <?= $r['date_to'] !== $r['date_from'] ? getGreekWeekday(strtotime($r['date_to'])) . ' ' . date('d/m/Y', strtotime($r['date_to'])) . ' ' : '' ?><?= substr($r['time_to'], 0, 5) ?>
                                </td>
                                <td>
                                    <?php if ($r['sent_at']): ?>
                                        <span class="badge bg-success">Στάλθηκε <?= date('d/m/Y H:i', strtotime($r['sent_at'])) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Δεν στάλθηκε</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm btn-outline-secondary" target="_blank" title="Προβολή PDF" href="<?= BASE_URL ?>/outage-requests/pdf/<?= (int)$r['id'] ?>"><i class="fas fa-eye"></i></a>
                                    <a class="btn btn-sm btn-outline-secondary" title="Λήψη PDF" href="<?= BASE_URL ?>/outage-requests/pdf/<?= (int)$r['id'] ?>?download=1"><i class="fas fa-download"></i></a>
                                    <a class="btn btn-sm btn-outline-primary" title="Επεξεργασία / αποστολή" href="<?= BASE_URL ?>/outage-requests/edit/<?= (int)$r['id'] ?>"><i class="fas fa-pen"></i></a>
                                    <form method="POST" action="<?= BASE_URL ?>/outage-requests/delete/<?= (int)$r['id'] ?>" class="d-inline"
                                          onsubmit="return confirm('Διαγραφή της αίτησης;')">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                        <button class="btn btn-sm btn-outline-danger" title="Διαγραφή"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <form method="POST" action="<?= BASE_URL ?>/outage-requests/stamp" enctype="multipart/form-data" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="col-md-6">
                    <label class="form-label">Σφραγίδα / υπογραφή στο PDF (JPG ή PNG)
                        <span class="badge <?= $hasStamp ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $hasStamp ? 'Έχει ανέβει' : 'Δεν έχει ανέβει' ?></span>
                    </label>
                    <input type="file" class="form-control" name="stamp" accept="image/jpeg,image/png" required>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary">Ανέβασμα</button></div>
            </form>
        </div>
    </div>
</div>
