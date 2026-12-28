<?php
/**
 * Αίτηση Διακοπής (power outage request) - admin only
 */
require_once __DIR__ . '/../classes/OutageRequestPdf.php';

class OutageRequestController extends BaseController {
    public const DEFAULT_EMAIL = 'Keddirakliou@gmail.com';
    public const DEFAULT_REASON = 'ετήσιας συντήρησης υποσταθμού μέσης τάσης';
    private const STAMP_DIR = __DIR__ . '/../storage/outage';

    private OutageRequest $requests;

    public function __construct() {
        parent::__construct();
        if (!$this->isAdmin()) {
            $_SESSION['error'] = 'Δεν έχετε πρόσβαση σε αυτή τη λειτουργία.';
            $this->redirect('/dashboard');
        }
        $this->requests = new OutageRequest();
    }

    public function index(): void {
        $this->generateCsrfToken();
        $this->view('outage_requests/index', [
            'title'    => 'Αίτηση Διακοπής - ' . APP_NAME,
            'requests' => $this->requests->latest(),
            'hasStamp' => $this->stampPath() !== null,
        ]);
    }

    public function create(): void {
        $this->form([
            'request_date'    => date('Y-m-d'),
            'recipient_email' => self::DEFAULT_EMAIL,
            'reason'          => self::DEFAULT_REASON,
        ]);
    }

    public function edit(int $id): void {
        $this->form($this->findOrRedirect($id));
    }

    /** Create ($id = null) or update, then optionally send the email. */
    public function save(?int $id = null): void {
        $this->requireCsrf();
        if ($id !== null) {
            $this->findOrRedirect($id);
        }

        [$data, $errors] = $this->readInput();
        if ($errors) {
            $_SESSION['error'] = implode(' ', $errors);
            $this->form($data + ['id' => $id]);
            return;
        }

        if ($id === null) {
            $id = (int)$this->requests->create($data + ['created_by' => $_SESSION['user_id']]);
        } else {
            $this->requests->update($id, $data);
        }

        if (($_POST['action'] ?? '') === 'send') {
            $this->send($id);
        } else {
            $_SESSION['success'] = 'Η αίτηση αποθηκεύτηκε.';
        }
        $this->redirect('/outage-requests/edit/' . $id);
    }

    /** PDF from the form's current values, without saving. */
    public function preview(): void {
        $this->requireCsrf();
        [$data, $errors] = $this->readInput();
        if ($errors) {
            header('Content-Type: text/html; charset=utf-8');
            echo htmlspecialchars(implode(' ', $errors));
            exit;
        }
        $this->output($data, ($_POST['action'] ?? '') === 'download');
    }

    /** PDF of a saved request. */
    public function pdf(int $id): void {
        $this->output($this->findOrRedirect($id), isset($_GET['download']));
    }

    public function delete(int $id): void {
        $this->requireCsrf();
        $this->requests->delete($id);
        $_SESSION['success'] = 'Η αίτηση διαγράφηκε.';
        $this->redirect('/outage-requests');
    }

    /** Create a new outage request copied from an existing one with new dates/times/comments/reason. */
    public function copy(int $id): void {
        $this->requireCsrf();
        $source = $this->findOrRedirect($id);

        $data = [];
        foreach (['date_from', 'time_from', 'date_to', 'time_to', 'comments', 'reason'] as $field) {
            $value = $_POST[$field] ?? '';
            $data[$field] = is_string($value) ? $this->sanitize($value) : '';
        }
        if (empty($_POST['multi_day'])) {
            $data['date_to'] = $data['date_from'];
        }

        $errors = [];
        if ($data['reason'] === '') {
            $errors['required'] = 'Συμπληρώστε την αιτιολογία.';
        }
        foreach (['date_from', 'date_to'] as $field) {
            $date = DateTime::createFromFormat('!Y-m-d', $data[$field]);
            if (!$date || $date->format('Y-m-d') !== $data[$field]) {
                $errors['date'] = 'Μη έγκυρη ημερομηνία.';
            }
        }
        foreach (['time_from', 'time_to'] as $field) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data[$field])) {
                $errors['time'] = 'Μη έγκυρη ώρα.';
            }
        }
        if (!isset($errors['date']) && !isset($errors['time'])
            && strtotime("{$data['date_to']} {$data['time_to']}") <= strtotime("{$data['date_from']} {$data['time_from']}")) {
            $errors['range'] = 'Η λήξη της διακοπής πρέπει να είναι μετά την έναρξη.';
        }

        if ($errors) {
            $_SESSION['error'] = implode(' ', array_values($errors));
            $this->redirect('/outage-requests');
        }

        $newId = (int)$this->requests->create([
            'business_name'    => $source['business_name'],
            'business_address' => $source['business_address'],
            'supply_number'    => $source['supply_number'],
            'request_date'     => date('Y-m-d'),
            'date_from'        => $data['date_from'],
            'time_from'        => $data['time_from'],
            'date_to'          => $data['date_to'],
            'time_to'          => $data['time_to'],
            'comments'         => $data['comments'],
            'reason'           => $data['reason'],
            'recipient_email'  => $source['recipient_email'],
            'created_by'       => $_SESSION['user_id'],
        ]);

        $_SESSION['success'] = 'Η νέα αίτηση διακοπής δημιουργήθηκε από αντιγραφή.';
        $this->redirect('/outage-requests/edit/' . $newId);
    }

    /** Upload the stamp/signature image. Kept outside git and not web-accessible. */
    public function uploadStamp(): void {
        $this->requireCsrf();
        $file = $_FILES['stamp'] ?? null;
        $info = ($file && $file['error'] === UPLOAD_ERR_OK) ? @getimagesize($file['tmp_name']) : false;
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'][$info[2] ?? 0] ?? null;

        if ($ext === null || $file['size'] > 2 * 1024 * 1024) {
            $_SESSION['error'] = 'Ανεβάστε εικόνα JPG ή PNG έως 2MB.';
            $this->redirect('/outage-requests');
        }

        if (!is_dir(self::STAMP_DIR)) {
            mkdir(self::STAMP_DIR, 0755, true);
        }
        file_put_contents(self::STAMP_DIR . '/.htaccess', "Require all denied\n");
        array_map('unlink', glob(self::STAMP_DIR . '/stamp.*') ?: []);

        if (move_uploaded_file($file['tmp_name'], self::STAMP_DIR . '/stamp.' . $ext)) {
            $_SESSION['success'] = 'Η σφραγίδα αποθηκεύτηκε.';
        } else {
            $_SESSION['error'] = 'Η αποθήκευση της εικόνας απέτυχε.';
        }
        $this->redirect('/outage-requests');
    }

    private function stampPath(): ?string {
        return (glob(self::STAMP_DIR . '/stamp.*') ?: [])[0] ?? null;
    }

    private function form(array $request): void {
        $this->generateCsrfToken();
        $this->view('outage_requests/form', [
            'title'    => 'Αίτηση Διακοπής - ' . APP_NAME,
            'request'  => $request,
            'hasStamp' => $this->stampPath() !== null,
        ]);
    }

    private function findOrRedirect(int $id): array {
        $request = $this->requests->find($id);
        if (!$request) {
            $_SESSION['error'] = 'Η αίτηση δεν βρέθηκε.';
            $this->redirect('/outage-requests');
        }
        return $request;
    }

    private function requireCsrf(): void {
        try {
            $this->validateCsrfToken();
        } catch (Exception $e) {
            $_SESSION['error'] = 'Μη έγκυρο αίτημα. Δοκιμάστε ξανά.';
            $this->redirect('/outage-requests');
        }
    }

    /** @return array{0: array, 1: string[]} */
    private function readInput(): array {
        $fields = ['business_name', 'business_address', 'supply_number', 'request_date', 'date_from',
                   'time_from', 'date_to', 'time_to', 'comments', 'reason', 'recipient_email'];
        $data = [];
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $data[$field] = is_string($value) ? $this->sanitize($value) : '';
        }
        if (empty($_POST['multi_day'])) {
            $data['date_to'] = $data['date_from'];
        }

        $errors = [];
        foreach (['business_name', 'business_address', 'supply_number', 'reason'] as $field) {
            if ($data[$field] === '') {
                $errors['required'] = 'Συμπληρώστε όλα τα υποχρεωτικά πεδία.';
            }
        }
        foreach (['request_date', 'date_from', 'date_to'] as $field) {
            $date = DateTime::createFromFormat('!Y-m-d', $data[$field]);
            if (!$date || $date->format('Y-m-d') !== $data[$field]) {
                $errors['date'] = 'Μη έγκυρη ημερομηνία.';
            }
        }
        foreach (['time_from', 'time_to'] as $field) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $data[$field])) {
                $errors['time'] = 'Μη έγκυρη ώρα.';
            }
        }
        if (!isset($errors['date']) && !isset($errors['time'])
            && strtotime("{$data['date_to']} {$data['time_to']}") <= strtotime("{$data['date_from']} {$data['time_from']}")) {
            $errors['range'] = 'Η λήξη της διακοπής πρέπει να είναι μετά την έναρξη.';
        }
        if (!filter_var($data['recipient_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Μη έγκυρο email παραλήπτη.';
        }

        return [$data, array_values($errors)];
    }

    private function filename(array $r): string {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', ' ', $r['business_name']));
        return 'Αίτηση Διακοπής - ' . $name . ' - ' . date('d-m-Y', strtotime($r['date_from'])) . '.pdf';
    }

    private function output(array $request, bool $download): void {
        $pdf = OutageRequestPdf::render($request, $this->stampPath());
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline')
            . "; filename=\"outage-request.pdf\"; filename*=UTF-8''" . rawurlencode($this->filename($request)));
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    private function send(int $id): void {
        $r = $this->requests->find($id);
        try {
            require_once __DIR__ . '/../classes/EmailService.php';
            $emailService = new EmailService((new Database())->connect());
            if (!$emailService->isConfigured()) {
                throw new \Exception('Δεν έχουν οριστεί ρυθμίσεις SMTP.');
            }

            $mail = $emailService->createMailer();
            $mail->addAddress($r['recipient_email']);
            $mail->Subject = 'Αίτηση Διακοπής - ' . $r['business_name'] . ' - Αρ. Παροχής ' . $r['supply_number'];
            $mail->Body = "Καλημέρα σας,\n\nσας επισυνάπτουμε την αίτηση διακοπής για την επιχείρηση "
                . $r['business_name'] . ' (αρ. παροχής ' . $r['supply_number'] . ").\n\n"
                . "Με εκτίμηση,\nΣΦΑΚΙΑΝΑΚΗΣ ΚΩΣΤΑΣ & ΣΙΑ Ο.Ε.";
            $mail->addStringAttachment(OutageRequestPdf::render($r, $this->stampPath()), $this->filename($r), 'base64', 'application/pdf');
            $mail->send();

            $this->requests->update($id, ['sent_at' => date('Y-m-d H:i:s')]);
            $_SESSION['success'] = 'Το email στάλθηκε στο ' . $r['recipient_email'] . '.';
        } catch (\Exception $e) {
            error_log('OutageRequestController::send error: ' . $e->getMessage());
            $_SESSION['error'] = 'Η αίτηση αποθηκεύτηκε, αλλά το email δεν στάλθηκε: ' . $e->getMessage();
        }
    }
}
