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
                                    <button type="button"
                                            class="btn btn-sm btn-outline-success js-copy-outage"
                                            title="Αντιγραφή σε νέα αίτηση"
                                            data-bs-toggle="modal"
                                            data-bs-target="#copyOutageModal"
                                            data-id="<?= (int)$r['id'] ?>"
                                            data-business="<?= htmlspecialchars($r['business_name'], ENT_QUOTES) ?>"
                                            data-supply="<?= htmlspecialchars($r['supply_number'], ENT_QUOTES) ?>"
                                            data-date-from="<?= htmlspecialchars($r['date_from'], ENT_QUOTES) ?>"
                                            data-date-to="<?= htmlspecialchars($r['date_to'], ENT_QUOTES) ?>"
                                            data-time-from="<?= htmlspecialchars(substr($r['time_from'], 0, 5), ENT_QUOTES) ?>"
                                            data-time-to="<?= htmlspecialchars(substr($r['time_to'], 0, 5), ENT_QUOTES) ?>"
                                            data-comments="<?= htmlspecialchars((string)$r['comments'], ENT_QUOTES) ?>">
                                        <i class="fas fa-copy"></i>
                                    </button>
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

<!-- Copy Outage Request Modal -->
<div class="modal fade" id="copyOutageModal" tabindex="-1" aria-labelledby="copyOutageModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="" id="copyOutageForm" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0" id="copyOutageModalLabel">Αντιγραφή Αίτησης Διακοπής</h5>
                    <small class="text-muted" id="copyOutageSubtitle"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Κλείσιμο"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="copyMultiDay" name="multi_day" value="1">
                            <label class="form-check-label" for="copyMultiDay">Η διακοπή διαρκεί περισσότερες από μία ημέρες</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" id="copyDateFromLabel">Ημερομηνία *</label>
                        <input type="date" class="form-control" name="date_from" required>
                        <div class="form-text" data-weekday="date_from"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Από ώρα *</label>
                        <input type="time" class="form-control" name="time_from" required>
                    </div>
                    <div class="col-md-6 copy-multi-only d-none">
                        <label class="form-label">Έως ημερομηνία *</label>
                        <input type="date" class="form-control" name="date_to">
                        <div class="form-text" data-weekday="date_to"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Έως ώρα *</label>
                        <input type="time" class="form-control" name="time_to" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Σχόλια</label>
                        <textarea class="form-control" name="comments" rows="2" maxlength="1000"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Αιτιολογία *</label>
                        <textarea class="form-control" name="reason" rows="2" maxlength="1000" required>λόγω ετήσιας συντήρησης υποσταθμού μέσης τάσης</textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Άκυρο</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-copy"></i> Δημιουργία νέας αίτησης</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const DEFAULT_REASON = 'λόγω ετήσιας συντήρησης υποσταθμού μέσης τάσης';
    const baseCopyUrl = <?= json_encode(BASE_URL . '/outage-requests/copy/') ?>;
    const form = document.getElementById('copyOutageForm');
    if (!form) return;

    const multi = document.getElementById('copyMultiDay');
    const subtitle = document.getElementById('copyOutageSubtitle');
    const dateFromLabel = document.getElementById('copyDateFromLabel');
    const days = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];

    function setDateValue(input, isoDate) {
        if (!input) return;
        input.setCustomValidity('');
        if (!isoDate) {
            input.value = '';
            return;
        }
        if (input.dataset.dateFormatter === '1') {
            const parts = isoDate.split('-');
            input.value = parts.length === 3 ? parts[2] + '/' + parts[1] + '/' + parts[0] : isoDate;
        } else {
            input.value = isoDate;
        }
    }

    function refresh() {
        form.querySelectorAll('.copy-multi-only').forEach(el => el.classList.toggle('d-none', !multi.checked));
        form.elements.date_to.required = multi.checked;
        dateFromLabel.textContent = multi.checked ? 'Από ημερομηνία *' : 'Ημερομηνία *';

        form.querySelectorAll('[data-weekday]').forEach(el => {
            const input = form.elements[el.dataset.weekday];
            if (!input || !input.value) {
                el.textContent = '';
                return;
            }
            const m = input.value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
            const date = new Date((m ? m[3] + '-' + m[2] + '-' + m[1] : input.value) + 'T12:00:00');
            el.textContent = isNaN(date) ? '' : days[date.getDay()];
        });
    }

    form.addEventListener('change', refresh);

    document.querySelectorAll('.js-copy-outage').forEach(btn => {
        btn.addEventListener('click', () => {
            const d = btn.dataset;
            form.action = baseCopyUrl + d.id;
            subtitle.textContent = d.business + ' · Αρ. Παροχής: ' + d.supply;

            const isMulti = d.dateTo && d.dateTo !== d.dateFrom;
            multi.checked = Boolean(isMulti);
            setDateValue(form.elements.date_from, d.dateFrom || '');
            setDateValue(form.elements.date_to, d.dateTo || d.dateFrom || '');
            form.elements.time_from.value = d.timeFrom || '';
            form.elements.time_to.value = d.timeTo || '';
            form.elements.comments.value = d.comments || '';
            form.elements.reason.value = DEFAULT_REASON;
            refresh();
        });
    });
})();
</script>
