<?php
require_once __DIR__ . '/../../classes/MaterialUnits.php';
require_once __DIR__ . '/../../models/Settings.php';
$dnUnits = MaterialUnits::all();
$dnBaseUrl = defined('BASE_URL') ? BASE_URL : '';
$dnCsrf = $_SESSION['csrf_token'] ?? '';
$dnHasGeminiKey = trim((string)Settings::get('gemini_api_key', '')) !== '';
$dnHasDeepSeekKey = trim((string)Settings::get('deepseek_api_key', '')) !== '';
$dnPrimaryAi = trim((string)Settings::get('ai_primary_provider', 'gemini'));
$dnHasAiKey = $dnHasGeminiKey || $dnHasDeepSeekKey;
if ($dnHasGeminiKey && $dnHasDeepSeekKey) {
    $dnBadgeLabel = ($dnPrimaryAi === 'deepseek')
        ? 'AI Ενεργό: DeepSeek → Gemini → OCR'
        : 'AI Ενεργό: Gemini → DeepSeek → OCR';
} elseif ($dnHasDeepSeekKey) {
    $dnBadgeLabel = 'DeepSeek Vision AI Ενεργό (~99% ακρίβεια + OCR Fallback)';
} elseif ($dnHasGeminiKey) {
    $dnBadgeLabel = 'Gemini Vision AI Ενεργό (~99% ακρίβεια + OCR Fallback)';
} else {
    $dnBadgeLabel = '';
}
?>
<!-- Delivery Note Scanner Modal -->
<div class="modal fade" id="deliveryNoteScannerModal" tabindex="-1" aria-labelledby="deliveryNoteScannerLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
    <div class="modal-content">
      <div class="modal-header bg-dark text-white">
        <h5 class="modal-title" id="deliveryNoteScannerLabel">
          <i class="fas fa-camera me-2 text-warning"></i>Σάρωση Δελτίου Αποστολής
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Κλείσιμο"></button>
      </div>
      <div class="modal-body">

        <!-- STEP 1: CAMERA / FILE PICKER -->
        <div id="dnStep1">
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <p class="text-muted small mb-0">
              Βγάλτε φωτογραφία ένα δελτίο αποστολής (ή επιλέξτε εικόνα / PDF). Το σύστημα αναγνωρίζει αυτόματα τα ελληνικά υλικά και τις ποσότητες με προεπιλεγμένη τιμή <strong>1,00 €</strong>.
            </p>
            <?php if ($dnHasAiKey): ?>
              <span class="badge bg-success"><i class="fas fa-magic me-1"></i><?= htmlspecialchars($dnBadgeLabel) ?></span>
            <?php else: ?>
              <a href="<?= htmlspecialchars($dnBaseUrl) ?>/?route=/settings" class="badge bg-secondary text-decoration-none" title="Προαιρετικά προσθέστε Gemini ή DeepSeek API Key στις Ρυθμίσεις > Σύστημα για ~99% ακρίβεια">
                <i class="fas fa-robot me-1"></i>Tesseract OCR (Προαιρετικό Gemini/DeepSeek στις Ρυθμίσεις)
              </a>
            <?php endif; ?>
          </div>

          <!-- Mobile native camera trigger -->
          <input type="file" id="dnCameraInput" accept="image/*" capture="environment" class="d-none">
          <!-- PC file / PDF picker -->
          <input type="file" id="dnFileInput" accept="image/*,application/pdf" class="d-none">

          <div class="row g-3 mb-3">
            <div class="col-12 col-sm-6">
              <label for="dnCameraInput" class="btn btn-primary w-100 py-3 d-flex flex-column align-items-center justify-content-center gap-1 shadow-sm" style="cursor:pointer;">
                <i class="fas fa-camera fa-2x"></i>
                <span class="fw-bold">Φωτογραφία (Κάμερα)</span>
                <small class="opacity-75">Άνοιγμα κάμερας κινητού</small>
              </label>
            </div>
            <div class="col-12 col-sm-6">
              <div class="d-flex flex-column gap-2 h-100">
                <label for="dnFileInput" class="btn btn-outline-primary w-100 flex-fill d-flex align-items-center justify-content-center gap-2" style="cursor:pointer;">
                  <i class="fas fa-file-upload"></i>
                  <span>Επιλογή Εικόνας ή PDF</span>
                </label>
                <button type="button" id="dnOpenWebcamBtn" class="btn btn-outline-secondary w-100 d-none d-sm-flex align-items-center justify-content-center gap-2">
                  <i class="fas fa-video"></i>
                  <span>Ζωντανή Κάμερα (Webcam)</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Desktop Webcam Viewfinder -->
          <div id="dnWebcamContainer" class="d-none border rounded p-2 bg-dark text-center mb-3">
            <video id="dnWebcamVideo" autoplay playsinline class="w-100 rounded mb-2" style="max-height:320px;object-fit:contain;"></video>
            <div class="d-flex justify-content-center gap-2">
              <button type="button" id="dnSnapWebcamBtn" class="btn btn-warning fw-bold">
                <i class="fas fa-camera me-1"></i>Λήψη Φωτογραφίας
              </button>
              <button type="button" id="dnCloseWebcamBtn" class="btn btn-outline-light">
                Ακύρωση
              </button>
            </div>
          </div>

          <!-- Captured Image Preview + Rotate -->
          <div id="dnImagePreviewBox" class="d-none border rounded p-2 bg-light text-center mb-3">
            <img id="dnPreviewOriginal" src="" alt="Προεπισκόπηση δελτίου" class="img-fluid rounded mb-2" style="max-height:220px;object-fit:contain;">
            <div>
              <button type="button" id="dnRotateBtn" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-redo me-1"></i>Περιστροφή 90° &amp; Επανάληψη
              </button>
            </div>
          </div>

          <!-- OCR Progress Bar -->
          <div id="dnOcrProgress" class="d-none">
            <div class="d-flex justify-content-between small mb-1">
              <span id="dnOcrProgressText" class="fw-semibold text-primary">Επεξεργασία εικόνας...</span>
            </div>
            <div class="progress" style="height:20px;">
              <div id="dnOcrProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" style="width:15%;">15%</div>
            </div>
          </div>
        </div>

        <!-- STEP 2: PREVIEW, EDIT & PICK DAY -->
        <div id="dnStep2" class="d-none">
          <div id="dnParseHint" class="alert alert-success py-2 small mb-3"></div>

          <div class="row g-3 mb-3 align-items-start">
            <div class="col-md-8">
              <label for="dnTaskDate" class="form-label fw-bold mb-1">
                <i class="fas fa-calendar-day text-primary me-1"></i>Σε ποια μέρα να μπουν αυτά τα υλικά; <span class="text-danger">*</span>
              </label>
              <input type="date" id="dnTaskDate" class="form-control mb-2" value="<?= date('Y-m-d') ?>" required>
              <div id="dnDayTaskPicker"></div>
            </div>
            <div class="col-md-4 text-center">
              <img id="dnPreviewThumb" src="" alt="Επεξεργασμένο δελτίο" class="img-thumbnail mb-2" style="max-height:115px;cursor:pointer;" onclick="window.open(this.src, '_blank')" title="Προβολή επεξεργασμένης εικόνας">
              <div class="d-flex flex-wrap justify-content-center gap-1">
                <button type="button" id="dnOpenCropBtn" class="btn btn-outline-warning btn-sm" title="Επιλέξτε μόνο τον πίνακα υλικών">
                  <i class="fas fa-crop-alt me-1"></i>Επιλογή Πίνακα
                </button>
                <button type="button" id="dnRotateStep2Btn" class="btn btn-outline-secondary btn-sm">
                  <i class="fas fa-redo me-1"></i>90°
                </button>
              </div>
            </div>
          </div>

          <!-- Interactive Crop Panel (hidden until clicked) -->
          <div id="dnCropBox" class="d-none border border-warning rounded p-2 bg-light text-center mb-3">
            <div class="small fw-semibold text-dark mb-2">
              <i class="fas fa-crop-alt text-warning me-1"></i>Σύρετε με το δάχτυλο ή το ποντίκι ένα πλαίσιο γύρω από <strong>μόνο τον πίνακα των υλικών</strong>:
            </div>
            <canvas id="dnCropCanvas" class="border rounded bg-white mb-2" style="max-width:100%;touch-action:none;cursor:crosshair;"></canvas>
            <div class="d-flex justify-content-center gap-2">
              <button type="button" id="dnApplyCropBtn" class="btn btn-sm btn-warning fw-bold">
                <i class="fas fa-check me-1"></i>Σάρωση Επιλογής
              </button>
              <button type="button" id="dnResetCropBtn" class="btn btn-sm btn-outline-secondary">
                Όλη η Εικόνα
              </button>
              <button type="button" id="dnCancelCropBtn" class="btn btn-sm btn-outline-dark">
                Άκυρο
              </button>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="mb-0 fw-bold"><i class="fas fa-boxes text-warning me-1"></i>Αναγνωρισμένα Υλικά (Τιμή: 1,00 €)</h6>
            <button type="button" id="dnAddRowBtn" class="btn btn-sm btn-outline-primary">
              <i class="fas fa-plus me-1"></i>Προσθήκη Γραμμής
            </button>
          </div>

          <div class="table-responsive border rounded mb-2" style="max-height:290px;overflow-y:auto;">
            <table class="table table-sm table-hover align-middle mb-0">
              <thead class="table-light sticky-top">
                <tr>
                  <th style="width:105px;">Κωδικός</th>
                  <th>Όνομα Υλικού</th>
                  <th class="text-end" style="width:90px;">Ποσότητα</th>
                  <th style="width:115px;">Μονάδα</th>
                  <th class="text-end" style="width:85px;">Τιμή (€)</th>
                  <th style="width:40px;"></th>
                </tr>
              </thead>
              <tbody id="dnItemsBody"></tbody>
            </table>
          </div>

          <div class="mt-2">
            <a class="small text-muted text-decoration-none" data-bs-toggle="collapse" href="#dnRawOcrCollapse" role="button">
              <i class="fas fa-code me-1"></i>Προβολή ακατέργαστου κειμένου OCR
            </a>
            <div class="collapse mt-2" id="dnRawOcrCollapse">
              <textarea id="dnRawOcrText" class="form-control form-control-sm font-monospace" rows="5" readonly></textarea>
            </div>
          </div>

          <div class="d-flex justify-content-between mt-3 pt-2 border-top">
            <button type="button" id="dnBackToScanBtn" class="btn btn-outline-secondary">
              <i class="fas fa-arrow-left me-1"></i>Νέα Φωτογραφία
            </button>
            <button type="button" id="dnSaveBtn" class="btn btn-success px-4 fw-bold">
              <i class="fas fa-save me-1"></i>Αποθήκευση Υλικών
            </button>
          </div>
        </div>

        <!-- STEP 3: ANOTHER RECEIPT OR FINISH -->
        <div id="dnStep3" class="d-none text-center py-4">
          <div class="mb-3">
            <i class="fas fa-check-circle text-success fa-4x"></i>
          </div>
          <h4 class="fw-bold mb-2">Τα υλικά αποθηκεύτηκαν!</h4>
          <p id="dnSavedSummary" class="mb-4"></p>
          <p class="fw-semibold text-muted mb-3">Έχεις και άλλο δελτίο αποστολής να περάσεις;</p>
          <div class="d-flex flex-column flex-sm-row justify-content-center gap-3">
            <button type="button" id="dnAnotherBtn" class="btn btn-primary btn-lg px-4">
              <i class="fas fa-camera me-2"></i>Ναι, Σκανάρισμα Άλλου Δελτίου
            </button>
            <button type="button" id="dnFinishBtn" class="btn btn-success btn-lg px-4">
              <i class="fas fa-check me-2"></i>Τέλος
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<script src="<?= htmlspecialchars($dnBaseUrl) ?>/public/js/delivery-note-scanner.js?v=<?= time() ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof window.initDeliveryNoteScanner === 'function') {
        window.initDeliveryNoteScanner({
            projectId: <?= (int)$project['id'] ?>,
            baseUrl: <?= json_encode($dnBaseUrl) ?>,
            csrfToken: <?= json_encode($dnCsrf) ?>,
            units: <?= json_encode($dnUnits, JSON_UNESCAPED_UNICODE) ?>,
            hasGeminiKey: <?= json_encode($dnHasAiKey) ?>,
            primaryProvider: <?= json_encode($dnPrimaryAi) ?>
        });
    }
});
</script>
