<?php
$v = fn(string $key) => htmlspecialchars((string)($request[$key] ?? ''));
$id = !empty($request['id']) ? (int)$request['id'] : null;
$multi = !empty($request['date_to']) && $request['date_to'] !== ($request['date_from'] ?? '');
$action = BASE_URL . ($id ? '/outage-requests/update/' . $id : '/outage-requests/store');
?>
<div class="container-fluid py-4">
    <a href="<?= BASE_URL ?>/outage-requests" class="btn btn-sm btn-outline-secondary mb-3"><i class="fas fa-arrow-left"></i> Όλες οι αιτήσεις</a>

    <?php if (!$hasStamp): ?>
        <div class="alert alert-warning">Δεν έχει ανέβει σφραγίδα, οπότε το PDF θα βγει χωρίς αυτήν. Ανεβάστε την από τη λίστα των αιτήσεων.</div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><?= $id ? 'Αίτηση Διακοπής' : 'Νέα Αίτηση Διακοπής' ?>
                <?php if (!empty($request['sent_at'])): ?>
                    <span class="badge bg-success">Στάλθηκε <?= date('d/m/Y H:i', strtotime($request['sent_at'])) ?></span>
                <?php endif; ?>
            </h5>
        </div>
        <div class="card-body">
            <form method="POST" action="<?= $action ?>" id="outageForm" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                <div class="col-12">
                    <label class="form-label">Όνομα επιχείρησης *</label>
                    <input class="form-control" name="business_name" value="<?= $v('business_name') ?>" maxlength="255" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Διεύθυνση επιχείρησης *</label>
                    <input class="form-control" name="business_address" value="<?= $v('business_address') ?>" maxlength="255" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Αριθμός παροχής *</label>
                    <input class="form-control" name="supply_number" value="<?= $v('supply_number') ?>" maxlength="100" required>
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="multiDay" name="multi_day" value="1" <?= $multi ? 'checked' : '' ?>>
                        <label class="form-check-label" for="multiDay">Η διακοπή διαρκεί περισσότερες από μία ημέρες</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" id="dateFromLabel">Ημερομηνία *</label>
                    <input type="date" class="form-control" name="date_from" value="<?= $v('date_from') ?>" required>
                    <div class="form-text" data-weekday="date_from"></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Από ώρα *</label>
                    <input type="time" class="form-control" name="time_from" value="<?= substr($v('time_from'), 0, 5) ?>" required>
                </div>
                <div class="col-md-3 multi-only">
                    <label class="form-label">Έως ημερομηνία *</label>
                    <input type="date" class="form-control" name="date_to" value="<?= $v('date_to') ?>">
                    <div class="form-text" data-weekday="date_to"></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Έως ώρα *</label>
                    <input type="time" class="form-control" name="time_to" value="<?= substr($v('time_to'), 0, 5) ?>" required>
                </div>

                <div class="col-12">
                    <label class="form-label">Σχόλια (κάτω από την ημερομηνία)</label>
                    <textarea class="form-control" name="comments" rows="2" maxlength="1000"><?= $v('comments') ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Λόγος διακοπής * <small class="text-muted">(συνεχίζει τη φράση «λόγω …»)</small></label>
                    <textarea class="form-control" name="reason" rows="2" maxlength="1000" required><?= $v('reason') ?></textarea>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Ημερομηνία αίτησης *</label>
                    <input type="date" class="form-control" name="request_date" value="<?= $v('request_date') ?>" required>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Email παραλήπτη (αποστολή ως PDF) *</label>
                    <input type="email" class="form-control" name="recipient_email" value="<?= $v('recipient_email') ?>" maxlength="255" required>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2 justify-content-end">
                    <button type="submit" name="action" value="save" class="btn btn-outline-primary"><i class="fas fa-save"></i> Αποθήκευση</button>
                    <button type="submit" name="action" value="preview" class="btn btn-outline-primary" formaction="<?= BASE_URL ?>/outage-requests/preview" formtarget="_blank"><i class="fas fa-eye"></i> Προεπισκόπηση PDF</button>
                    <button type="submit" name="action" value="download" class="btn btn-outline-primary" formaction="<?= BASE_URL ?>/outage-requests/preview"><i class="fas fa-download"></i> Λήψη PDF</button>
                    <button type="submit" name="action" value="send" class="btn btn-success" id="sendButton"><i class="fas fa-envelope"></i> Αποστολή email</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('outageForm');
    const multi = document.getElementById('multiDay');
    const days = ['Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο'];

    function refresh() {
        form.querySelectorAll('.multi-only').forEach(el => el.classList.toggle('d-none', !multi.checked));
        form.elements.date_to.required = multi.checked;
        document.getElementById('dateFromLabel').textContent = multi.checked ? 'Από ημερομηνία *' : 'Ημερομηνία *';
        form.querySelectorAll('[data-weekday]').forEach(el => {
            // date-formatter.js shows dd/mm/yyyy; the server-rendered value is yyyy-mm-dd
            const value = form.querySelector('[data-weekday="' + el.dataset.weekday + '"]')
                .parentElement.querySelector('input').value;
            const m = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
            const date = new Date((m ? m[3] + '-' + m[2] + '-' + m[1] : value) + 'T12:00:00');
            el.textContent = isNaN(date) ? '' : days[date.getDay()];
        });
    }

    form.addEventListener('change', refresh);
    document.getElementById('sendButton').addEventListener('click', e => {
        if (form.checkValidity() && !confirm('Αποστολή της αίτησης στο ' + form.elements.recipient_email.value + ';')) {
            e.preventDefault();
        }
    });
    refresh();
})();
</script>
