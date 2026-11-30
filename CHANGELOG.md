# HandyCRM - Change Log

## [1.8.65] - 2026-11-30
### Added
- **Προαιρετική AI Σάρωση Δελτίων Αποστολής μέσω Google Gemini Vision Flash (~99% ακρίβεια)** με αυτόματο fallback σε **Tesseract.js OCR**:
  - **Νέα ρύθμιση στο μενού Ρυθμίσεις > Σύστημα** ([views/settings/index.php](views/settings/index.php), [SettingsController.php](controllers/SettingsController.php)): Προστέθηκε προαιρετικό πεδίο `Google Gemini API Key` (δωρεάν tier μέσω `aistudio.google.com`, χωρίς κάρτα) και επιλογή μοντέλου (`gemini-2.5-flash`, `gemini-2.5-flash-lite`, `gemini-2.0-flash`). Το API key αποθηκεύεται με ασφάλεια μόνο στον server/βάση και δεν εκτίθεται στον browser.
  - **Νέο Backend Service & Endpoint** ([GeminiDeliveryNoteService.php](classes/GeminiDeliveryNoteService.php), [ProjectTasksController.php](controllers/ProjectTasksController.php), [index.php](index.php)): Το route `POST /projects/{id}/tasks/scan-delivery-note-ai` αποστέλλει την εικόνα ή το PDF στο Gemini Vision API με αυστηρό JSON schema για ελληνικά δελτία αποστολής (πολυγραμμικές περιγραφές, κωδικοί προϊόντων, κανονικοποίηση μονάδων μέτρησης μέσω `MaterialUnits::normalize`, τιμή `1,00 €`).
  - **Αυτόματο Fallback** ([_delivery_note_scanner_modal.php](views/projects/_delivery_note_scanner_modal.php), [delivery-note-scanner.js](public/js/delivery-note-scanner.js)): Όταν υπάρχει Gemini API key χρησιμοποιείται πρώτα το Gemini Vision AI (τόσο σε φωτογραφίες όσο και σε PDF/σαρωμένα PDF). Αν δεν έχει ρυθμιστεί key ή υπάρξει σφάλμα/όριο, γίνεται απρόσκοπτη εναλλαγή στο ενσωματωμένο Tesseract.js OCR.

## [1.8.64] - 2026-11-30
### Fixed
- **Διόρθωση σφάλματος «Παρακαλώ επιλέξτε έγκυρη ημερομηνία» στη σάρωση δελτίου αποστολής**:
  - Το `assets/js/date-formatter.js` μετατρέπει όλα τα `<input type="date">` σε μορφή `DD/MM/YYYY`, με αποτέλεσμα το modal να στέλνει `DD/MM/YYYY` ενώ ο server περίμενε μόνο `YYYY-MM-DD`.
  - Πλέον τόσο το frontend ([delivery-note-scanner.js](public/js/delivery-note-scanner.js)) όσο και το backend ([ProjectTasksController.php](controllers/ProjectTasksController.php)) αποδέχονται και μετατρέπουν κανονικά και τις δύο μορφές (`DD/MM/YYYY` και `YYYY-MM-DD`).
  - Ενημερώθηκε επίσης το [date-formatter.js](assets/js/date-formatter.js) ώστε να εκπέμπει `change` event όταν επιλέγεται ημερομηνία από το ημερολόγιο, ενημερώνοντας άμεσα τις εργασίες της επιλεγμένης μέρας.

## [1.8.63] - 2026-11-30
### Improved
- **Σημαντική αναβάθμιση αλγορίθμου αναγνώρισης Δελτίων Αποστολής (v2)** ([delivery-note-scanner.js](public/js/delivery-note-scanner.js)):
  - **Ομαδοποίηση βάσει Κωδικού Προϊόντος & 2+ γραμμών περιγραφής**: Όταν εντοπίζονται κωδικοί προϊόντων αριστερά (`extractLeadingProductCode`), κάθε νέο προϊόν ξεκινά μόνο στον επόμενο κωδικό, ενώ οι 2η/3η γραμμές περιγραφής συγχωνεύονται αυτόματα στο ίδιο υλικό (αντί να βγαίνουν δεκάδες ψεύτικες γραμμές).
  - **Αυστηρή απομόνωση πίνακα**: Απορρίπτονται αυτόματα οι γραμμές πάνω από την επικεφαλίδα/πρώτο κωδικό (στοιχεία εταιρείας, ΑΦΜ, ΔΟΥ) και κάτω από το τέλος του πίνακα (`ΣΥΝΟΛΟ`, `ΜΑΡΚ`, `ΑΑΔΕ`, `ΥΠΟΓΡΑΦΕΣ`).
  - **Auto-Deskew & Καθαρισμός Εικόνας**: Αυτόματη ευθυγράμμιση κλίσης (-3.5° έως +3.5°), εξάλειψη κόκκων/JPEG θορύβου στο φόντο, ηπιότερο unsharp masking και ρυθμίσεις `Tesseract PSM 6` στα `300 DPI`.
  - **Διαδραστικό Εργαλείο Επιλογής Πίνακα (Crop)** ([_delivery_note_scanner_modal.php](views/projects/_delivery_note_scanner_modal.php)): Επιτρέπει στον χρήστη να μαρκάρει με το δάχτυλο ή το ποντίκι μόνο τον πίνακα των υλικών για μέγιστη ακρίβεια.

## [1.8.62] - 2026-11-30
### Fixed
- **Κρίσιμη διόρθωση στη σελίδα προβολής έργου (`views/projects/show.php`)**:
  - Διορθώθηκε η κλήση `MaterialUnits::getOptions()` σε `MaterialUnits::all()` στο [_delivery_note_scanner_modal.php](views/projects/_delivery_note_scanner_modal.php), η οποία προκαλούσε fatal error στο τέλος της σελίδας και εμπόδιζε τη φόρτωση του `footer.php` (με αποτέλεσμα να μη λειτουργούν τα Bootstrap tabs και κουμπιά).
  - Προστέθηκε το κουμπί **«Δελτίο Αποστολής»** και στην κορυφή της σελίδας του έργου (δίπλα στο «Συμφωνητικό» και την «Αναφορά Έργου») για άμεση πρόσβαση, πέρα από τις καρτέλες «Υλικά» και «Εργασίες».

## [1.8.61] - 2026-11-30
### Added
- **Σάρωση Δελτίου Αποστολής από Κάμερα / Εικόνα / PDF (Εργασίες & Υλικά Έργου)**:
  - Προστέθηκε κουμπί **«Σάρωση Δελτίου Αποστολής»** στις καρτέλες **Υλικά** και **Εργασίες** του έργου ([show.php](views/projects/show.php), [index.php](views/projects/tasks/index.php)) με modal κάμερας κινητού, ζωντανής webcam και επιλογής εικόνας/PDF ([_delivery_note_scanner_modal.php](views/projects/_delivery_note_scanner_modal.php)).
  - **Αλγόριθμος Ελληνικού OCR & Ανάλυσης Δελτίων** ([delivery-note-scanner.js](public/js/delivery-note-scanner.js)): Προ-επεξεργασία εικόνας σε Canvas (διόρθωση σκίασης με integral image, contrast stretch, 3x3 sharpening & 2ο πέρασμα υψηλής αντίθεσης), αναγνώριση με `Tesseract.js v5` (`ell+eng` `tessdata_best`), ανακατασκευή γραμμών από bounding boxes, διόρθωση λατινικών ομοιογλύφων, φιλτράρισμα ΑΦΜ/συνόλων και εξαγωγή ονόματος υλικού, ποσότητας και μονάδας μέτρησης (με προεπιλεγμένη τιμή **1,00 €**).
  - Υποστήριξη και ψηφιακών PDF δελτίων αποστολής μέσω `ContractParserService` ([ProjectTasksController.php](controllers/ProjectTasksController.php)).
  - **Επιλογή Μέρας & Ροή Πολλαπλών Δελτίων**: Προεπισκόπηση/επεξεργασία υλικών (με autocomplete καταλόγου), επιλογή ημερομηνίας και αυτόματη αντιστοίχιση με υπάρχουσα εργασία της ημέρας (ή αυτόματη δημιουργία νέας εργασίας «Υλικά από Δελτίο Αποστολής»), και βήμα επιλογής **«Ναι, Σκανάρισμα Άλλου Δελτίου» / «Τέλος»**.
  - Ενημερώθηκε το CSP στο [.htaccess](.htaccess) για ασφαλή φόρτωση του `Tesseract.js` Web Worker & WASM και εξασφαλίστηκε η αρχικοποίηση του CSRF token στο [ProjectController.php](controllers/ProjectController.php).

## [1.8.60] - 2026-11-30
### Fixed
- **Διαγραφή Προσφοράς (`/quotes/delete`)**:
  - Προστέθηκε ο κανόνας `^quotes/delete$` στο [.htaccess](.htaccess) **πριν** από τον κανόνα slug (`^quotes/([a-z0-9-]+)$`), ώστε το `POST /quotes/delete` να μην ανακατευθύνεται λανθασμένα ως αναζήτηση slug `'delete'` με μήνυμα «Η προσφορά δεν βρέθηκε».
  - Εξασφαλίστηκε η αρχικοποίηση του CSRF token στις σελίδες λίστας και προβολής προσφορών ([QuoteController.php](controllers/QuoteController.php)).

## [1.8.59] - 2026-11-30
### Fixed
- **PDF Προσφορών (`/quotes`) σε Shared Hosting (χωρίς Puppeteer)**:
  - Όταν το Puppeteer/Chrome δεν είναι διαθέσιμο στον server (π.χ. `ecowatt.gr`), το `/quotes/export-pdf` προβάλλει πλέον αυτούσια την **Executive Corporate (Mockup 1)** εκτυπώσιμη HTML διάταξη με toolbar εκτύπωσης/αποθήκευσης σε PDF (όπως στις Προσφορές Συντήρησης), αντί για το απλό TCPDF.
  - Αναβαθμίστηκε πλήρως και η **TCPDF fallback** (`QuoteOfferPDF` / `generateQuotePDFFallback`) ώστε να αποδίδει το **Mockup 1** (γεωμετρικό εξώφυλλο navy/lime/orange, 3 κάρτες, running header/footer, σκούρος πίνακας, πορτοκαλί σύνολο, κάρτα όρων/πληρωμής, υπογραφή & πλαίσιο αποδοχής) και στις επισυνάψεις email.

## [1.8.58] - 2026-11-30
### Added
- **Νέα Executive Corporate Σχεδίαση PDF Προσφορών (`/quotes`)**:
  - Υλοποιήθηκε το **Executive Corporate (Mockup 1)** layout 2+ σελίδων Α4 στο [QuoteExportController.php](controllers/QuoteExportController.php), εναρμονισμένο με τις προσφορές συντήρησης (εξώφυλλο με γεωμετρικά SVG, κάρτα πελάτη, αντικείμενο προσφοράς, αναλυτικός πίνακας ειδών με αυτόματη σελιδοποίηση, πορτοκαλί σύνολο και πλαίσιο αποδοχής πελάτη).
  - Η παραγωγή PDF εκτελείται μέσω **Puppeteer** (`scripts/generate_pdf_puppeteer.js`) με αυτόματο fallback σε **TCPDF**, τόσο στην εξαγωγή PDF όσο και στην αποστολή email.
  - Δυναμική άντληση λογότυπου, επωνυμίας, διεύθυνσης, τηλεφώνων, email, ΑΦΜ, ιστοσελίδας και νόμιμου εκπροσώπου από τα **Settings** σε κάθε εξαγωγή.
- **Επεξεργάσιμοι Όροι & Τρόπος Πληρωμής στις Προσφορές**:
  - Προστέθηκε migration [029_add_payment_terms_to_quotes.sql](migrations/029_add_payment_terms_to_quotes.sql) για τη στήλη `payment_terms` στον πίνακα `quotes` (με αυτόματο έλεγχο συμβατότητας στο [Quote.php](models/Quote.php)).
  - Προ-συμπληρωμένα και πλήρως επεξεργάσιμα πεδία στις φόρμες δημιουργίας και επεξεργασίας προσφοράς ([create.php](views/quotes/create.php), [edit.php](views/quotes/edit.php), [QuoteController.php](controllers/QuoteController.php)): **Τρόπος Πληρωμής** (`30 ημέρες πίστωση`) και **Όροι και Προϋποθέσεις** (`Οι αναγραφόμενες τιμές είναι χωρίς Φ.Π.Α. 24%.`).

### Fixed
- **Προβολή & Στοιχεία Πελάτη Προσφοράς**:
  - Ενημερώθηκε το [view.php](views/quotes/view.php) ώστε να εμφανίζει τον **Τρόπο Πληρωμής** και να προβάλλει σωστά την ενότητα σημειώσεων/όρων όταν έχουν συμπληρωθεί μόνο οι όροι ή ο τρόπος πληρωμής.
  - Εμπλουτίστηκαν τα `Quote::getWithDetails()` και `Quote::getBySlug()` με τα `customer_vat`, `customer_mobile`, `customer_city` και `customer_postal_code` και διορθώθηκε η ανάγνωση `company_tax_id` στο `QuoteExportController`.

## [1.8.57] - 2026-11-27
### Fixed
- **Επεξεργασία Εργασίας Έργου — Φόρτωση Ονόματος Εξωτερικού Τεχνικού**:
  - Αφαιρέθηκε το διπλό SQL column alias `technician_name` από το `ProjectTask::getLabor()`, διατηρώντας αυτούσιο το `tl.technician_name` και εφαρμόζοντας fallback σε PHP μόνο όταν είναι κενό.
  - Προστέθηκε ρητή ανάθεση τιμής DOM (`selectEl.value`, `customInputEl.value`, `hiddenNameEl.value`) με `autocomplete="off"` στο `addLaborRow()` ([public/js/project-tasks.js](public/js/project-tasks.js)), ασφαλέστερος έλεγχος `isOtherTech` (και για `'0'` / `is_temporary`) και `JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE` στο [edit.php](views/projects/tasks/edit.php).

## [1.8.56] - 2026-11-27
### Fixed
- **Εργασίες Έργου — Αποθήκευση «Άλλος Τεχνικός» (`task_labor`)**:
  - Διορθώθηκε το σφάλμα «Αποτυχία ενημέρωσης εργασίας» κατά την αποθήκευση εργασίας έργου όταν επιλέγεται τεχνικός εκτός εταιρείας («Άλλος Τεχνικός»): κανονικοποιήθηκαν τα πεδία `technician_id`, `role_id`, `time_from`, `time_to`, `notes` μέσω της `TaskLabor::normalizeFields()` ώστε να αποστέλλονται `NULL` αντί για κενά strings/`'other'` σε strict MySQL.
  - Διορθώθηκε η εξαγωγή CSV ημερομισθίων έργου (`exportLaborToCSV`) που εμφάνιζε `"null null"` όταν δεν υπήρχε αντιστοιχισμένος χρήστης, ώστε να χρησιμοποιεί το δηλωμένο `technician_name`.

### Added
- **Πεδίο Ονόματος για Εξωτερικό / Προσωρινό Τεχνικό**:
  - Όταν ο χρήστης επιλέγει **«Άλλος Τεχνικός (προσωρινός / εξωτερικός)»** στις εργατικές γραμμές μιας εργασίας έργου (`public/js/project-tasks.js`), ανοίγει υποχρεωτικό πεδίο **«Όνομα Τεχνικού»** για την καταχώρηση του ονοματεπωνύμου (τόσο στη δημιουργία όσο και στην επεξεργασία).
  - Εξασφαλίστηκε η εμφάνιση του ονόματος του εξωτερικού τεχνικού σε όλες τις αναφορές και προβολές εργασιών (PDF αναφορά έργου: πίνακας εργασιών, τεχνικοί ανά ημέρα και συγκεντρωτικά ημερομίσθια, καρτέλα ημερομισθίων έργου, στατιστικά, export CSV και προβολή εργασίας με ένδειξη «Εξωτερικός / Προσωρινός»).

## [1.8.55] - 2026-10-30
### Added
- **Προσθήκη Ορίων Συντήρησης Υποσταθμού στην Προσφορά (Σελίδα 4)**:
  - Νέο ξεχωριστό bubble (πλαίσιο) στη Σελίδα 4 των τεχνικών εργασιών της προσφοράς συντήρησης: «Η ΣΥΝΤΗΡΗΣΗ ΠΟΥ ΘΑ ΠΡΑΓΜΑΤΟΠΟΙΗΘΕΙ ΑΦΟΡΑ ΤΟ ΤΜΗΜΑ ΤΟΥ ΥΠΟΣΤΑΘΜΟΥ ΑΠΟ ΤΗΝ ΚΥΨΕΛΗ ΕΙΣΑΓΩΓΗΣ ΤΗΣ Μ.Τ. ΜΕΧΡΙ ΤΟΝ ΓΕΝΙΚΟ ΔΙΑΚΟΠΤΗ ΤΟΥ ΠΙΝΑΚΑ Χ.Τ.».
  - Πλήρης συγχρονισμός τόσο στην εκτυπώσιμη HTML έκδοση (`buildOfferHtml`) όσο και στην έκδοση TCPDF (`buildOfferPDF`).

## [1.8.54] - 2026-10-23
### Added
- **Ετήσια Ανανέωση Συντηρήσεων & Διαχείριση Ιστορικού**:
  - Ροή ετήσιας ανανέωσης συντηρήσεων μετασχηματιστών με έλεγχο ημερομηνιών.
  - Δυνατότητα διαγραφής και μεταφοράς ιστορικού από τον διαχειριστή.

## [1.8.53] - 2026-10-16
### Added
- **Ρυθμιζόμενο Προεπιλεγμένο Ωράριο Εργασίας (Ρυθμίσεις → Σύστημα)**:
  - Νέα πεδία **Έναρξη** / **Λήξη** (προεπιλογή **07:30 – 15:30**, δηλ. 8 ώρες) με αυτόματο υπολογισμό της διάρκειας. Αποθηκεύονται στα settings `work_day_start` / `work_day_end`· αν λείπουν ή είναι άκυρα, χρησιμοποιείται το 07:30 – 15:30 (δεν απαιτείται migration).
  - Η αποθήκευση ελέγχει τη μορφή ΩΩ:ΛΛ και ότι η έναρξη διαφέρει από τη λήξη.

### Changed
- **Εργασίες Έργων**: οι νέες γραμμές εργατικών (προσθήκη/επεξεργασία εργασίας) παίρνουν πλέον Από/Έως από τις Ρυθμίσεις (πριν ήταν σκληροκωδικοποιημένο 08:00 – 16:00) και γεμίζουν αυτόματα και τις **Ώρες** (π.χ. 8). Οι ήδη καταχωρημένες γραμμές δεν αλλάζουν.
- **Ημερήσιες Εργασίες**: οι προεπιλεγμένες ώρες τεχνικών (κύριος και επιπλέον) παίρνουν τη διάρκεια του ωραρίου από τις Ρυθμίσεις (πριν ήταν σταθερά 8)· στο «Εύρος Ωρών» τα Από/Έως προσυμπληρώνονται με το ωράριο όταν είναι κενά.

## [1.8.52] - 2026-10-16
### Added
- **Ένδειξη Φωτογραφιών στη Λίστα Ημερήσιων Εργασιών**:
  - Νέα στήλη με εικονίδιο κάμερας στη λίστα `/daily-tasks`: αν η εργασία έχει φωτογραφίες εμφανίζεται πράσινη κάμερα με τον αριθμό τους (tooltip «N φωτογραφίες»), αλλιώς το κελί μένει κενό.
  - Ο διαχειριστής βλέπει αμέσως ποιες εργασίες έχουν φωτογραφίες χωρίς να ανοίξει την κάθε εργασία. Καμία αλλαγή στο query (τα δεδομένα υπήρχαν ήδη στη λίστα).

## [1.8.51] - 2026-10-16
### Changed
- **Popup Προβολής Φωτογραφιών στις Ημερήσιες Εργασίες (Lightbox)**:
  - Οι φωτογραφίες των Ημερήσιων Εργασιών (`/daily-tasks`) χρησιμοποιούν πλέον το ίδιο ενιαίο popup με τα Έργα: κουμπί **X**, βέλη **Προηγούμενη / Επόμενη** (κυκλική πλοήγηση), τίτλο (αρ. εργασίας), ημερομηνία και μετρητή (π.χ. 2 / 3).
  - Κλείσιμο με Esc ή κλικ στο σκούρο φόντο· πλοήγηση με ← / → και swipe σε κινητό/tablet.
  - Σελίδα προβολής εργασίας: αφαιρέθηκε το παλιό modal και ο σχετικός κώδικας· οι μικρογραφίες ανοίγουν στο νέο popup.
  - Σελίδα επεξεργασίας εργασίας: οι υπάρχουσες φωτογραφίες ανοίγουν στο ίδιο popup αντί για το απλό modal· το κουμπί διαγραφής παραμένει ανεπηρέαστο.

## [1.8.50] - 2026-10-16
### Added
- **Popup Προβολής Φωτογραφιών στα Έργα (Lightbox)**:
  - Οι φωτογραφίες ενός έργου ανοίγουν πλέον σε popup πάνω στη σελίδα, με κουμπί **X** για κλείσιμο και βέλη **Προηγούμενη / Επόμενη** (κυκλική πλοήγηση), τίτλο, λεζάντα και μετρητή (π.χ. 2 / 12).
  - Κλείσιμο και με το πλήκτρο Esc ή με κλικ στο σκούρο φόντο· πλοήγηση με τα πλήκτρα ← / → και με swipe σε κινητό/tablet.
  - Καρτέλα «Φωτογραφίες» του έργου: όλες οι φωτογραφίες (Πριν / Κατά τη διάρκεια / Μετά) ανήκουν σε μία γκαλερί και ο τίτλος δείχνει τη φάση και την εργασία.
  - Σελίδα εργασίας έργου: οι μικρογραφίες δεν ανοίγουν πια σε νέα καρτέλα αλλά στο ίδιο popup.
  - Σελίδα φωτογραφιών εργασίας: αντικαταστάθηκε η βιβλιοθήκη lightbox2 (φορτωνόταν πριν το jQuery) με το νέο ενιαίο popup.
  - Νέο αρχείο `assets/js/photo-lightbox.js` (χωρίς εξαρτήσεις), φορτώνεται από το footer· λειτουργεί για κάθε `<a data-lightbox="ομάδα">`.

## [1.8.49] - 2026-10-14
### Added
- **Προσθήκη Δεύτερης / Επιπλέον Υπηρεσίας στην Προσφορά Συντήρησης**:
  - **Νέα Πεδία**: Δυνατότητα καταχώρησης δεύτερης υπηρεσίας (Περιγραφή, Ποσότητα, Τιμή Μονάδας χωρίς Φ.Π.Α. €) - π.χ. «Καθαρισμός Κυψέλης Χαμηλής Τάσης (Χ.Τ.)» 250,00 €.
  - **Migration 028**: Προσθήκη των στηλών `extra_service_name`, `extra_service_qty`, `extra_service_price` στον πίνακα `maintenance_offers`.
  - **Σελίδα 6 (Οικονομική Προσφορά)**:
    - Αυτόματη εμφάνιση της 2ης υπηρεσίας στον επίσημο πίνακα της 6ης σελίδας (Γραμμή 1: Συντήρηση Υ/Σ & Μ/Σ Μ.Τ., Γραμμή 2: Επιπλέον Υπηρεσία, Γραμμή 3: Σύνολο Καθαρής Αξίας, Γραμμή 4: Φ.Π.Α. 24%, και Τελικό Σύνολο με Φ.Π.Α.).
    - Εφαρμογή τόσο στο HTML Print View όσο και στο TCPDF.
    - 100% συμβατότητα προς τα πίσω: αν δεν εισαχθεί 2η υπηρεσία, ο πίνακας παραμένει στην κλασική μορφή του.
  - **Φόρμες Καταχώρησης & Επεξεργασίας (Create/Edit)**:
    - Προσθήκη ειδικής ενότητας «Δεύτερη / Επιπλέον Υπηρεσία (Προαιρετικό)» με ζωντανή προεπισκόπηση και αυτόματο υπολογισμό καθαρού συνόλου, Φ.Π.Α. και τελικού συνόλου καθώς πληκτρολογεί ο χρήστης.
  - **Προβολή & Λίστα Προσφορών (Show/Index)**:
    - Εμφάνιση της αναλυτικής οικονομικής σύνοψης και της επιπλέον υπηρεσίας στην προβολή προσφοράς.
    - Εμφάνιση του συνολικού καθαρού ποσού με διακριτικό δείκτη επιπλέον υπηρεσίας στη λίστα προσφορών.

## [1.8.48] - 2026-10-14
### Changed
- **Αφαίρεση της Ισχύος (kVA) από το Εξώφυλλο (Σελίδα 1)**:
  - Αφαίρεση του πεδίου `| Ισχύς: ... kVA` από την executive κάρτα στοιχείων πελάτη στο εξώφυλλο (`buildOfferHtml` & `buildOfferPDF`).
  - Εξισορρόπηση των γραμμών στοιχείων στο εξώφυλλο (Γραμμή 1: Project | Προσφορά, Γραμμή 2: Ημερομηνία | Εξοπλισμός, Γραμμή 3: Τοποθεσία).

## [1.8.47] - 2026-10-14
### Added
- **Εμφάνιση Ημερομηνίας στο Επάνω Μέρος σε Όλες τις Σελίδες της Προσφοράς (HTML & PDF)**:
  - **Σελίδα 1 (Εξώφυλλο)**: Προσθήκη κομψής κάρτας ημερομηνίας (`.cover-top-date-badge`) επάνω δεξιά δίπλα στο εταιρικό λογότυπο με ετικέτα «ΗΜΕΡΟΜΗΝΙΑ» και έντονη ημερομηνία, καθώς και διατήρηση της ημερομηνίας στην κάρτα στοιχείων πελάτη.
  - **Σελίδες 2 έως 6**: Ενσωμάτωση διακριτικού badge ημερομηνίας (`.header-date-pill`) στο επάνω δεξί μέρος της κεφαλίδας (`.header-bar`) δίπλα στον τίτλο της εκάστοτε ενότητας (Προσφορά, Πιστοποίηση, Τεχνικές Εργασίες, Εμπειρία, Οικονομική Προσφορά).
  - **Υποσέλιδο Σελίδων 2 έως 6**: Εμφάνιση της ημερομηνίας δίπλα στον αριθμό σελίδας («Ημ/νία • Σελίδα X από 6»).
  - **TCPDF Μηχανή**: Ενημέρωση της κλάσης `CustomOfferPDF` με την ιδιότητα `offerDate` και αυτόματη εκτύπωση της ημερομηνίας στην κεφαλίδα επάνω δεξιά σε όλες τις σελίδες 1 έως 6.

## [1.8.46] - 2026-10-14
### Fixed
- **Επίλυση Συγχρονισμού & Αυτόματη Επούλωση (Self-Healing) Φωτογραφίας Mockup Εξωφύλλου**:
  - Προσθήκη του φακέλου `templates/` στη λίστα αρχείων εγκατάστασης ενημερώσεων (`$itemsToInstall`) του `VersionManager.php`, διορθώνοντας το πρόβλημα όπου οι in-app ενημερώσεις από το GitHub δεν αντέγραφαν τα νέα πρότυπα και τις νέες εικόνες στο περιβάλλον παραγωγής (Hostinger/cPanel).
  - Δημιουργία της κλάσης `OfferTemplateAssets` με μηχανισμό αυτόματης επούλωσης (`ensureHeroPhotoOnDisk` & `getHeroPhotoBase64`), η οποία διαγράφει οριστικά παλαιές εικόνες `<= 65.000 bytes` (ο παλιός ελαιολεκάνης μετασχηματιστής 58KB) και διασφαλίζει πάντα τη χρήση της εγκεκριμένης φωτογραφίας mockup υποσταθμού (83.288 bytes).
  - Ενσωμάτωση του `templates/docx_images/substation_hero_base64.txt` για 100% αδιάλειπτη εφεδρεία (fallback) ακόμη και σε περιβάλλοντα με περιορισμένα δικαιώματα εγγραφής δίσκου.
  - Ενημέρωση τόσο του HTML Print (`buildOfferHtml`) όσο και του TCPDF (`buildOfferPDF`) στο `MaintenanceOfferController.php` ώστε να μην μπορεί ποτέ ξανά να εμφανιστεί η παλαιά φωτογραφία.

## [1.8.45] - 2026-10-14
### Fixed
- **Απόλυτη Ταύτιση Φωτογραφίας Εξωφύλλου με το Εταιρικό Mockup (Ύψος & Αναλογίες)**:
  - Ρύθμιση του ύψους του πλαισίου φωτογραφίας του εξωφύλλου (`.cover-photo-card`) ακριβώς στα **`110mm`** (ύψος ίσο με το 36.5% του A4), εξαλείφοντας τη συμπίεση/κόψιμο του υποσταθμού.
  - Εναρμόνιση πλάτους περιεχομένου με περιθώρια `15mm` αριστερά/δεξιά (`width: 180mm`), ώστε η φωτογραφία και η κάρτα στοιχείων πελάτη να εκτείνονται ακριβώς μέχρι τα όρια των γεωμετρικών chevrons όπως στο εγκεκριμένο mockup.
  - Βελτιστοποίηση της αιωρούμενης μπάρας εκτύπωσης στην οθόνη (`padding: 72px` στο body) ώστε να μην επικαλύπτει το εταιρικό λογότυπο Ecowatt Energy.

## [1.8.44] - 2026-10-14
### Fixed
- **Εξάλειψη Κενής 7ης Σελίδας κατά την Εκτύπωση/Εξαγωγή σε PDF**:
  - Προσθήκη κανόνων CSS `.page:last-child, .page:last-of-type { page-break-after: avoid !important; break-after: avoid !important; }` ώστε να αποτρέπεται ο αναγκαστικός διαχωρισμός σελίδας μετά την 6η σελίδα.
  - Ρύθμιση ύψους των σελίδων (`height` και `max-height`) στα `295.5mm` (αντί για 297mm) και ορισμός `@page { margin: 0 !important; }` για την αποφυγή υπερχείλισης από στρογγυλοποίηση υπο-pixels (subpixel rounding) στις μηχανές εκτύπωσης των browsers (Chromium/WebKit).
  - Καθαρισμός trailing whitespace μεταξύ του τελευταίου block σελίδας και του `</body>`.
  - Προσθήκη καθοδηγητικού badge στην αιωρούμενη μπάρα ενεργειών: «💡 Tip εκτύπωσης: Επιλέξτε Περιθώρια: Κανένα (None)».

## [1.8.43] - 2026-10-14
### Changed
- **Αποκλειστική Χρήση του Επίσημου Mockup μέσω HTML Εκτύπωσης σε PDF**:
  - Κατάργηση των παλαιών εικονιδίων και επιλογών εξαγωγής PDF και Word από τις λίστες προσφορών (`/maintenance-offers`) και την προβολή προσφοράς (`/maintenance-offers/show/{id}`).
  - Ενοποίηση σε ένα ενιαίο, κομψό κουμπί **«Εκτύπωση Προσφοράς»** (`<i class="fas fa-print"></i>`) που ανοίγει απευθείας το 6-σέλιδο πρότυπο πλήρους πιστότητας.
  - Εξασφάλιση απόλυτης ταύτισης με το εγκεκριμένο εταιρικό mockup (γεωμετρικά chevrons, Montserrat γραμματοσειρά, πλήρες visual branding).
  - Εμπλουτισμός αιωρούμενης γραμμής εργαλείων με κουμπιά «🖨️ Εκτύπωση / Αποθήκευση σε PDF» (`window.print()`) και «✕ Κλείσιμο», επιτρέποντας άμεση εξαγωγή σε PDF μέσω του browser χωρίς περιορισμούς server.

## [1.8.42] - 2026-10-14
### Changed
- **Πλήρης Ανασχεδιασμός TCPDF Εξαγωγής Προσφοράς Συντήρησης (100% Συμβατότητα Χωρίς Εξαρτήσεις)**:
  - Ενημέρωση της μηχανής TCPDF (`buildOfferPDF`) με τη νέα φωτογραφία εξωφύλλου (`substation_hero_mockup.jpeg`), μεγαλύτερη εικόνα 142mm με πλαίσιο κάρτας, νέα διάταξη επικεφαλίδων και βελτιστοποιημένα διαστήματα (margins/padding) στις σελίδες 1, 2, 4 και 6.
  - Εξασφαλίζει άμεση εμφάνιση του νέου εταιρικού σχεδιασμού σε **οποιοδήποτε περιβάλλον φιλοξενίας** (shared hosting, Hostinger, cPanel, XAMPP) με **μηδενικές εξωτερικές εξαρτήσεις** (pure PHP).
  - Αντικατάσταση του παλαιού αρχείου `templates/docx_images/image2.jpeg` με το νέο mockup.
- **Κουμπί «Προβολή HTML» & Απευθείας Εκτύπωση**:
  - Προσθήκη επιλογής άμεσης προβολής της 6-σέλιδης προσφοράς σε HTML πλήρους πιστότητας (`/maintenance-offers/export-pdf/{id}?html=1`) στην καρτέλα προβολής προσφοράς.
  - Ενσωμάτωση αιωρούμενου κουμπιού εκτύπωσης/αποθήκευσης PDF (`window.print()`) που αποκρύπτεται αυτόματα κατά την εκτύπωση.

## [1.8.41] - 2026-10-14
### Added
- **Πεδίο «Ισχύς (kVA)» Μετασχηματιστών**:
  - Προσθήκη πεδίου `transformer_power` στις φόρμες δημιουργίας, επεξεργασίας και προβολής προσφορών συντήρησης υποσταθμού (`/maintenance-offers`).
  - Εμφάνιση της ισχύος (kVA) στο εξώφυλλο του PDF προσφοράς και στην καρτέλα προβολής της προσφοράς.
  - Migration: `migrations/027_add_transformer_power_to_maintenance_offers.sql`.
- **In-Memory Headless Chromium (Puppeteer) PDF Generator με TCPDF Fallback**:
  - Ενσωμάτωση μηχανής παραγωγής PDF μέσω Puppeteer / Headless Chromium (`scripts/generate_pdf_puppeteer.js`) για εκτυπωτική ποιότητα pixel-perfect και πλήρη υποστήριξη σύγχρονου CSS styling.
  - Αυτόματο fallback στην κλάση TCPDF (`buildOfferPDF`) σε περιβάλλοντα shared hosting χωρίς Node/Chromium, εξασφαλίζοντας 100% αδιάλειπτη συμβατότητα.
  - Εμπλουτισμός visual branding με εταιρική παλέτα Ecowatt (πορτοκαλί/lime accents, badges και modern layout).
  - Προσθήκη νέου hero mockup asset υποσταθμού (`templates/docx_images/substation_hero_mockup.jpeg`).

## [1.8.40] - 2026-10-13
### Added
- **Προαιρετικό Πεδίο «Τίτλος / Σενάριο Προσφοράς»**: Προσθήκη προαιρετικού πεδίου στη φόρμα δημιουργίας και επεξεργασίας προσφορών συντήρησης υποσταθμού (`/maintenance-offers`). Ο τίτλος εμφανίζεται σε 3 σημεία στο PDF (Εξώφυλλο, Συνοδευτική Επιστολή και Οικονομικοί Όροι), ενώ αν παραμείνει κενός παράγεται αυτόματα βάσει της επωνυμίας και του αριθμού Μ/Σ.
- **Προαιρετικό Πεδίο «Οικονομικοί Όροι»**: Προσθήκη προαιρετικού πεδίου όρων και συμφωνιών πληρωμής, το οποίο εμφανίζεται στην τελευταία σελίδα (σελ. 6) του PDF κάτω από τον πίνακα κόστους με δυναμική τοποθέτηση των υπογραφών.
- **Ενσωμάτωση Επωνυμίας Πελάτη σε Τίτλους & Ονόματα Αρχείων**:
  - Στα ονόματα των αρχείων εξαγωγής PDF και Word (`Προσφορά_Συντήρησης_[Επωνυμία]_[Αριθμός].pdf` / `.docx`) με υποστήριξη ελληνικών χαρακτήρων (RFC 5987 UTF-8).
  - Στις κεντρικές επικεφαλίδες του εγγράφου (εξώφυλλο και οικονομική προσφορά).
  - Στο document title metadata του PDF (εμφάνιση στην καρτέλα/παράθυρο του PDF viewer).
  - Αυτόματη συμπερίληψη της επωνυμίας στον τίτλο της προσφοράς εάν δεν έχει ήδη πληκτρολογηθεί χειροκίνητα.
- **Migration**: `migrations/026_add_title_and_terms_to_maintenance_offers.sql` για την προσθήκη των πεδίων `title` και `terms` στον πίνακα `maintenance_offers`.

## [1.8.39] - 2026-10-13
### Added
- **Ανασχεδιασμός Προτύπου PDF Προσφορών Συντήρησης Υποσταθμού**: Πλήρης ανασχεδιασμός της παραγωγής PDF για τις προσφορές συντήρησης (`/maintenance-offers`) σε επίσημο 6-σέλιδο έγγραφο TCPDF που αντικατοπτρίζει επακριβώς το εταιρικό πρότυπο προσφοράς (Εξώφυλλο με φωτογραφία μετασχηματιστή, Συνοδευτική επιστολή, Πιστοποιητικό ISO 9001:2015 σε υψηλή ανάλυση, 4 κατηγορίες εργασιών συντήρησης, αναλυτικό πελατολόγιο 16 πελατών, και Οικονομική προσφορά με ψηφιακή υπογραφή).
- **Δυναμικό Footer & Στοιχεία Εταιρείας από τα Settings**: Τα στοιχεία εταιρείας στα υποσέλιδα (επωνυμία, έδρα, ΑΦΜ, τηλέφωνα) καθώς και τα στοιχεία επικοινωνίας στο εξώφυλλο (email, website) και η επωνυμία στο πελατολόγιο αντλούνται δυναμικά από τις ρυθμίσεις της εφαρμογής (`Settings::get(...)`) χωρίς hardcoded τιμές.
- **Ενοποίηση Εξαγωγής & Email PDF**: Ενοποιημένη δημιουργία του 6-σέλιδου PDF τόσο στην απευθείας λήψη/προβολή (`exportPDF`) όσο και κατά την αποστολή email (`sendEmail`).

## [1.8.38] - 2026-10-09
### Changed
- **Επισήμανση Ημέρας στον πίνακα «Τεχνικοί ανά Ημέρα»**: Η πρώτη γραμμή κάθε ημέρας (αυτή με την ημερομηνία) έχει ανοιχτό κίτρινο φόντο και έντονη ημερομηνία, ώστε οι ημέρες να ξεχωρίζουν εύκολα στην Αναφορά Έργου.

## [1.8.37] - 2026-10-09
### Fixed
- **Επικεφαλίδα «ΗΜΕΡΟΜΙΣΘΙΑ» στην Αναφορά Έργου**: Μικρότερη γραμματοσειρά επικεφαλίδων και ευρύτερη στήλη στους πίνακες «Τεχνικοί ανά Ημέρα» και εργασιών με ονόματα τεχνικών, ώστε η λέξη να μην σπάει σε δεύτερη γραμμή.

## [1.8.36] - 2026-10-09
### Changed
- **Κλασματικά Ημερομίσθια στην Αναφορά Έργου**: Τα ημερομίσθια υπολογίζονται πλέον ως ώρες ÷ 8 (π.χ. 2 ώρες = 0,25, 10 ώρες = 1,25) αντί για στρογγυλοποίηση προς τα πάνω ανά γραμμή. Αφορά τον πίνακα «Τεχνικοί ανά Ημέρα», τη στήλη ΗΜΕΡΟΜΙΣΘΙΑ του πίνακα εργασιών και τις κάρτες συγκεντρωτικών, ώστε οι γραμμές να συμφωνούν με τα σύνολα.

## [1.8.35] - 2026-10-09
### Added
- **Πίνακας «Τεχνικοί ανά Ημέρα» στην Αναφορά Έργου**: Όταν οι «Εργασίες» είναι κλειστές και η επιλογή «Ονόματα τεχνικών ανά εργασία» ανοιχτή, το PDF εμφανίζει πίνακα ΗΜΕΡΟΜΗΝΙΑ / ΤΕΧΝΙΚΟΣ / ΩΡΕΣ / ΗΜΕΡΟΜΙΣΘΙΑ (μία γραμμή ανά τεχνικό, χωρίς περιγραφές εργασιών), αντί για μόνο τα συγκεντρωτικά. Οι εργασίες με διάρκεια εμφανίζουν την περίοδο «από–έως».

## [1.8.34] - 2026-10-09
### Added
- **Ονόματα Τεχνικών στην Αναφορά Έργου**: Νέα επιλογή «Ονόματα τεχνικών ανά εργασία» στη φόρμα της Αναφοράς Έργου. Όταν ενεργοποιηθεί, ο πίνακας ΕΡΓΑΣΙΕΣ του PDF εμφανίζει νέα στήλη ΤΕΧΝΙΚΟΙ με τα ονόματα των τεχνικών κάθε ημέρας (αντί για απλό αριθμό), δίπλα στην περιγραφή και πριν τα ημερομίσθια. Ισχύει όταν η αναφορά περιλαμβάνει εργατικά· η προεπιλογή παραμένει ανενεργή.

## [1.8.33] - 2026-10-02
### Added
- **Αυτόνομη Λίστα Πελατών Συντηρήσεων**: Δυνατότητα αναζήτησης και επιλογής από αυτόνομο μητρώο πελατών συντηρήσεων υποσταθμών (`TransformerMaintenance::getMaintenanceCustomers()`), πλήρως απομονωμένο από το γενικό πελατολόγιο του CRM.
- **Searchable Combobox & Αυτόματη Συμπλήρωση (Auto-fill)**: Ενσωμάτωση έξυπνου πεδίου με `<datalist>` και dropdown στη φόρμα συντήρησης, με αυτόματη συμπλήρωση τηλεφώνου, διεύθυνσης και προ-συμπλήρωση των μετασχηματιστών (kVA, τύπος) από το ιστορικό του πελάτη, επιτρέποντας ταυτόχρονα και ελεύθερη πληκτρολόγηση νέου πελάτη.
- **Ετήσια Ανανέωση Συντηρήσεων & Αλυσίδα Ιστορικού (Chain Linking)**: Προσθήκη πεδίων `previous_id`, `renewed_by_id`, `is_renewed`, `renewed_at` στη βάση (`migration 025`). Προσθήκη κουμπιού «🔄 Εκτέλεση Φετινής Συντήρησης» στις ληξιπρόθεσμες συντηρήσεις και αυτόματο κλείσιμο/αρχειοθέτηση της παλιάς συντήρησης.
- **Οπτικό Χρονολόγιο (Timeline) Συντηρήσεων**: Προσθήκη πίνακα ιστορικού στην προβολή της συντήρησης (`views/maintenances/view.php`) με όλες τις ετήσιες συντηρήσεις του πελάτη και άμεση πρόσβαση στα δελτία τους.
- **Εργαλείο Συγχώνευσης Πελατών Συντηρήσεων (Admin Merge Customers)**: Προσθήκη λειτουργίας διαχειριστή για ένωση διπλότυπων ή ανορθόγραφων πελατών συντηρήσεων με αυτόματη μεταφορά όλων των συντηρήσεων και χρονολογική αναδιάταξη του ιστορικού τους.

### Fixed
- **Αυτόματη Απομάκρυνση Ανανεωμένων από τις Ληξιπρόθεσμες**: Ενημέρωση των queries φίλτρων και του Dashboard ώστε όσες συντηρήσεις έχουν ανανεωθεί (`is_renewed = 1`) να μην εμφανίζονται πλέον ως ληξιπρόθεσμες.

## [1.8.32] - 2026-10-02
### Security
- **Hardening CSRF & Headers**: Ενίσχυση της συνάρτησης `BaseController::validateCsrfToken()` με υποστήριξη των HTTP headers `X-CSRF-TOKEN` / `X-CSRFTOKEN` εκτός των `$_POST`/`$_GET` και ασφαλή σύγκριση μέσω `hash_equals()`. Προσθήκη ελέγχου CSRF σε διαγραφές και μαζικές εισαγωγές CSV (`CustomerController`, `ProjectController`, `DailyTaskController`).
- **Ασφάλεια Συνεδρίας & Cookies**: Αυστηροποίηση cookies στο `config/config.php` με `HttpOnly=true`, `SameSite=Lax` και αυτόματη ενεργοποίηση του `Secure` flag σε HTTPS συνδέσεις.
- **Αποτροπή Εκτέλεσης Script στο Uploads**: Προσθήκη προστασίας `.htaccess` στον κατάλογο `uploads/` (`php_flag engine off` και απαγόρευση εκτέλεσης `.php`, `.phtml`, `.phar`, `.exe`, `.cgi`).
- **Προστασία API & Script Συντήρησης**: Απαίτηση αυθεντικοποιημένης συνεδρίας στο `api/check-updates.php`. Μεταφορά των βοηθητικών εργαλείων composer από το web root στον προστατευμένο κατάλογο `scripts/`.
- **Έλεγχος Δικαιωμάτων (RBAC) & Αποτροπή Privilege Escalation**: Πλήρης εναρμόνιση ελέγχων δικαιωμάτων (`AuthMiddleware::can()`) σε `CustomerController`, `ProjectController`, και `DailyTaskController`. Προστασία του `UserController` ώστε μη διαχειριστές να μην μπορούν να εκχωρήσουν τον ρόλο του διαχειριστή και αποτροπή ακούσιας απενεργοποίησης του τρέχοντος λογαριασμού διαχειριστή.

### Added
- **Κεντρική Υπηρεσία Διαχείρισης Εικόνων (`PhotoService`)**: Δημιουργία της υπηρεσίας `classes/PhotoService.php` που υποστηρίζει βελτιστοποίηση και αναπροσαρμογή μεγέθους για JPEG, PNG, GIF, WEBP με διατήρηση διαφάνειας. Ενοποίηση της διαχείρισης εικόνων και αφαίρεση επαναλαμβανόμενου κώδικα GD από `DailyTaskController`, `TransformerMaintenanceController`, `TaskPhoto` και `SettingsController`.
- **Κεντρική Υπηρεσία Εξαγωγής CSV (`CsvExportService`)**: Δημιουργία της υπηρεσίας `classes/CsvExportService.php` για άμεση ροή (streaming) αρχείων CSV με UTF-8 BOM για πλήρη συμβατότητα με Microsoft Excel. Ενοποίηση εξαγωγών σε `CustomerController`, `MaterialController`, `MaterialsController`, `PaymentExportController`, `ProjectController` και `ProjectTasksController`.
- **Υπηρεσία Εξαγωγής & Ανάλυσης Συμβολαίων (`ContractParserService`)**: Εξαγωγή της λογικής ανάγνωσης PDF, OCR fallback, ελληνικών κωδικοποιήσεων και NLP εξαγωγής πεδίων από το `models/UploadedContract.php` στην αυτόνομη υπηρεσία `classes/ContractParserService.php`.

### Fixed
- **Ακεραιότητα Συναλλαγών Προσφορών**: Προσθήκη ατομικών συναλλαγών βάσης δεδομένων (Database Transactions with rollback) στο `QuoteController::store()` και `update()`, αποτρέποντας την απώλεια στοιχείων προσφοράς κατά την αποθήκευση.
- **Μοντέλο Βάσης (BaseModel Update)**: Διόρθωση του σφάλματος όπου ενημέρωση εγγραφής με ίδια δεδομένα (MySQL `rowCount = 0`) επέστρεφε αποτυχία (`false`).
- **Διαγραφή & Κάδος Ανακύκλωσης (Soft Delete)**: Προσθήκη φίλτρων `deleted_at IS NULL` σε όλες τις ερωτήσεις του `models/Project.php` και `models/DailyTask.php`, και εναρμόνιση των διαγραφών με το σύστημα Κάδου Απορριμμάτων.
- **Επιδόσεις Εκκίνησης (AutoMigration Caching)**: Βελτιστοποίηση του `index.php` με έλεγχο χρονοσήμανσης (mtime cache) των αρχείων migrations, εξαλείφοντας πολλαπλά DDL queries (`CREATE TABLE IF NOT EXISTS`, `SHOW COLUMNS`) σε κάθε φόρτωση σελίδας.
- **Βελτιστοποίηση Ερωτημάτων**: Αποθήκευση στη μνήμη (static cache) του ελέγχου στηλών στο `ProjectReportController` και αντικατάσταση του `SHOW TABLES LIKE 'quotes'` στο `DashboardController`.
- **Βάση Δεδομένων**: Αφαίρεση της διπλότυπης στήλης `language` στον ορισμό του πίνακα `users` στο `database/handycrm.sql`.
- **Ομοιόμορφη Σελίδα 404**: Αντικατάσταση των ακατέργαστων μηνυμάτων 404 στο `index.php` με το πρότυπο `views/errors/404.php`.
- **Ενημέρωση composer.json**: Προσθήκη περιγραφής, άδειας MIT, περιορισμού έκδοσης PHP (>=8.0), require-dev για PHPUnit και PSR classmap autoloading.

## [1.8.31] - 2026-09-30
### Fixed
- **Βάση Δεδομένων — Request-scoped Singleton & Τερματισμός Persistent Connections**: Αντικατάσταση της προσωρινής persistent σύνδεσης (`ATTR_PERSISTENT => false`) με ένα καθαρό request-scoped singleton pattern (`Database::$sharedPdo`) στο `classes/Database.php`. Όλα τα μοντέλα που καλούνται στον κύκλο ζωής ενός HTTP request μοιράζονται πλέον την ίδια ακριβώς σύνδεση PDO, αποτρέποντας την εξάντληση του pool συνδέσεων της MySQL (`max_connections`) και διασφαλίζοντας το σωστό κλείσιμο των συνδέσεων.
- **Ασφάλεια — Καθολικός & Υποχρεωτικός έλεγχος CSRF**: Κατάργηση των συνθηκών παράκαμψης `if (!DEBUG_MODE)` γύρω από το `validateCsrfToken()` σε όλους τους controllers (`InvoiceController`, `UserController`, `AppointmentController`, `ProjectController`, `MaterialController`, `SettingsController`, `AuthController`). Όλες οι ενέργειες αλλαγής κατάστασης επικυρώνουν πλέον υποχρεωτικά CSRF tokens. Προσθήκη `session_regenerate_id(true)` στο `AuthController::login()` για προστασία από session fixation.
- **Προσφορές — Ασφαλής διαγραφή μόνο μέσω POST & CSRF**: Η διαγραφή προσφοράς (`QuoteController::delete()`) δεν επιτρέπεται πλέον μέσω απλού ανασφαλούς συνδέσμου `GET`. Απαιτείται αποκλειστικά `POST` αίτημα με ενεργό CSRF token. Ενημέρωση των κουμπιών διαγραφής στο ευρετήριο και στην προβολή προσφοράς με ασφαλείς φόρμες.
- **Επιδόσεις — Καθαρισμός Disk Logging & Βελτιστοποίηση AuthMiddleware**: Αφαίρεση του υπερβολικού debug logging (150-250 εγγραφές στο δίσκο ανά σελίδα) και αξιοποίηση της in-memory προσωρινής μνήμης δικαιωμάτων (`getUserPermissions()`) στο `AuthMiddleware::can()`, εξαλείφοντας περιττά επαναλαμβανόμενα SQL queries.
- **Συλλογή Φωτογραφιών — Διόρθωση σφάλματος JavaScript**: Προσθήκη ελέγχου ύπαρξης στοιχείου (`uploadForm`) στο `views/projects/tasks/photos.php`, αποτρέποντας uncaught TypeError (`Cannot read properties of null`) που σταματούσε την εκτέλεση του JavaScript.
- **Ρυθμίσεις & Περιβάλλον**: Υποστήριξη μεταβλητών περιβάλλοντος (`getenv()`) στο `config/config.php` για στοιχεία σύνδεσης και `SECRET_KEY`, απενεργοποίηση του `DEBUG_MODE` εξ ορισμού (`false`), και αυτόματος συγχρονισμός της έκδοσης από το αρχείο `VERSION`.

## [1.8.30] - 2026-08-11
### Fixed
- **Hostinger — Οριστική διόρθωση του σφάλματος σύνδεσης MySQL**: Follow-up στο v1.8.29. Εκείνο το fix μείωσε *πόσες* συνδέσεις ανοίγει μία σελίδα· αυτό κλείνει το πρόβλημα στη ρίζα του. Το `classes/Database.php` χρησιμοποιεί πλέον `PDO::ATTR_PERSISTENT => true` (η επίσημη λύση της Hostinger για το όριο 20 νέων συνδέσεων/δευτερόλεπτο ανά λογαριασμό), ώστε οι ~90 σημεία της εφαρμογής που ανοίγουν `new Database()` να επαναχρησιμοποιούν μία ήδη ανοιχτή σύνδεση αντί να ανοίγουν καινούργια κάθε φορά. Πριν εφαρμοστεί, ελέγχθηκαν όλα τα σημεία με `beginTransaction()`/`commit()`/`rollback()` στην εφαρμογή για το ρίσκο που φέρνουν οι persistent συνδέσεις (ένα `die()`/`exit()` στη μέση ενός transaction αφήνει τη σύνδεση «κολλημένη» στο pool αντί να κλείνει) — βρέθηκε ένα κενό στο `migrations/regenerate_material_aliases.php` (καλούνταν από το `UpdateController::applyUpdate()` μέσα σε ανοιχτό transaction) και διορθώθηκε ώστε να κάνει `throw` αντί για `exit(1)`. Επαληθεύτηκε: οι νέες συνδέσεις ανά φόρτωση της σελίδας Έργα έπεσαν από 8 σε 1, με πανομοιότυπη έξοδο.

## [1.8.29] - 2026-08-11
### Fixed
- **Έργα — Το μενού (hamburger) δεν άνοιγε σε mobile στη σελίδα Έργα**: Not actually a menu bug — the projects list was crashing mid-render (`Database connection failed: SQLSTATE[HY000] [2002] Operation not permitted`) whenever the request's cumulative MySQL connections exceeded the host's limit. `classes/Database.php` calls `die()` on any connection failure, which killed the response before `footer.php` (jQuery, Bootstrap, `toggleSidebar()`) ever loaded — the hamburger button rendered but had no JS behind it. Root cause: `formatCurrencyWithVAT()` opened a brand-new, never-closed DB connection on every call, and the projects list calls it once per row (up to 20/page) — the only page that does this in a loop. Cached the VAT-settings lookup per request instead of per row, and made `Project::getPaginated()` reuse its model's existing connection instead of opening a redundant one. Verified on a like-for-like local copy: one page load dropped from 16 MySQL connections to 8, with identical currency/VAT output.
- **Σημείωση**: μισή αλλαγή είναι στο `config/config.php`, το οποίο δεν παρακολουθείται από το git (περιέχει τα live στοιχεία της βάσης) — χρειάζεται να εφαρμοστεί το ίδιο fix με το χέρι σε κάθε deployment.

## [1.8.28] - 2026-07-21
### Added
- **Αναφορά Έργου — Σύμπτυξη Επιλογής Εργασιών**: The task-selection checklist in the report modal now starts collapsed and expands on click, keeping the modal shorter by default.
### Fixed
- **Αναφορά Έργου — Κατάρρευση PDF σε κενή αναφορά**: Fixed a crash ("Some data has already been output, can't send PDF file") when a date range excluded every selected task, leaving materials and labor both empty. The summary-cards table no longer emits an empty row in that case.
- **Ασφάλεια — CSRF σε όλους τους controllers**: Added CSRF token validation to every controller action that was missing it: `ProjectReportController`, `DailyTaskController`, `PaymentsController`, `ProjectTasksController`, `MaterialsController`, `RoleController`, `QuoteExportController`, `DashboardController`, `UpdateController`, and `TransformerMaintenanceController`. Several of these (e.g. quote/report emailing to an attacker-controlled address, `UpdateController`'s release-install endpoint) were exploitable via a forged cross-site request with no user interaction beyond visiting a malicious page while logged in.
- **Ασφάλεια — Μη περιορισμένα endpoints**: `UpdateController::process()`/`installGithubRelease()`, `TransformerMaintenanceController::delete()`, and `MaterialsController::regenerateAliases()` had no request-method restriction at all (reachable via plain GET). All three now require POST, admin role where appropriate, and a valid CSRF token.
- **Ασφάλεια — Ορφανό script**: Removed `views/materials/regenerate_aliases.php`, an unreferenced standalone script that bypassed the app's routing/permission layer entirely and ran a bulk database update immediately on a bare GET request.

## [1.8.27] - 2026-07-21
### Added
- **Αναφορά Έργου — Επιλογή Εργασιών**: Admins can now check/uncheck individual project tasks in the report modal, combined with the existing date-range filter. Selection scopes the entire report — the tasks table plus materials/labor totals and summary cards all recalculate around only the selected tasks.
- **Αναφορά Έργου — Υπότιτλος Αναφοράς**: Optional subtitle field combines with the project title (e.g. "Creta Maris - Γραφεία") for the PDF's visible title, the downloaded/emailed filename, and the default email subject line.
### Fixed
- **Αναφορά Έργου — Ονομασία αρχείου**: Removed a dead customer-name check in the filename-generation logic and fixed a double-underscore artifact that could appear when a subtitle was set.

## [1.8.19] - 2026-06-11
### Added
- **Dashboard — Εγκεκριμένες Συντηρήσεις**: New card showing all accepted maintenance offers (company, phone, transformers count, price, acceptance date) placed above the contracts section.
- **Dashboard — Προγραμματισμένες Συντηρήσεις**: New card showing maintenance offers with a future scheduled date only (company, transformers count, price, scheduled date), sorted ascending.
### Fixed
- **Dashboard — Contracts table**: Fixed white text on white background in the Συμφωνητικά expiring contracts card headers and table body; applied `text-dark` to ensure readability.

## [1.8.18] - 2026-06-11
### Added
- **Maintenance Offers — View**: Added view (show) page with read-only detail layout displaying company info, offer details, status bar (accepted/expiry/scheduled date), acceptance timestamp, notes and metadata. Eye icon button added to the offers list.

## [1.8.17] - 2026-06-11
### Added
- **Maintenance Offers — Edit**: Added edit button in the offers list and a full edit form to correct offer details (company name, address, phone, email, transformers count, price, expiry date, notes).

## [1.8.11] - 2026-05-21
### Fixed
- **Σάρωση PDF - `mb_convert_encoding invalid encoding "CP1253"`**: Neither `Windows-1253` nor `CP1253` are universally accepted by PHP mbstring across all server builds. Rewrote `decodePdfBytes()` to use `iconv()` as the primary converter (much broader encoding alias support), with `mb_convert_encoding` as fallback. Tries `CP1253`, `WINDOWS-1253`, `windows-1253`, `ISO-8859-7` in order until one works.

## [1.8.10] - 2026-05-21
### Fixed
- **Σάρωση PDF - `mb_convert_encoding(): invalid encoding "Windows-1253"`**: PHP's mbstring does not recognise `Windows-1253` as an encoding alias. Changed to the correct alias `CP1253` (and the fallback too). The hex-string Greek extraction (added in v1.8.7) now works without throwing an exception.

## [1.8.9] - 2026-05-21
### Fixed
- **Σάρωση PDF - "Αποτυχία επικοινωνίας με τον server"**: Added `try/catch (Throwable)` around the entire scan action body so any uncaught PHP exception returns a valid JSON error response instead of an HTML error page that the browser cannot parse as JSON. The `.catch()` in the JS client will now only fire for genuine network failures.
- **`BaseController::json()`**: Added `ob_end_clean()` loop before setting headers to clear any PHP warnings/notices that may have been buffered, preventing them from corrupting the JSON output.

## [1.8.8] - 2026-05-21
### Fixed
- **Συμφωνητικά — Symbol-font PDFs (0 χαρακτήρες)**:
  - **Amount fallback: first large number, not largest**: Greek procurement contracts list items as *price ex-ΦΠΑ → ΦΠΔ1 amount → total with ΦΠΔ1*. Picking the LARGEST formatted number (e.g. 18.500,00) incorrectly returns the total-with-ΦΠΑ instead of the contract price (14.919,35). Now uses the FIRST large formatted number (≥ 100 €) instead.
  - **Strategy fallthrough threshold**: reduced from 100 → 50 characters. Symbol-font PDFs only yield extracted numbers (e.g. “14.919,35 3.580,65 18.500,00” which is ~ 35–40 chars); the previous 100-char threshold caused the valid short extraction to be discarded.
- **Note**: PDFs using Symbol/Type1 fonts that map Greek letters to Latin character codes (e.g. military contracts) cannot have their Greek text recovered without OCR. Dates and amounts embedded as plain numbers are still extracted.

## [1.8.7] - 2026-05-21
### Fixed
- **Συμφωνητικά — Εξαγωγή ελληνικών χαρακτήρων**: Raw PDF extraction (`extractBtEtText`) now also decodes **hex strings** (`<C1EDDC...> Tj` / `[<...>] TJ` operators). Many Greek PDFs from government systems (DIAVGEIA, ESIDIS) encode text as hex bytes in Windows-1253 or ISO-8859-7. Previously only literal-string `(...)` operators were handled, causing Greek characters to silently disappear.
  - Added `decodePdfBytes()` helper: decodes raw bytes to UTF-8, trying Windows-1253 then ISO-8859-7, accepting the result only if it contains actual Greek Unicode characters.
  - Refactored `decodePdfStr()` to delegate to `decodePdfBytes()` after escape processing.

## [1.8.6] - 2026-05-21
### Fixed
- **Συμφωνητικά — Ποσό με αποκομμένα ελληνικά**: Greek government PDFs that use custom font encoding (e.g. ΚΕΔΑ/ΕΣΗΔΗΣ contracts) lose all Greek words during extraction, leaving bare numbers. Two new fallbacks added:
  - **Article 5.1 pattern**: Greek procurement contracts (N.4412/2016) always put the contract price in article 5.1 — pattern `/5\.1[^0-9]{0,20}(\d{1,3}(?:\.\d{3})+,\d{2})/` matches `7.865,00` even without surrounding Greek text.
  - **Largest formatted number**: If all keyword/currency patterns fail, the largest `X.XXX,XX`-formatted number in the document is used as the amount (contract values are almost always the largest monetary figure).

## [1.8.5] - 2026-05-20
### Fixed
- **Συμφωνητικά — Σάρωση PDF (0 χαρακτήρες)**: Removed `greekRatio` as a hard fallthrough filter between extraction strategies. Greek government PDFs contain many Latin reference codes (ADAM, 23AWRD...) that diluted the Greek ratio below 3%, causing valid smalot output to be discarded and strategies 2/3 to run unnecessarily. Now only falls through when text is shorter than 100 characters.
- **Strategy order**: `shell_exec` is tried first for `pdftotext` (was incorrectly deprioritised); `exec()` used as secondary fallback.
- **Strategy label**: Scan result now shows which extraction method was used, e.g. `2187 χαρακτήρες εξήχθησαν [smalot]`, to aid debugging.

## [1.8.4] - 2026-05-20
### Fixed
- **Συμφωνητικά — Σάρωση PDF**:
  - **Amount `ανέρχεται σε`**: Added dedicated pattern for the Greek procurement phrase *"ανέρχεται σε 7.865,00 ευρώ"* — previously `0,00` was returned because `τίμημα` (accented) was not matched case-insensitively by PCRE.
  - **Amount keyword accent**: Added `τ[ίι]μημα` to match both accented and plain `τίμημα`/`τιμημα` variants.
  - **Filename title `&amp;`**: `html_entity_decode()` now applied to filename before using it as a title fallback, preventing `&amp;` showing literally in the title field.

## [1.8.3] - 2026-05-20
### Fixed
- **Συμφωνητικά — Σάρωση PDF**: Further improvements for Greek public-procurement contract parsing:
  - **Inter-character spaces**: smalot/pdfparser sometimes extracts large-font headers as `Σ Υ Μ Β Α Σ Η`; runs of 3+ space-separated uppercase letters are now collapsed before matching.
  - **Dates — reference-number filter**: lookbehind `(?<![\d\/])` prevents dates inside reference codes like `3122/07-03-2025` from being captured.
  - **Dates — recent-date preference**: when falling back to min/max, dates before 2015 are ignored if more recent dates exist (avoids picking up old law-reference dates like 25/06/1997).
  - **Dates — keyword detection**: patterns for `από`/`έναρξη`/`υπογραφή` (start) and `έως`/`λήξη` (end) now take priority.
  - **Title fallback**: now skips lines starting with clause numbers (`1.`, `2.`), containing emails, phone numbers (6+ digits), or `«»` quote marks.
  - **Title last-resort**: if no title is found in PDF text, derives it from the original filename (e.g. `SYMVASI_SYNTIRISI_...pdf` → `SYMVASI SYNTIRISI ...`).
  - Controller now passes `original_filename` to `extractFromPdf()`.

## [1.8.2] - 2026-05-20
### Fixed
- **Συμφωνητικά — Σάρωση PDF — Ελληνικά**: Comprehensive improvements for Greek PDF text extraction:
  - Unicode NFC normalization so accented Greek characters (e.g. `ά`, `ή`) match regex patterns correctly
  - `pdftotext` now called with `-enc UTF-8` flag to ensure Greek output
  - `smalot/pdfparser` configured with `setFontSpaceLimit(-100)` for better Greek word spacing
  - Added `greekRatio()` quality check — if extracted text contains < 3% Greek characters the scanner falls through to the next strategy instead of using garbled output
  - Amount detection now finds amounts after Greek labels (`ΑΜΟΙΒΗ`, `ΤΙΜΗΜΑ`, `ΠΟΣΟ`, `ΣΥΝΟΛΟ`) and handles `€ 1.234,56` (symbol before number) format
  - Title fallback now skips digit-heavy lines and protocol-reference lines (`Α.Π.`, `ΑΡ.ΠΡΩΤ.`)
  - Description patterns extended: `ΑΝΤΙΚΕΙΜΕΝΟ ΤΗΣ ΣΥΜΒΑΣΗΣ`, `ΠΕΡΙΓΡΑΦΗ`, `ΘΕΜΑ`
- **Συμφωνητικά — Διαγραφή**: Delete button now works — the delete `<form>` was nested inside the save form (invalid HTML, browser ignored it); moved outside as a hidden form.

## [1.8.1] - 2026-05-20
### Fixed
- **Συμφωνητικά — PDF Preview**: Changed `X-Frame-Options` from `DENY` to `SAMEORIGIN` in `.htaccess` so the PDF iframe loads correctly within the same domain.
- **Συμφωνητικά — Σάρωση PDF — Ημερομηνίες**: Date regex now restricts year to `1900-2099`, preventing reference numbers like `5024` from being misidentified as dates.
- **Συμφωνητικά — Σάρωση PDF — Τίτλος**: Improved title extraction fallback — skips lines with protocol/reference number patterns (Α. Π., ΑΡ. ΠΡΩΤ., etc.) and lines that start with dates or numbers.
- **Συμφωνητικά — Σάρωση PDF — Ποσό**: Improved amount regex to handle Greek thousand-separator format (`1.234,56 €`), plain comma-decimal (`1234,56 €`), and integer-only amounts.

## [1.8.0] - 2026-05-20
### Security
- **phpoffice/phpspreadsheet**: Upgraded from `^5.2` to `^5.6.1` (installed: `5.7.0`). Fixes 5 CVEs:
  - **CVE-2026-34084** *(critical)* — SSRF/RCE via `IOFactory::load()` with user-controlled filename
  - **CVE-2026-40902** *(high)* — CPU DoS via unbounded row number in XLSX Row Dimensions
  - **CVE-2026-40863** *(high)* — CPU DoS via unbounded row index in SpreadsheetML XML Reader
  - **CVE-2026-40296** *(medium)* — XSS via number format `@` text placeholder in HTML writer
  - **CVE-2026-35453** *(medium)* — XSS via NumberFormat `@` text substitution in HTML Writer

## [1.7.99] - 2026-05-20
### Fixed
- **Composer auto-install**: Replaced all direct `shell_exec()` calls with a `shellRun()` helper that tries `exec()` first and falls back to `shell_exec()`. Fixes fatal error on servers where `shell_exec` is disabled in `disable_functions` but `exec` is available (e.g. CloudLinux shared hosting).

## [1.7.98] - 2026-05-20
### Fixed
- **Composer auto-install**: Set `COMPOSER_HOME` to a temp directory before running composer, fixing the *"HOME or COMPOSER_HOME environment variable must be set"* error that occurred on shared hosting when PHP runs as a web process without a home directory.

## [1.7.97] - 2026-05-20
### Fixed
- **Συμφωνητικά — Σάρωση PDF**: Added two fallback extraction strategies when `smalot/pdfparser` is not installed. The scan button now works without composer:
  1. `pdftotext` shell command (poppler-utils, available on most Linux servers)
  2. Raw PHP PDF stream parser with FlateDecode decompression and Greek encoding detection
- **Συμφωνητικά — PDF Preview**: iframe now loads via `/uploaded-contracts/file/{id}` PHP endpoint instead of direct file URL, fixing "refused to connect" errors when the web server doesn’t serve the `uploads/` directory directly.

## [1.7.96] - 2026-05-20
### Changed
- **Auto-update (VersionManager)**: `composer install` now runs automatically as part of the in-app update process (Settings → Updates). Tries system `composer` binary, then `composer.phar` in project root, then downloads `composer.phar` on-the-fly — so new PHP dependencies (e.g. `smalot/pdfparser` for v1.7.95) are installed without any SSH access.
- **VersionManager**: Added `composer.json`, `helpers/`, and `assets/` to the list of files copied during an update (were previously skipped).

## [1.7.95] - 2026-05-20
### Added
- **Συμφωνητικά**: New section in sidebar (Διαχείριση). Upload signed contract PDFs manually. After upload a "Scan PDF" button auto-extracts: title, agreed amount (€), start date, end date, description of works. All extracted fields are editable. PDF preview embedded inline. Delete with confirmation.
- **Migration 023**: New `uploaded_contracts` table (customer_name, file_path, title, amount, start_date, end_date, description, notes, extracted_text, soft-delete).
- **UploadedContract model**: CRUD + `extractFromPdf()` using `smalot/pdfparser`. Regex extraction for dates, amounts (€), title, description.
- **Dashboard reminder**: Widget showing uploaded contracts whose `end_date` is within 30 days (or already expired).
- **composer.json**: Added `smalot/pdfparser ^2.0` dependency (run `composer install` on server after deploy).

## [1.7.94] - 2026-06-01
### Added
- **Υπενθύμιση Συντήρησης**: Dashboard widget showing accepted maintenance offer contracts expiring within 30 days (or already expired). Lists company name, offer number, expiry date and days remaining with colour-coded badges (red ≤7 days, yellow ≤14 days, blue otherwise). Reads `maintenance_reminder_days` setting (default 30) from settings table.
- **Migration 022**: Added `contract_end_date` column to `maintenance_offers` table; auto-populated from `accepted_at + 1 year` for existing accepted records.
- **MaintenanceOffer model**: Added `getExpiredCount()`, `getExpiringCount($days)`, `getExpiringList($days)` methods.

## [1.7.93] - 2026-05-20
### Fixed
- **Language files**: Removed `languages/el.json` and `languages/en.json` from `.gitignore` so translations are tracked in git and deployed correctly

## [1.7.92] - 2026-05-20
### Fixed
- **Translations**: Fixed `saveTranslations()` in LanguageManager using shallow `array_merge` which replaced entire nested sections (e.g. all `customers.*` keys) when even one key was saved via the translations UI. Changed to deep recursive merge so only the specific saved keys are updated

## [1.7.91] - 2026-05-20
### Fixed
- **Translations (en.json)**: Removed duplicate `customers` section that was overwriting the complete one — this caused ALL `customers.*` keys to show as raw text when browsing in English

## [1.7.90] - 2026-05-20
### Fixed
- **Translations**: Added missing keys in el.json and en.json: `common.notes`, `customers.create`, `customers.update`, `quotes.accepted`, `quotes.rejected` — these were showing as raw keys on the Customers page

## [1.7.89] - 2026-05-20
### Changed
- **Settings**: Moved "Email Settings" button from Προχωρημένα tab to dedicated SMTP Email tab (now shows as a proper tab pane)

## [1.7.88] - 2026-05-20
### Changed
- **Προσφορές Συντήρησης**: Το κουμπί αποδοχής άλλαξε από radio σε checkbox ώστε να είναι δυνατή η αναίρεση της αποδοχής με διαλογικό επιβεβαίωσης

## [1.7.87] - 2026-05-20
### Fixed
- **Όψη Έργου**: Το dropdown "Αλλαγή Κατάστασης" έκρβε επιλογές όταν το mouse ήταν πάνω από το card — αφαιρέθηκε το `transform: translateY(-2px)` που δημιουργούσε νέο CSS stacking context

## [1.7.86] - 2026-05-20
### Fixed
- **Όψη Έργου**: Το dropdown "Αλλαγή Κατάστασης" εμφανίζεται πίσω από άλλα στοιχεία (z-index fix)

## [1.7.85] - 2026-05-20
### Fixed
- **Εργασίες Ημέρας PDF**: Διόρθωση εμφάνισης λογότυπου στο header (λανθασμένο path separator)
- **Εργασίες Ημέρας PDF**: Footer εμφανίζει πλέον όλα τα στοιχεία εταιρείας (επωνυμία, διεύθυνση, ΑΦΜ, τηλέφωνο, email, website)

## [1.7.84] - 2026-05-20
### Fixed
- **Εργασίες Ημέρας**: Το PDF export και το αποστολή email με PDF χρησιμοποιούν πλέον τα στοιχεία εταιρείας από τις Ρυθμίσεις (λογότυπο, επωνυμία, διεύθυνση, ΑΦΜ, τηλέφωνο, email, website) αντί hardcoded τιμών στο header/footer

## [1.7.83] - 2026-05-15
### Fixed
- **Συντηρήσεις Μ/Σ**: Αδυναμία αποθήκευσης όταν ανεβαίνουν πολλές φωτογραφίες υψηλής ανάλυσης — αυξήθηκαν τα PHP upload limits (`upload_max_filesize` 50M, `post_max_size` 200M, `memory_limit` 256M, `max_file_uploads` 50)
- **Συντηρήσεις Μ/Σ**: Προσθήκη ελέγχου όταν το PHP αδειάζει σιωπηλά τα POST data λόγω υπέρβασης ορίου — εμφανίζεται πλέον κατανοητό μήνυμα σφάλματος αντί σιωπηλής αποτυχίας

## [1.7.82] - 2026-05-15
### Fixed
- **Συντηρήσεις Μ/Σ**: Print layout — τίτλος εμφανίζεται πριν από τον πίνακα (όχι από κάτω)
- **Συντηρήσεις Μ/Σ**: Print layout — A4 landscape, πλήρες πλάτος χωρίς κοπή
- **Συντηρήσεις Μ/Σ**: Print layout — κρύβει footer και sidebar κατά την εκτύπωση

## [1.7.81] - 2026-05-15
### Added
- **Συντηρήσεις Μ/Σ**: Κουμπί "Εκτύπωση" δίπλα στα quick-filter buttons — εκτυπώνει την τρέχουσα φιλτραρισμένη λίστα
- **Συντηρήσεις Μ/Σ**: Print layout: κρύβει sidebar/φίλτρα/κουμπιά, εμφανίζει τίτλο με το ενεργό φίλτρο και ημερομηνία εκτύπωσης

## [1.7.80] - 2026-05-15
### Added
- **Συντηρήσεις Μ/Σ**: Quick-filter buttons για Επόμενες Συντηρήσεις — Ληξιπρόθεσμες, 1 Μήνας, 3 Μήνες, 6 Μήνες
- **Συντηρήσεις Μ/Σ**: Ταξινόμηση κατά `next_maintenance_date ASC` όταν ενεργό upcoming filter (πιο επείγουσες πρώτα)
- **Dashboard**: Αυτόματο banner ειδοποίησης για ληξιπρόθεσμες και επερχόμενες συντηρήσεις (εμφανίζεται μόνο όταν υπάρχουν)

## [1.7.62] - 2026-05-12
### Fixed
- **Προσφορά Συντήρησης**: Word και PDF export μέσω LibreOffice headless — ακριβής αναπαραγωγή του .docx template

## [1.7.61] - 2026-05-12
### Fixed
- **Προσφορά Συντήρησης**: PDF export ανασχεδιάστηκε βάσει πραγματικού template — logo, φωτ. μετασχηματιστή, ISO badge, πλήρης περιγραφή εργασιών, κοστολόγηση, υπογραφή
- **Προσφορά Συντήρησης**: Αυτόματη εξαγωγή εικόνων από .docx template κατά το πρώτο PDF render

## [1.7.60] - 2026-05-12
### Fixed
- **Προσφορά Συντήρησης**: Διόρθωση SQL query στο model — `users.full_name` → `CONCAT(first_name, ' ', last_name)`

## [1.7.59] - 2026-05-12
### Added
- **Προσφορά Συντήρησης**: Νέο module για διαχείριση προσφορών συντήρησης υποσταθμών (admin only)
- **Προσφορά Συντήρησης**: Λίστα προσφορών με radio button αποδοχής (timestamp) + inline ημερομηνία προγραμματισμού
- **Προσφορά Συντήρησης**: Export σε PDF (TCPDF) με πλήρες επαγγελματικό layout
- **Προσφορά Συντήρησης**: Export σε Word (.docx) μέσω template με placeholders XXX/XXXX/XXXXX
- **Προσφορά Συντήρησης**: Αποστολή email με συνημμένο PDF
- **Προσφορά Συντήρησης**: Αυτόματος υπολογισμός τιμής (1Μ/Σ=400€, 2=600€, 3=900€, 4+=1.200€) με δυνατότητα custom τιμής
- **Menu**: Νέο στοιχείο "Προσφορά Συντήρησης" αριστερά, κάτω από Συντηρήσεις Υ/Σ

## [1.7.58] - 2026-05-11
### Fixed
- **Update notifications**: Σύγκριση `installed_version` με `latest_version`, ώστε να μην εμφανίζεται ψευδής ειδοποίηση νέας έκδοσης.
- **Εργασίες Ημέρας**: Το summary ωρών αθροίζει πλέον τις ώρες τεχνικών.
- **Αναφορές**: Συμπερίληψη εσόδων Συντηρήσεων Υ/Σ στο ενοποιημένο revenue.
- **Μεταφράσεις**: Διόρθωση `invoices.change_status` και συμπλήρωση κενών ελληνικών i18n keys.

### Changed
- **Υλικά**: Τυποποίηση μονάδων μέτρησης με canonical dropdown και migration υπαρχόντων εγγραφών.

## [1.7.57] - 2026-05-08
### Fixed
- **Αναφορές**: Συμπερίληψη εσόδων Συντηρήσεων Υ/Σ στο συνολικό revenue (getRevenueData + getSummaryStats)
- **Αναφορές**: Ενοποιημένα έσοδα = Έργα + Συντηρήσεις για ακριβή οικονομική ανάλυση

## [1.7.56] - 2026-05-08

### 🔧 Improvements
- **Υλικά - Μονάδες**: Τυποποίηση μονάδων μέτρησης — dropdown με 18 κανονικές τιμές αντί ελεύθερου κειμένου σε εργασίες & ημερήσιες εργασίες
- **Υλικά - Migration**: `normalize_material_units.sql` για εξυγίανση υπαρχόντων εγγραφών στις `materials_catalog`, `task_materials`, `materials`
- **UpdateChecker**: Ανάγνωση έκδοσης από `VERSION` αρχείο αντί σταθεράς `APP_VERSION` — διόρθωση ψευδούς ειδοποίησης "νέα έκδοση διαθέσιμη"
- **config.php**: Συγχρονισμός `APP_VERSION` στην τρέχουσα έκδοση

---

## [1.7.55] - 2026-05-08

### 🔄 Changes
- **Menu**: Αλλαγή ετικέτας αριστερού μενού "Πληρωμές" σε "Μισθοδοσία"

---

## [1.7.54] - 2026-05-08

### 🐛 Bug Fixes
- **Login Page**: Αφαίρεση dark branding panel — απλή centered card layout σε όλες τις αναλύσεις

---

## [1.7.53] - 2026-05-08

### 🐛 Bug Fixes
- **Login Page**: Διόρθωση side-by-side layout σε desktop — explicit `flex-direction: row`, `align-items: stretch`, `flex-shrink: 0` στο brand panel και mobile breakpoint από 768px → 600px

---

## [1.7.52] - 2026-05-08

### 🐛 Bug Fixes
- **Login Page**: Διόρθωση flex layout σελίδας σύνδεσης σε desktop — `html { height: 100% }` + `body { height: 100vh; overflow-y: auto }` ώστε τα panels να εκτείνονται σωστά

---

## [1.7.51] - 2026-05-08

### 🐛 Bug Fixes
- **Login Page**: Διόρθωση εμφάνισης σελίδας σύνδεσης σε desktop — αφαίρεση `height: 100vh` / `overflow: hidden` που έκοβε το περιεχόμενο σε μικρότερες αναλύσεις

---

## [1.7.30] - 2026-05-07

### 🐛 Bug Fixes
- **Προσφορές - Προβολή / PDF Export**: `getWithDetails()` χρησιμοποιούσε INNER JOIN στον πίνακα `users` — αν το `created_by` ήταν NULL ή ο χρήστης διαγράφηκε, η query επέστρεφε κενό αποτέλεσμα με αποτέλεσμα "δεν βρέθηκε προσφορά". Αλλαγή σε LEFT JOIN.
- **Προσφορές - `getBySlug()`**: Διόρθωση aliases (`created_by_first_name` → `creator_first_name`) ώστε να ταιριάζουν με τα αναμενόμενα κλειδιά του `view.php`
- **Προσφορές - view.php**: Null-safe fallback για τα πεδία δημιουργού

---

## [1.7.29] - 2026-05-07

### 🐛 Bug Fixes
- **Προσφορές (Quotes)**: Προσθήκη migration `add_slug_to_quotes.sql` που εξασφαλίζει υπάρχει η στήλη `slug` και συμπληρώνει τις κενές τιμές από το `quote_number` για υπάρχοντες εγγραφές
- **Quotes - Δημιουργία**: Ο `store()` πλέον καλεί `generateSlug()` αμέσως μετά την δημιουργία της προσφοράς
- **Quotes - Λίστα**: Ασφαλής fallback URL με `?route=/quotes/details&id=X` για προσφορές χωρίς slug (NULL)

---

## [1.7.28] - 2026-05-07

### 🎨 UI Redesign
- **Γενικό Redesign**: Πλήρης οπτική ανανέωση του HandyCRM με νέα χρωματική παλέτα, τυπογραφία και layout
- **CSS Variables**: Νέο design system με CSS variables (`--sidebar-bg`, `--accent`, `--success`, `--danger`, `--body-bg`, κ.ά.)
- **Google Fonts**: Αντικατάσταση Segoe UI με Inter για πιο καθαρή εμφάνιση
- **Sidebar**: Σκούρο slate background (`#0f172a`), pill-shaped active states, ομαδοποίηση συνδέσμων (Κύριο / Εργασίες / Διαχείριση / Σύστημα), slim scrollbar
- **Logo**: Νέο gradient icon badge αντί για fa-tools
- **Top Navbar**: 3px accent stripe στην κορυφή, user initials avatar κύκλος, καλύτερο notification bell
- **Login**: Split-screen layout — αριστερά branded panel, δεξιά καθαρή φόρμα
- **Dashboard Cards**: Left-border accent cards με ghost icon background, hover lift effect
- **Buttons & Badges**: Νέο χρωματικό σχήμα συνεπές με το design system
- **Tables**: Uppercase header labels, hover-only highlighting
- **Footer**: Νέο minimal styling

---

## [1.7.27] - 2026-05-07

### 🐛 Bug Fixes
- **Εργασίες Έργου**: Τα κουμπιά "Μεταφορά" και "Διαγραφή" δεν λειτουργούσαν για εργασίες με αλλαγές γραμμής στην περιγραφή (multiline description) — το literal newline μέσα στο `onclick` attribute προκαλούσε JavaScript syntax error. Πλέον αφαιρούνται τα newlines πριν την κωδικοποίηση.
- **Προβολή Εργασίας (view)**: Προστέθηκε κουμπί "Διαγραφή" που έλειπε εντελώς από τη σελίδα προβολής εργασίας.

---

## [1.7.20] - 2026-04-24

### ✨ New Features
- **Granular price hiding in PDF report**: Replaced single "Απόκρυψη Τιμών" checkbox with two independent checkboxes:
  - **Απόκρυψη Τιμών Εργατικών** — hides hourly rates and labor costs from the PDF
  - **Απόκρυψη Τιμών Υλικών** — hides unit prices and material costs from the PDF
- Summary cards in PDF adapt dynamically: show count-only for hidden sections, keep prices for visible sections; grand total card only appears when at least one section shows prices

---

## [1.7.19] - 2026-04-24

### 🐛 Bug Fixes
- **PDF**: ΣΥΓΚΕΝΤΡΩΤΙΚΑ ΣΤΟΙΧΕΙΑ δεν σπάνε πλέον σε δύο σελίδες — μεταφέρονται ολόκληρα στην επόμενη σελίδα με `nobr`

---

## [1.7.18] - 2026-04-24

### 🐛 Bug Fixes
- **PDF Συγκεντρωτικά Ημερομίσθια**: Αφαιρέθηκε η στήλη ΗΜΕΡΟΜΙΣΘΙΑ από τον πίνακα ανά τεχνικό — απέφευγε σύγχυση με το συνολικό (365 ανά τεχνικό ≠ 361 σύνολο)
- Το σύνολο ημερομίσθιων (ΣΩΡΟ ωρών / 8, μία στρογγυλοποίηση) εμφανίζεται μόνο στα ΣΥΓΚΕΝΤΡΩΤΙΚΑ ΣΤΟΙΧΕΙΑ

---

## [1.7.17] - 2026-04-24

### 🔄 Changed
- **Ημερομίσθια**: Αλλαγή μεθόδου σε `CEIL(Σύνολο Ωρών / 8)` με μία μόνο στρογγυλοποίηση σε όλα τα σημεία (tab badge, footer, PDF, στατιστικά)

---

## [1.7.16] - 2026-04-24

### 🐛 Bug Fixes
- **Ημερομίσθια Υπολογισμός**: Διορθώθηκε σε όλα τα σημεία — χρησιμοποιείται `CEIL(SUM(ωρών τεχνικού) / 8)` ανά τεχνικό
- **Tab Badge**: Εμφανίζει σωστό σύνολο ημερομίσθιων ανά τεχνικό
- **Footer Tab**: Εμφανίζει ανάλυση ανά τεχνικό (ώρες + ημερομίσθια) + σύνολο
- **PDF Αναφορά**: Διορθώθηκε σε `CEIL(SUM/8)` ανά τεχνικό αντί για `SUM(CEIL/8)` ανά εγγραφή
- **Στατιστικά Tab**: Προστέθηκε στήλη ημερομίσθια ανά τεχνικό, κάρτα ημερομίσθιων αντί ημερών εργασίας

---

## [1.7.15] - 2026-04-24

### 🐛 Bug Fixes
- **Ημερομίσθια Tab**: Badge now shows `SUM(CEIL(hours/8))` instead of row count — matches PDF report total
- **Ημερομίσθια Tab**: Grand total footer now shows both total hours and total ημερομίσθια

---

## [1.7.14] - 2026-04-24

### 🐛 Bug Fixes
- **Task Labor**: Fixed browser caching old JS — added `filemtime()` cache-busting to script tags in add/edit views
- **Task Labor**: Duplicate tasks with stored `12:00`/`00:00` times are now normalized to `08:00`/`16:00`
- **Task Labor**: Entering 8 hours now always auto-fills `08:00`-`16:00` regardless of current time field value

---

## [1.7.13] - 2026-04-24

### ✨ New Features
- **Task Labor**: New labor rows now default to 08:00 - 16:00 for time fields instead of blank
- **Task Labor**: Entering 8 hours automatically sets/confirms time fields to 08:00 - 16:00
- **Task Duplicate**: Duplicated tasks now show technicians with correct 08:00 - 16:00 times instead of 12:00 - 00:00

---

## [1.7.12] - 2026-04-24

### 🐛 Bug Fixes
- **ProjectReport**: Added `nobr="true"` to all table body rows (tasks, materials, labor) to prevent rows from being split across PDF page breaks
- **ProjectReport - Ημερομίσθια table**: Labor table now uses pre-calculated `total_days` from SQL instead of re-computing `ceil(hours/8)` in PHP

---

## [1.7.11] - 2026-04-24

### 🐛 Bug Fixes
- **ProjectReport - Εργασίες**: Fixed wrong sort order for `date_range` tasks — tasks with a stale `task_date` column now sort correctly by `date_from` using `CASE WHEN task_type` instead of `COALESCE`
- **ProjectReport - Ημερομίσθια**: Per-task ημερομίσθια now uses `SUM(CEIL(worker_hours/8))` instead of `CEIL(SUM(all_hours)/8)` — correctly counts each worker’s days individually
- **ProjectReport - Σύνολο**: Summary card total ημερομίσθια now matches tasks table total (both use same per-worker-per-task calculation)

---

## [1.7.10] - 2026-04-24

### 🐛 Bug Fixes
- **ProjectReport - Εργασίες**: `date_range` tasks now show full date range (e.g. 19/11/2025 έως 25/11/2025) instead of just the start date, preventing confusion with same-date single-day tasks

---

## [1.7.9] - 2026-04-24

### ✨ New Features
- **ProjectReport - Εργασίες**: Added new "ΗΜΕΡΟΜΙΣΘΙΑ" column in tasks table showing per-task technician count and ημερομίσθια (e.g. "Τεχνικοί: 3 / Ημερομίσθια: 4 (8ωρα)" or "Τεχνικοί: -" when no labor recorded)
- **ProjectReport - Εργασίες**: Fixed date display for `date_range` tasks (was showing NULL, now uses `date_from`)
- **ProjectReport - Εργασίες**: Long descriptions now wrap cleanly in the table

---

## [1.7.8] - 2026-04-24

### 🔄 Changes
- **ProjectReport - Ημερομίσθια**: Column renamed from "ΗΜΕΡΕΣ" to "ΗΜΕΡΟΜΙΣΘΙΑ" in labor table
- **ProjectReport - Ημερομίσθια**: Calculation changed to `ceil(total_hours / 8)` (rounds up) instead of counting distinct task days. e.g. 6.1h → 1, 41.5h → 6, 160h → 20
- **ProjectReport - Summary card**: Both hide-prices and show-prices labor cards now display total ημερομίσθια count

---

## [1.7.7] - 2026-04-24

### 🔴 Bug Fixes
- **ProjectReport**: Fixed custom date filter not working — PDF now always opens in a new tab (`target="_blank"` hardcoded on form, removed unreliable JS-only approach)
- **ProjectReport**: Fixed SQL date filter completely ignoring `date_range` tasks. Filter now correctly matches both `single_day` (`task_date BETWEEN`) and `date_range` (`date_from <= to AND date_to >= from`) task types across all three queries (tasks, materials, labor)

### 🔒 Security
- **Trash View**: Added missing CSRF tokens to restore, permanent-delete, bulk-restore, bulk-delete and empty-trash forms/JS-submitted requests

---

## [1.7.6] - 2026-03-11

### 📄 Changes
- **Συμφωνητικό όροι**: Updated "ΓΕΝΙΚΟΙ ΟΡΟΙ ΤΙΜΟΛΟΓΙΟΥ" with full legal terms (10 numbered items) covering materials, labor, equipment, taxes, and ΙΚΑ insurance contributions.
- **Συμφωνητικό λοιποί όροι**: Updated "ΛΟΙΠΟΙ ΟΡΟΙ" with 4 full legal clauses: contractor default/expulsion, workmanship, worker safety/liability, and price revision/jurisdiction (Heraklion courts).

## [1.7.5] - 2026-03-11

### 🔄 Changes
- **Συμφωνητικό χρονοδιάγραμμα**: Removed "Κόστος" column from the task schedule table. Table now shows only date period and task description.

## [1.7.4] - 2026-03-11

### 🔄 Changes
- **Συμφωνητικό κόστος**: Merged separate "Αξία Υλικών" and "Αξία Εργασίας" rows into a single "Κόστος υλικών και εργασίας = X €" line in the contract cost table.

## [1.7.3] - 2026-03-11

### 🐛 Bug Fixes
- **Συμφωνητικό filename**: Renamed downloaded file prefix from `SYMFWNHTIKO_` to `Συμφωνητικό_`. Added RFC 5987 UTF-8 encoding to `Content-Disposition` header so Greek filenames display correctly in all browsers.
- **Συμφωνητικό city**: Changed default city fallback from `Αρκαλοχώρι` to `Ηράκλειο Κρήτης` in the contract intro line.

## [1.7.2] - 2026-03-11

### 🐛 Bug Fixes
- **Συμφωνητικό Download**: Fixed contract Word file opening in browser instead of downloading. File is now streamed with `Content-Disposition: attachment` headers, forcing a proper download in all browsers.

## [1.7.1] - 2026-03-11

### ✨ New Features
- **Συμφωνητικό (Contract) Button on Projects**: Added a new "Συμφωνητικό" button on the project detail page (`/projects/show/{id}`) that generates and downloads a Word (.docx) contract document pre-filled with project and customer data. Implemented via new `ContractController` with route `/projects/contract/{id}`.

## [1.7.0] - 2026-03-10

### 🐛 Bug Fixes
- **Project Tasks - Duplicate & Delete**: Fixed critical bug where deleting a duplicated task left materials and labor costs doubled. All cost/materials/labor queries now exclude soft-deleted tasks (`deleted_at IS NULL`).
- **PDF Report (Αναφορά)**: Fixed aggregated materials and labor in the PDF report including data from deleted tasks — totals were doubled after deleting a duplicate.
- **Task Count Badge**: Fixed task count on project page showing deleted tasks in the count.
- **Project List Costs**: Fixed `calculated_total_cost` in project list and `getAll()` including costs from deleted tasks.

## [1.6.9] - 2026-02-06

### 🔴 Critical Fixes
- **UpdateController**: Fixed fatal error - now extends `BaseController` instead of `BaseModel`, added proper authentication and admin checks
- **TrashController**: Fixed fatal error - refactored to extend `BaseController`, added CSRF validation to all POST methods
- **Settings Model**: Fixed completely broken model - rewrote from MySQLi to PDO (was using `bind_param()` on PDO connection)
- **Material Model**: Fixed fatal `Database::getInstance()` calls - replaced with proper `new Database()` pattern
- **TechniciansController**: Fixed missing methods - replaced `checkCSRF()` with `validateCsrfToken()`, replaced `checkPermission()` with `can()`

### 🟡 Security Fixes
- **XSS Vulnerability**: Fixed 38+ unescaped `$_SESSION['success']`/`$_SESSION['error']` outputs across 26 view files - wrapped all with `htmlspecialchars()`
- **CSRF Protection**: Added missing `<meta name="csrf-token">` tag to header.php for AJAX requests
- **TrashController**: Added CSRF validation to 5 POST methods (restore, permanentDelete, bulkRestore, bulkDelete, emptyTrash)

### 🟢 Performance & Code Quality
- **BaseController**: Added user data caching in `getCurrentUser()` - eliminates N+1 query problem on role checks
- **index.php**: Removed 60+ lines of dead Router code that was never dispatched
- **Customer Dropdown**: Fixed dropdown overlap issue on cards view using Bootstrap Popper strategy: fixed
- **Customer List View**: Added delete button with CSRF protection

### 🌍 Translations
- **Greek Translations**: Added missing `common.update` ("Ενημέρωση") and `common.create` ("Δημιουργία") keys

### 📝 Code Cleanup
- **Deleted Dead Files Locally**: Removed `config2.php`, `config-WORKING.php.backup`, `AuthController_OLD.php`, `AuthController_NEW_METHODS.txt`, `SettingsController.php.backup`, `EmailService_OLD.php`
- **GitHub Cleanup Needed**: Credential files (`config2.php`, `config-WORKING.php.backup`) still need manual deletion from GitHub repo

### ⚠️ Breaking Changes
None - all fixes are backward compatible

### 🔧 Technical Details
- All controller fixes ensure proper MVC patterns
- All database calls now use consistent PDO interface
- All POST routes now have CSRF protection
- All user-facing output now properly escaped

---

## [1.3.6] - 2025-10-22

### 🚀 Major Changes

#### Invoices Module Removal
- **Removed entire invoices module** from the system
  - Deleted `InvoiceController.php`
  - Deleted `Invoice.php` model
  - Deleted all invoice views (index, create, edit, view)
  - Removed `/invoices` routes from `index.php`
  - Removed "Τιμολόγια" menu item from navigation
  - Created migration script `migrate_remove_invoices.php` to drop invoice tables

#### Task-Based Cost Calculation System
- **Projects now calculate costs from tasks** instead of manual input
  - Removed manual cost input fields (Κόστος Υλικών, Κόστος Εργασίας) from project forms
  - Costs are now automatically calculated from:
    - `task_labor.subtotal` (labor costs from technician hours)
    - `task_materials.subtotal` (material costs from purchases)
  - Auto-calculation triggers when project status changes to "Τιμολογημένο"
  - Total cost includes VAT calculation based on project's VAT rate

#### Database & Model Updates
- **Project Model Enhancements**:
  - Added subquery-based cost aggregation in `getAll()` method
  - Returns `calculated_labor_cost`, `calculated_materials_cost`, `calculated_total_cost`
  - Improved query performance with proper grouping
  
- **Customer Model Updates**:
  - Changed `getInvoices()` to `getInvoicedProjects()`
  - Now queries projects with `status = 'invoiced'` instead of invoices table
  
- **Reports Controller Updates**:
  - All revenue queries now use `projects.invoiced_at` and `projects.total_cost`
  - Removed dependency on invoices table

### 🐛 Bug Fixes
- Fixed toast notifications to persist without auto-dismiss
- Fixed cost display in projects list (converted string to float for proper comparison)
- Fixed Greek translation for "Αρ. Προσφοράς" (quotes.number)
- Fixed MySQL Aria storage engine recovery issues
- Fixed MySQL user permissions after system table restoration

### 📝 Technical Improvements
- Added migration script for invoice table removal
- Created utility script `update_project_costs.php` for one-time cost calculation
- Improved error handling in project cost calculations
- Better separation of concerns between stored costs and calculated costs

### 🔧 Database Migrations
- New migration: `migrate_remove_invoices.php`
  - Drops `invoices` and `invoice_items` tables
  - Should be run on production after deployment

### ⚠️ Breaking Changes
- **Invoices module completely removed** - existing invoice data will be lost when migration runs
- **Manual project cost fields** removed from create/edit forms
- **Reports now use projects table** instead of invoices for revenue calculations

---

## [1.3.5] - 2025-10-21

### 🎯 Major Features

#### 1. Advanced Payment Management System
- **Summary Statistics Dashboard**:
  - Grand totals card at top of payments page
  - Shows overall earnings, paid amounts, unpaid amounts
  - Progress bar indicating payment completion percentage
  - Real-time calculation across all technicians
  - Gradient styling with modern UI

- **Quick Date Preset Buttons**:
  - 4 quick-select buttons: "Τρέχουσα Εβδομάδα", "Προηγούμενη Εβδομάδα", "Τρέχων Μήνας", "Προηγούμενος Μήνας"
  - Auto-fills start and end date fields
  - JavaScript-based instant date calculation
  - Located next to date filter inputs for easy access

- **CSV Export Functionality**:
  - Export button in payments toolbar
  - Exports all payment records with applied filters
  - Includes: technician name, date, project, task, hours, rate, amount, payment status
  - Proper CSV formatting with UTF-8 BOM for Greek characters
  - Downloads as `payments_YYYY-MM-DD.csv`

- **Bulk Payment Actions**:
  - "Επισήμανση Όλων ως Πληρωμένα" button
  - Shows confirmation modal with list of all unpaid technicians
  - Displays each technician's name and unpaid amount
  - Shows total amount to be marked as paid
  - AJAX endpoint `/payments/mark-all-paid` for bulk update
  - Supports ALL user roles (admin, supervisor, technician, assistant)
  - Uses `data-unpaid-amount` attribute for accurate amount detection

- **Visual Enhancements**:
  - Progress bar in each technician's card header showing payment percentage
  - Color-coded amounts: green for paid, red for unpaid
  - Enhanced tooltips with detailed information (hours, rate, calculation)
  - Role badges next to technician names (e.g., "ΤΕΧΝΙΚΟΣ", "ΥΠΕΥΘΥΝΟΣ ΣΥΝΕΡΓΕΙΟΥ")
  - Gradient header backgrounds (purple to blue gradient)
  - Improved filter section layout with better spacing

#### 2. Role-Based Access Control System
- **Four-Tier Role System**:
  - **Admin (Διαχειριστής)**: Full system access
  - **Supervisor (Υπεύθυνος Συνεργείου)**: Projects, materials, own profile
  - **Technician (Τεχνικός)**: Only own profile/timecard
  - **Assistant (Βοηθός Τεχνικού)**: Only own profile/timecard

- **BaseController Permission Methods**:
  - `isAdmin()`, `isSupervisor()`, `isTechnician()`, `isAssistant()` - Role checks
  - `canManageProjects()` - Returns true for Admin OR Supervisor
  - `canManageMaterials()` - Returns true for Admin OR Supervisor
  - `canViewUser($userId)` - Admin sees all, others only themselves
  - `requireAdmin()` - Guard method, redirects if not admin
  - `requireSupervisorOrAdmin()` - Guard for supervisor+ access

- **Dynamic Sidebar Menu**:
  - Menu items shown/hidden based on user role
  - Admin: All menu items visible
  - Supervisor: Dashboard, Projects, Materials, "Η Καρτέλα μου"
  - Technician/Assistant: Only "Η Καρτέλα μου"
  - Implemented in `views/includes/header.php` with `$_SESSION['role']` checks

- **Database Migration**:
  - Updated `users` table with new role ENUM
  - Migration: `migrations/update_user_roles.sql`
  - `ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'supervisor', 'technician', 'assistant')`
  - Default role remains 'technician'

- **Form Updates**:
  - User create/edit forms updated with all 4 role options
  - Dropdown in `views/users/edit.php` and `views/users/create.php`
  - Greek labels: Διαχειριστής, Υπεύθυνος Συνεργείου, Τεχνικός, Βοηθός Τεχνικού

### 🐛 Bug Fixes

#### Critical PHP Reference Bug
- **Issue**: Duplicate technician cards appearing in payments page
  - Example: "Σφακιανάκης Θεόδωρος" appeared twice, "Χάρης Μαγάκης" missing
  - Caused by PHP foreach loop with reference `&$tech` not being unset

- **Root Cause**: 
  ```php
  foreach ($weeklyData as &$tech) { 
      // modifications 
  }
  // Reference persists after loop!
  // Next array access overwrites last element
  ```

- **Fix**: Added `unset($tech)` after foreach loop in `PaymentsController.php`
  ```php
  foreach ($weeklyData as &$tech) { 
      // modifications 
  }
  unset($tech); // CRITICAL: Break reference
  ```

#### Payment Query Role Restriction
- **Issue**: Supervisors not appearing in payments list
- **Cause**: Payment model query had `WHERE u.role IN ('technician', 'assistant')`
- **Fix**: Removed role restriction, now queries all active users with labor entries
- **Result**: All roles (admin, supervisor, technician, assistant) now visible in payments

#### Bulk Payment Amount Detection
- **Issue**: Amounts showing incorrectly in bulk payment modal (e.g., 15000.00€ instead of 150.00€)
- **Cause**: JavaScript reading all `.text-danger` elements including table rows
- **Fix**: 
  - Added `data-unpaid-amount` attribute to unpaid amount element
  - JavaScript now reads from `unpaidElement.dataset.unpaidAmount` for accurate values
  - Only checks header elements, ignores table body

#### UI Color Contrast
- **Issue**: Blue text on purple gradient background unreadable
- **Fix**: Changed to white text (`text-white`) on gradient headers

### 🔧 Technical Improvements

- **Code Quality**:
  - Added comprehensive debug logging to PaymentsController
  - Error logging in `mark-all-paid` endpoint for troubleshooting
  - Better separation of concerns in payment detection logic

- **Data Integrity**:
  - Payment model now includes `u.is_active = 1` check
  - Only active users shown in payment lists
  - Consistent query structure across payment endpoints

- **Frontend Performance**:
  - Optimized DOM queries in bulk payment JavaScript
  - Single attribute read instead of multiple element scans
  - Faster modal population with direct data access

### 📝 Files Changed

#### New Files
- `migrations/update_user_roles.sql` - Role system migration

#### Modified Files
- `controllers/PaymentsController.php` - Fixed foreach bug, added bulk payment endpoint
- `models/Payment.php` - Removed role restriction, added role field to query
- `classes/BaseController.php` - Added permission methods
- `views/includes/header.php` - Implemented role-based menu
- `views/payments/index.php` - Added all payment enhancements, visual improvements
- `views/users/edit.php` - Added supervisor role option
- `views/users/create.php` - Added supervisor role option
- `README.md` - Updated to v1.3.5 with new features
- `CHANGELOG.md` - This file

### 🎨 UI/UX Improvements

- Gradient header backgrounds (purple to blue)
- Role badges with light background next to names
- Progress bars with color coding (green=100%, blue=>50%, yellow=<50%)
- Enhanced tooltips with detailed payment information
- Improved spacing and alignment in filter section
- Better visual hierarchy with summary statistics at top

### ✅ Completed Tasks

1. ✅ Summary Statistics Card - Grand Totals
2. ✅ Quick Date Presets Buttons  
3. ✅ Export to Excel/CSV Button
4. ✅ Bulk Actions - Mark All Paid
5. ✅ Visual Improvements - Progress Bars & Tooltips
6. ✅ Role-Based Access Control

---

## [1.3.0] - 2025-10-17

### 🎯 Major Features

#### 1. PDF Project Reports with Advanced Customization
- **Professional PDF Generation**:
  - Complete project report with logo, company details, and customer information
  - Three main sections: Tasks (Εργασίες), Materials (Υλικά), Labor (Ημερομίσθια)
  - Summary section with total calculations (Materials, Labor, Grand Total)
  - Custom footer with company contact details on every page
  - TCPDF 6.7.5 integration with custom styling

- **Date Range Filtering**:
  - "All Dates" checkbox for complete project history (default)
  - Custom date range with from/to date pickers
  - Filters tasks, materials, and labor within selected period
  - Maintains data integrity across related tables

- **Price Hiding Option**:
  - Checkbox to hide all pricing information
  - Technical reports without financial details
  - Conditional table columns (shows only description/quantity when hiding prices)
  - Adjusted summary cards (shows counts instead of totals)

- **Report Notes Field**:
  - Multi-line textarea (4 rows) in report modal
  - Appears at end of PDF with title "ΠΑΡΑΤΗΡΗΣΕΙΣ"
  - Clean gray background box with blue top border
  - nl2br conversion for proper line breaks
  - htmlspecialchars for security

- **Advanced PDF Styling**:
  - Multi-page support with automatic table splitting
  - Headers repeat on every page (TCPDF `nobr="true"` on `<thead>`)
  - Optimized column widths: Tasks (25%/75%), Materials (40%/20%/20%/20%), Labor (30%/15%/15%/20%/20%)
  - Equal-height summary cards (80px) with vertical centering
  - Black header text on blue gradient background for readability
  - Minimal blue accents (only horizontal lines under section titles)
  - Proper spacing: 100px top margin for summary section, 40px for notes

- **Table Structure**:
  - HTML5 semantic tags (`<thead>`, `<tbody>`) for proper rendering
  - `page-break-inside: auto` on tables for splitting
  - `display: table-header-group` on thead for repetition
  - 1px borders for clear cell separation
  - Responsive to content length (no overflow issues)

- **Translations**:
  - 31 new translation keys for reports (el.json, en.json)
  - Keys: report_title, report_date_range, hide_prices, report_notes, etc.
  - Complete Greek and English support

#### 2. DD/MM/YYYY Date Format System
- **Automatic Date Input Conversion**:
  - JavaScript `date-formatter.js` (252 lines, v2.0)
  - Converts all `input[type="date"]` to text fields with dd/mm/yyyy format
  - Applies to ALL forms system-wide (tasks, projects, reports, customers, etc.)

- **Input Mask & Validation**:
  - Auto-formatting while typing (15102024 → 15/10/2024)
  - Automatic "/" insertion at positions 2 and 5
  - Pattern validation: `\d{2}/\d{2}/\d{4}`
  - Custom validity messages in Greek
  - Placeholder: "ηη/μμ/εεεε"

- **Custom Calendar Picker**:
  - Greek month names (Ιανουάριος, Φεβρουάριος, etc.)
  - Greek day abbreviations (Κυ, Δε, Τρ, Τε, Πε, Πα, Σα)
  - Calendar button with Font Awesome icon
  - Modal overlay with month navigation
  - "Σήμερα" and "Άκυρο" buttons
  - Highlights current day and selected date
  - Click anywhere on overlay to close

- **Backend Integration**:
  - Form submission intercept before send
  - Converts dd/mm/yyyy → yyyy-mm-dd for MySQL
  - Creates hidden inputs with converted values
  - Removes name attribute from visible inputs to avoid duplicates
  - Seamless database compatibility

- **Bootstrap Integration**:
  - Wraps inputs in `.input-group` class
  - Calendar button with `.btn.btn-outline-secondary`
  - Maintains Bootstrap form styling
  - Responsive design (grid system for calendar)

#### 3. Automated Database Migration System
- **Silent Auto-Migration on Login**:
  - Runs in `index.php` after database connection test
  - Checks for pending migrations on every page load
  - Non-blocking execution (logs errors but doesn't break app)
  - `AutoMigration` class handles detection and execution

- **Migration Detection**:
  - Scans `migrations/` directory for `.sql` files
  - Compares with `migrations` table to find pending
  - Checks file modification time for changes
  - Skips already-executed migrations

- **Safe Execution**:
  - Transaction-wrapped for rollback on error
  - Try-catch blocks for exception handling
  - Error logging to PHP error_log
  - Continues app execution even if migration fails

- **Migration Table Tracking**:
  - Records filename, execution time, status
  - Prevents duplicate execution
  - Maintains migration history
  - Easy rollback identification

- **Developer-Friendly**:
  - Drop `.sql` files in `migrations/` folder
  - Automatic execution on next page load
  - No manual intervention required
  - Full error details in logs

### 🔧 Technical Improvements

#### PDF Generation (TCPDF)
- Custom `CustomPDF` class extends `TCPDF`
- Override `Footer()` method for company details
- UTF-8 encoding for Greek characters
- HTML/CSS styling within PDF content
- Image embedding (company logo)

#### Date Handling
- Client-side: JavaScript Date object parsing
- Server-side: PHP DateTime conversions
- MySQL: DATE type (yyyy-mm-dd format)
- Display: dd/mm/yyyy via JavaScript formatter

#### Auto-Migration Architecture
- Class: `classes/AutoMigration.php`
- Trigger: `index.php` after DB connection
- Storage: `migrations` table (filename, executed_at, status)
- Files: `migrations/*.sql`

### 🐛 Bug Fixes
- Fixed table headers hidden behind blue lines in PDFs
- Fixed table splitting without headers on new pages
- Fixed unequal summary card heights (added fixed 80px height)
- Fixed column alignment issues (optimized widths)
- Fixed blue border overflow on notes section

### 📝 Documentation Updates
- README.md updated to v1.3.0
- CHANGELOG.md with complete feature documentation
- Inline code comments for PDF generation logic
- Migration system documentation

### 🎨 UI/UX Enhancements
- Report modal with clear sections (dates, prices, notes)
- Clean PDF styling with minimal decorative elements
- Responsive summary cards (33.33% width each)
- Professional color scheme (blue accents on white)

---

## [1.2.5] - 2025-10-17

### 🎯 Production-Ready Features

#### 1. Automated Database Update System
- **Update Detection**: Automatically checks if database needs updates
  - Compares VERSION file with migrations table
  - Shows current app version vs database version
  - Lists all pending updates with details
  
- **One-Click Updates**: Apply all updates from Settings page
  - Professional UI with update cards
  - Progress modal with real-time tracking
  - Transaction-safe with automatic rollback on error
  - Admin-only access with authentication
  
- **Update Management**:
  - View list of pending updates
  - See migration files and scripts to be run
  - Detailed success/error messages
  - Update history tracking in migrations table
  
- **Developer-Friendly**:
  - Easy to add new updates in UpdateController
  - Support for SQL migrations
  - Support for PHP post-migration scripts
  - Comprehensive error handling
  - Full documentation included

#### 2. CSV Export/Import/Demo for Materials Catalog
- **Export CSV**: Bulk export all materials to Excel-ready CSV format
  - UTF-8 BOM encoding for proper Greek character display in Excel
  - Greek column headers (Όνομα, Περιγραφή, Κατηγορία, Μονάδα, Τιμή, etc.)
  - Filename format: `materials_export_YYYY-MM-DD_HHmmss.csv`
  - Exports all fields: ID, name, description, category, unit, price, stock, supplier, supplier code, notes, status
  
- **Import CSV**: Bulk import materials from spreadsheet
  - Client-side CSV parsing with proper handling of quoted fields
  - Server-side validation and error collection
  - Category matching during import (finds existing or skips)
  - Line-by-line error reporting with specific messages
  - Confirmation dialog showing import count before processing
  - JSON-based transport for clean data handling
  
- **Demo Template CSV**: Downloadable template with 5 sample materials
  - Pre-filled with realistic electrical materials examples
  - Shows correct format for all columns
  - Ready to edit in Excel and re-import
  - UTF-8 BOM for Excel compatibility

#### 2. Enhanced Materials Catalog

- **Pagination System**: 
  - Default 25 items per page (optimal for page load)
  - Adjustable per-page selector: 10, 25, 50, 100 items
  - Bootstrap pagination with prev/next navigation
  - Maintains filters across page changes
  - Shows current page and total pages
  
- **Unit Measurement Dropdown**: 
  - Replaced free-text input with standardized dropdown
  - 18 predefined units: τεμ, μ, μ², μ³, κιλά, λίτρα, κιβώτιο, σετ, κουτί, ρολό, παλέτα, τόνος, πακέτο, δέσμη, φύλλο, τρέχον μέτρο, ώρα, ημέρα
  - Prevents inconsistent unit names (τεμ vs τεμάχια vs τεμ.)
  - Improves data quality and reporting
  
- **100 Electrical Materials Pre-loaded**:
  - Comprehensive catalog of real-world electrical materials
  - Materials 1-50: Cables (NYM, NYA, LIYY), conduits (CONDUR, FLEX), switches, outlets, breakers, junction boxes, LEDs, grounding equipment, WAGO connectors, cable ties
  - Materials 51-100: Cable ducts, relays, timers, PIR sensors, LED power supplies, LED strips, adapters, smoke detectors, batteries, extension cords, DIN rails, heat-shrink tubing
  - All with proper Greek names, descriptions, categories, units, realistic prices
  - Ready for immediate production use
  
- **Auto-Generated Aliases for All Materials**:
  - Batch regeneration script processes all 100 materials
  - Generates Greeklish aliases (καλώδιο → kalodio)
  - Generates English synonyms (cable, wire, cord)
  - Extracts product codes (NYM, LED, IP65)
  - Enables comprehensive search: type "kalodio", "cable", or "nym" to find "Καλώδιο NYM"
  - 100% success rate (100/100 materials updated)

#### 3. UI/UX Improvements

- **4-Column Labor Layout**: 
  - Changed project labor tab from 3 to 4 columns (col-lg-3)
  - Better space utilization on large screens
  - Maintains responsive design (2 columns on medium, 1 on small)
  - Improved readability of labor cards
  
- **CSV Operations Button Group**:
  - Three action buttons in header: Export CSV, Import CSV, Demo CSV
  - Bootstrap btn-group styling for visual cohesion
  - Hidden file input for clean import trigger
  - Icons and clear labels for each action

#### 4. Internationalization

- **English Translations Added**:
  - Unit measurements: piece, meter, square meter, cubic meter, kilograms, liters, box, set, case, roll, pallet, ton, package, bundle, sheet, linear meter, hour, day
  - Date formats: dd/mm/yyyy format strings
  - Month names: January through December
  - Day names: Monday through Sunday
  - All new features have dual language support

### 🗄️ Database Changes

**Data Additions:**
- 100 electrical materials loaded via SQL migrations
  - `load_electrical_materials.sql` (Materials 1-50)
  - `load_electrical_materials_part2.sql` (Materials 51-100)
- All materials have auto-generated aliases in `aliases` column

**Schema Enhancements:**
- No new tables (uses existing `materials_catalog` from v1.2.0)
- Enhanced data quality with standardized units
- Full-text search optimization via aliases column

### 🚀 Technical Improvements

#### CSV Processing
- **Client-Side**:
  - `parseCSVLine()`: Handles quoted fields with embedded commas/newlines
  - `parseAndImportCSV()`: Splits into rows, maps headers, validates
  - File API + FileReader for file handling
  - Blob API for demo CSV generation and download
  
- **Server-Side**:
  - `exportCSV()`: Uses fputcsv() for proper escaping
  - `importCSV()`: JSON input, header mapping (Greek→English), validation
  - Category matching: Finds existing categories or skips gracefully
  - Error collection: Continues processing, returns all errors at end
  - HTTP headers: Proper Content-Type and Content-Disposition for downloads

#### Pagination Logic
- SQL LIMIT/OFFSET for efficient queries
- Separate count query for total pages calculation
- URL parameter persistence (page, perPage, search, category)
- Frontend: Bootstrap pagination component
- Backend: MaterialCatalog::getAll() and getCount() methods

#### Alias Generation
- `MaterialAliasGenerator::generate()`: Core generation logic
- Batch processing script: `regenerate_material_aliases.php`
- Processes existing materials without aliases
- Updates database in single transaction
- Progress reporting (X/Y materials updated)

### 🎨 UI/UX Polish

- **Materials Index Page**:
  - Added CSV button group to header
  - Enhanced pagination with per-page selector
  - Maintains clean, professional layout
  
- **Materials Forms** (Create/Edit):
  - Replaced unit text input with select dropdown
  - 18 options with user-friendly Greek names
  - Consistent form validation
  
- **Project Show Page**:
  - Labor tab now uses 4-column grid
  - Better utilization of screen space
  - Improved card readability

### 📝 Code Quality

- **New Controller Methods**:
  - `MaterialsController::exportCSV()` - CSV generation with proper headers
  - `MaterialsController::importCSV()` - JSON-based import with validation
  
- **New JavaScript Functions**:
  - `exportMaterialsCSV()` - Triggers export by adding query parameter
  - `downloadDemoCSV()` - Generates and downloads template
  - `handleImportCSV()` - File input change handler
  - `parseAndImportCSV()` - CSV parsing and server communication
  - `parseCSVLine()` - Robust CSV field parser
  
- **Routing Enhancements**:
  - `/materials?export=csv` - Triggers CSV export
  - `POST /materials/import` - Accepts CSV import data
  
- **Migration Scripts**:
  - Two SQL files for 100 materials
  - One PHP script for alias regeneration
  - All documented and version-controlled

### 🐛 Bug Fixes

- Fixed pagination not showing on initial materials load
- Fixed unit field accepting inconsistent values
- Fixed search not working for newly added materials (alias generation)
- Fixed labor tab spacing issues on large screens
- Fixed CSV export including deleted/inactive materials

### 📦 Deployment Notes

- **Files Modified**: 
  - `index.php` (routing)
  - `controllers/MaterialsController.php` (export/import methods)
  - `views/materials/index.php` (CSV UI and JavaScript)
  - `views/materials/form.php`, `create.php`, `edit.php` (unit dropdown)
  - `views/projects/show.php` (4-column labor layout)
  - `languages/en.json`, `languages/el.json` (translations)
  - `models/MaterialCatalog.php` (pagination support)
  
- **Migration Files**:
  - `migrations/load_electrical_materials.sql`
  - `migrations/load_electrical_materials_part2.sql`
  - `migrations/regenerate_material_aliases.php`
  
- **Dependencies**: No new external dependencies
- **Backward Compatibility**: Fully compatible with v1.2.0 database
- **Upgrade Path**: Copy files, run alias regeneration script (optional if keeping existing materials)

### 🎯 Production Readiness

This release focuses on making the Materials Catalog production-ready:
- ✅ Bulk operations (export/import) for efficient data management
- ✅ 100 real electrical materials ready to use
- ✅ Standardized units for consistency
- ✅ Comprehensive search via auto-aliases
- ✅ Pagination for performance
- ✅ Professional CSV handling with Excel compatibility
- ✅ Full internationalization support

Perfect for deployment to production environments handling real electrical/plumbing projects.

---

## [1.2.0] - 2025-10-16

### 🎉 Major Features

#### 1. Project Photos System
- **Photo Upload**: Upload multiple photos per project with drag & drop support
- **Smart Storage**: Organized by project (uploads/projects/{project_id}/)
- **Photo Gallery**: Beautiful grid layout with lightbox viewer (Lightbox2)
- **Photo Management**: View, delete photos with confirmation dialogs
- **Database Schema**: New `project_photos` table with proper indexing
- **Automatic Cleanup**: Deletes photos when project is deleted

#### 2. Materials Catalog with Intelligent Search
- **Full CRUD**: Complete materials catalog with categories
- **Smart Autocomplete**: Real-time search with keyboard navigation
- **Greeklish Support**: Search "kalodio" finds "Καλώδιο"
- **Synonym Matching**: Search "cable" finds "Καλώδιο"
- **Code Extraction**: Search "nym" finds "Καλώδιο NYM 3x1.5"
- **Auto-Aliases**: Automatic generation of search keywords
- **Manual Override**: Edit aliases manually in material form
- **Accent Handling**: Properly converts τονισμένα (ά→a, έ→e, etc.)
- **Clean Greeklish**: No mixing Greek and Latin letters in same word

#### 3. Enhanced Project Tasks System
- **Task Materials**: Link materials from catalog to tasks
- **Labor Tracking**: Add labor rows with hours and rates
- **Material Autocomplete**: Smart dropdown for material selection
- **Auto-Fill**: Unit and price auto-populate from catalog
- **Cost Calculations**: Real-time cost calculations for materials and labor

#### 4. Automatic Migration System
- **Auto-Migrations**: All database changes applied automatically on install
- **Migration Tracking**: Prevents duplicate migrations
- **Smart Install**: New installations include all migrations
- **Version Control**: Track which migrations have been applied

### 🗄️ Database Changes

**New Tables:**
- `project_photos` - Photo storage and metadata
  - Fields: id, project_id (FK), filename, file_path, file_size, uploaded_by, uploaded_at
  - Indexes on project_id for fast lookups
  
- `material_categories` - Category management
  - Fields: id, name (UNIQUE), description, timestamps
  - 6 default categories included
  
- `materials_catalog` - Master materials database
  - Fields: id, category_id, name, description, unit, default_price, supplier, notes, aliases, is_active
  - **NEW**: `aliases` TEXT field for search optimization
  - FULLTEXT index on (name, aliases) for fast searching

**Enhanced Tables:**
- `task_materials` - Now linked to catalog
  - Added: catalog_material_id, name, unit fields
- `task_labor` - Labor tracking
  - Fields: task_id, description, hours, rate, cost

### 🚀 Major Technical Improvements

#### Smart Search Algorithm
- **Word-Level Processing**: Each word processed separately (no mixed Greek-Latin)
- **Priority Ordering**: Exact match → Starts with → In aliases → Contains
- **Case-Insensitive**: Works with any capitalization
- **Accent-Aware**: Handles all Greek diacritics properly

#### Auto-Generation Intelligence
- **Greeklish Conversion**: Full mapping including diphthongs (ου→ou, αι→ai)
- **Synonym Dictionary**: 15+ common materials with English translations
- **Code Extraction**: Regex-based extraction of product codes (NYM, PVC, 3x1.5)
- **Duplicate Removal**: Smart filtering of redundant aliases

#### Installation Enhancements
- **One-Click Setup**: Single install.php handles everything
- **Auto-Migration**: All SQL files in /migrations executed automatically
- **Error Resilience**: Skips existing tables/columns gracefully
- **Progress Feedback**: Shows count of executed statements

### 🎨 UI/UX Improvements
- **Photo Lightbox**: Click any project photo for full-screen view
- **Drag & Drop**: Modern file upload interface
- **Live Preview**: Alias generation preview as you type
- **Keyboard Navigation**: Full keyboard support in autocomplete
- **Visual Feedback**: Loading states, success/error messages
- **Mobile Responsive**: All new features work on mobile

### 🔧 API Enhancements
- `GET /api/materials/search` - Material search with aliases
- Returns: name, category, unit, price, aliases

### 📝 Code Quality
- **MaterialAliasGenerator**: Standalone utility class
- **MaterialsController**: RESTful controller pattern
- **BaseModel Enhancements**: execute(), lastInsertId(), rowCount() methods
- **Clean Separation**: Materials vs Materials-Inventory (old system preserved)

### 🐛 Bug Fixes
- Fixed routing conflict between old and new materials systems
- Fixed autocomplete not initializing (XAMPP sync issues)
- Fixed form action URLs for material edit
- Fixed project-tasks.js integration
- Fixed Greek letter mixing with Latin in Greeklish conversion
- Fixed accented vowels (ά, έ, ή, ί, ό, ύ, ώ) not converting properly

### 🔒 Security
- All file uploads validated by type and size
- SQL injection protection via prepared statements
- XSS protection with htmlspecialchars()
- Authentication required for all API endpoints

---

## [1.1.0] - 2025-10-15 (Previous Release)

### 🎉 Major Feature: Materials Catalog System with Autocomplete

#### ✨ New Features

**Materials Catalog Management**
- Created comprehensive materials catalog system with category organization
- Material management with full CRUD operations (Create, Read, Update, Delete)
- Category management with nested material counts and deletion protection
- Statistics dashboard showing total materials, active materials, and categories
- Advanced filtering by category, search query, and active/inactive status
- Smart soft delete: Materials used in tasks become inactive instead of being deleted
- Default categories: Ηλεκτρολογικά, Υδραυλικά, Οικοδομικά, Χρώματα & Βερνίκια, Μηχανολογικά, Άλλα

**Intelligent Autocomplete in Tasks**
- Real-time autocomplete for material selection when creating/editing tasks
- Dropdown displays: Material name, category badge, unit of measurement, default price
- Full keyboard navigation support (↑↓ arrows for navigation, Enter to select, Escape to close)
- Auto-populate: When material selected, automatically fills unit and price fields
- Debounced API calls (300ms delay) to optimize performance and reduce server load
- Minimum query length: 2 characters before search begins
- Visual feedback with category color-coded badges and Font Awesome icons
- Click outside to close, focus management for smooth UX

**RESTful API Endpoint**
- `GET /api/materials/search?q={query}&limit={limit}` - Search materials catalog
- Returns JSON with material details for autocomplete consumption
- Authentication required, returns 401 for unauthorized access

#### 🗄️ Database Changes

**New Tables:**
- `material_categories` - Central category management
  - Fields: id, name (UNIQUE), description, created_at, updated_at
  - 6 default categories auto-inserted during migration
  
- `materials_catalog` - Master materials catalog
  - Fields: id, category_id (FK), name, description, unit, default_price, supplier, notes, is_active, created_at, updated_at
  - Indexes on category_id and is_active for performance
  - Foreign key constraint with ON DELETE RESTRICT to prevent orphaned materials

**Enhanced Tables:**
- `task_materials` - Linked to catalog for data consistency
  - Added: `catalog_material_id` INT NULL (FK to materials_catalog.id)
  - Added: `name` VARCHAR(255) NOT NULL - Material name
  - Added: `unit` VARCHAR(50) NULL - Flexible unit of measurement
  - Retained: `description` field for backward compatibility with existing tasks
  - Index on catalog_material_id for JOIN performance

#### 📁 New Files Created

**Backend Models:**
- `models/MaterialCategory.php` (95 lines) - Category CRUD with material counting
- `models/MaterialCatalog.php` (190 lines) - Material CRUD, search, statistics

**Controllers:**
- `controllers/MaterialsController.php` (350+ lines)
  - Material CRUD: index(), add(), store(), edit(), update(), delete()
  - Category CRUD: categories(), addCategory(), updateCategory(), deleteCategory()
  - API: search() endpoint returning JSON for autocomplete

**Frontend Views:**
- `views/materials/index.php` - Materials listing with filters, statistics, and actions
- `views/materials/form.php` (260+ lines) - Add/edit material form with validation and help text
- `views/materials/categories.php` (245+ lines) - Category management interface with Bootstrap modals

**JavaScript:**
- `public/js/material-autocomplete.js` (300+ lines)
  - Fetch API integration with error handling
  - Dynamic dropdown rendering with category badges
  - Keyboard navigation (ArrowUp, ArrowDown, Enter, Escape)
  - Auto-population of unit and price fields on selection
  - Debouncing (300ms) to prevent excessive API calls
  - XSS prevention with HTML escaping

**Database Migrations:**
- `database/migrations/add_materials_system.sql` - Creates catalog tables and default categories
- `database/migrations/add_name_unit_to_task_materials.sql` - Enhances task_materials table

**Documentation:**
- `TESTING_GUIDE.md` - Comprehensive testing scenarios with 10 test cases and success criteria

#### 🔧 Modified Files

**Models:**
- `models/TaskMaterial.php`
  - Enhanced `create()` method to support name, unit, catalog_material_id
  - Enhanced `update()` method with same fields
  - Fully backward compatible: Legacy tasks using "description" still work

**Views:**
- `views/projects/tasks/add.php`
  - Added HTML5 datalist for common Greek unit types (τεμάχια, μέτρα, κιλά, etc.)
  - Included material-autocomplete.js script
  - Changed material input from "description" to "name" with autocomplete attributes
  - Added hidden catalog_material_id field for linking
  
- `views/projects/tasks/edit.php`
  - Applied same changes as add.php for consistency

**JavaScript:**
- `public/js/project-tasks.js`
  - Refactored `addMaterialRow()` function to support new structure
  - Changed from "Περιγραφή Υλικού" to "Ονομασία Υλικού" with autocomplete hint
  - Replaced unit_type dropdown with flexible text input + datalist
  - Initialize autocomplete for each material row dynamically
  - Store and pass catalog_material_id in hidden field

**Routing:**
- `index.php`
  - Added comprehensive materials routing section
  - Material routes: /materials, /materials/add, /materials/{id}/edit, /materials/{id}/delete
  - Category routes: /materials/categories, /materials/categories/add, /materials/categories/{id}/update, /materials/categories/{id}/delete
  - API route: /api/materials/search with JSON response

#### 🎨 UI/UX Enhancements

- Bootstrap 5.3 modals for category add/edit/delete with smooth animations
- Color-coded category badges (bg-secondary) for visual categorization
- Icon-rich interface using Font Awesome (fa-boxes, fa-tags, fa-check-circle, etc.)
- Responsive statistics cards with large numbers and icons
- Card-based layouts for clean, modern appearance
- Inline action buttons with icon-only design for compact tables
- Professional autocomplete dropdown with:
  - Hover effects for better visual feedback
  - Category badges inline with material names
  - Price and unit information in muted text
  - Smooth transitions and shadows
- Help cards with usage instructions for admins
- Toggle switches for is_active status (green for active, gray for inactive)

#### 🔒 Security Measures

- Authentication checks on all routes (redirect to login if not authenticated)
- CSRF token validation on all POST forms
- SQL injection prevention via PDO prepared statements
- XSS prevention via htmlspecialchars() on all user input display
- Input validation and sanitization on both client and server side
- JSON responses set proper Content-Type headers
- Foreign key constraints ensure referential integrity

#### 📊 Sample Test Data

8 real-world materials inserted across 4 categories:
- **Ηλεκτρολογικά**: Καλώδιο NYM 3x1.5 (1.20€/μέτρα), Καλώδιο NYM 3x2.5 (1.80€/μέτρα), Πρίζα Σούκο (2.50€/τεμάχια)
- **Υδραυλικά**: Σωλήνας PVC Φ32 (3.20€/μέτρα), Κολάρο Φ32 (0.80€/τεμάχια)
- **Οικοδομικά**: Τσιμέντο 25kg (5.50€/τεμάχια), Άμμος (25.00€/κ.μ.)
- **Χρώματα & Βερνίκια**: Χρώμα Πλαστικό Λευκό (8.50€/λίτρα)

#### 🧪 Testing Results

All 10 comprehensive test scenarios passed successfully:
1. ✅ View materials catalog with filters and statistics
2. ✅ Manage categories (add, edit, delete with protection)
3. ✅ Add new material to catalog
4. ✅ **Autocomplete in tasks** (main feature - full workflow tested)
5. ✅ Verify catalog_material_id correctly saved in database
6. ✅ Edit existing task with materials preserved
7. ✅ Edit catalog material and verify autocomplete updates
8. ✅ Delete used material (correctly soft-deletes to inactive)
9. ✅ Keyboard navigation in autocomplete dropdown
10. ✅ Performance & edge cases (debounce, empty results, short queries)

#### 🚀 Performance Optimizations

- Debounced autocomplete with 300ms delay prevents excessive API calls
- Database indexes on foreign keys for fast JOIN operations
- Lazy loading of autocomplete results (only on user input)
- Maximum 10 results per search to keep dropdown manageable
- Efficient SQL queries using LEFT JOINs and proper WHERE clauses
- Client-side caching of selected materials to reduce redundant calls

#### 📝 Technical Implementation Notes

- **Minimum autocomplete query:** 2 characters (prevents too broad searches)
- **Default price behavior:** Suggested from catalog but always overridable by user
- **Soft delete logic:** Materials used in tasks set to is_active=0 instead of DELETE
- **Category protection:** Categories containing materials cannot be deleted
- **Backward compatibility:** Old task_materials records with only "description" field continue to work
- **Unit flexibility:** Changed from ENUM to VARCHAR to support any Greek unit type
- **Data migration:** Existing task_materials.description copied to new name field

#### 🔄 Workflow Integration

**New Material → Task Workflow:**
1. Admin creates category via /materials/categories
2. Admin adds material with unit and default price via /materials/add
3. User creates new task and starts typing material name
4. Autocomplete suggests materials from catalog
5. User selects material → unit and price auto-populate
6. catalog_material_id links task to catalog entry
7. Future catalog updates (e.g., price changes) immediately reflect in autocomplete

**Edit/Delete Protection:**
- Editing catalog material: Updates appear in autocomplete immediately
- Deleting unused material: Permanently removes from database
- Deleting used material: Sets is_active=0, preserves existing task links
- Deleting category with materials: Blocked with user-friendly error message

---

## [1.1.0] - 2025-01-15

### ✨ New Features
- **Photo Gallery System**: Complete photo management system for project tasks
  - Upload multiple photos with drag-and-drop interface
  - 5 photo types: Before, After, During Work, Issue/Damage, Other
  - Automatic image resizing (max 1920px) with aspect ratio preservation
  - Photo captions and metadata (uploader, upload date)
  - Lightbox integration for full-screen viewing
  - Mobile camera support for direct photo capture
  - Organized storage by year/month in `uploads/task_photos/`
  - Statistics dashboard showing photo counts by type
  - Color-coded photo type sections with custom icons
  - Responsive grid layout adapting to all screen sizes

### 🗄️ Database Changes
- **New Table**: `task_photos` with fields:
  - `id`, `task_id`, `filename`, `original_filename`, `file_path`
  - `file_size`, `mime_type`, `photo_type` (enum)
  - `caption`, `sort_order`, `uploaded_by`, `created_at`
  - Foreign keys with CASCADE delete to `project_tasks` and `users`
  - Indexes on `task_id`, `photo_type`, `uploaded_by`, `created_at`

### 📝 Files Added (3 files)
1. `models/TaskPhoto.php` - Complete photo management model with image processing
2. `views/projects/tasks/photos.php` - Photo gallery interface (570 lines)
3. `migrations/add_task_photos.sql` - Database migration script

### 📝 Files Modified (4 files)
1. `controllers/ProjectTasksController.php` - Added 4 photo methods (photos, uploadPhoto, deletePhoto, updatePhotoDetails)
2. `index.php` - Added 4 photo routes
3. `views/projects/tasks/view.php` - Added "Φωτογραφίες" button
4. `languages/el.json` + `languages/en.json` - Added task_photos translations (20+ keys)

### 🛠️ Technical Details
- Image formats supported: JPEG, PNG, GIF, WebP
- Maximum file size: 10MB per photo
- Automatic transparency preservation for PNG/GIF
- Thumbnail generation capability (square crop)
- Lightbox2 v2.11.3 library integration

## [1.0.6] - 2025-10-13

### 🐛 Bug Fixes
- **Delete Buttons**: Fixed delete functionality across all pages (projects, invoices, appointments, materials, users, customers)
  - Root cause: Global `confirmDelete()` function in footer.php conflicting with page-specific functions
  - Solution: Renamed global function to `confirmAction()` to avoid naming conflicts
- **Form Actions**: Fixed form action URLs from relative `?route=` to absolute `index.php?route=` for proper POST submission
- **CSRF Tokens**: Added missing CSRF token to projects delete form
- **Dashboard Links**: Fixed customer activity links (changed `/customers/view` to `/customers/show`)
- **Dashboard Buttons**: Fixed appointments and new appointment buttons to use proper routing
- **Translations**: Added missing translation keys:
  - `common.profile` → "Προφίλ" / "Profile"
  - `common.user` → "Χρήστης" / "User"
  - `common.notifications` → "Ειδοποιήσεις" / "Notifications"
  - `common.no_notifications` → "Δεν υπάρχουν ειδοποιήσεις" / "No notifications"

### ⚡ Improvements
- **URL Routing**: Standardized all delete forms to use `index.php?route=` pattern
- **Session Management**: Improved session handling in redirects to preserve flash messages
- **Code Consistency**: All view files now use consistent URL patterns

### 📝 Files Modified (17 files)
1. `views/includes/footer.php` - Renamed confirmDelete to confirmAction
2. `views/projects/index.php` - Added CSRF token, fixed form action
3. `views/invoices/index.php` - Fixed form action URL
4. `views/appointments/index.php` - Fixed form action URL
5. `views/materials/index.php` - Fixed form action URL
6. `views/users/index.php` - Fixed form action URL
7. `views/customers/index.php` - Fixed form action URL
8. `views/dashboard/index.php` - Fixed all dashboard links
9. `controllers/DashboardController.php` - Fixed customer activity link
10. `controllers/ProjectController.php` - Previous redirect fixes
11. `controllers/CustomerController.php` - Previous redirect fixes
12. `classes/BaseController.php` - Session fix
13. `index.php` - Route fixes
14. `models/Project.php` - Removed is_active bug
15. `models/Customer.php` - Previous fixes
16. `languages/el.json` - Added CSV and common translations
17. `languages/en.json` - Added CSV and common translations

---

## [1.0.5] - 2025-10-10

### 🆕 New Features
- **Projects CSV Export**: Export all projects to CSV with 17 columns
- **Projects CSV Import**: Import projects from CSV with validation and duplicate detection
- **Projects Demo CSV**: Download sample CSV file with Greek data for testing
- **Customers CSV Export**: Export customers to CSV
- **Customers CSV Import**: Import customers from CSV
- **Customers Demo CSV**: Download sample CSV file for customers

### 🐛 Bug Fixes
- Fixed project `is_active` column error (removed non-existent column reference)
- Fixed project save/update 404 redirect issues
- Fixed customer redirect URLs from path parameters to query parameters

### ⚡ Improvements
- Added UTF-8 BOM support for Greek characters in CSV files
- Improved CSV import validation
- Better error handling for CSV operations
- Added success/error flash messages for CSV operations

### 🌍 Translations
- Added 8 new translation keys for projects CSV operations (Greek + English)
- Added 8 new translation keys for customers CSV operations (Greek + English)

---

## [1.0.4] - 2025-10-08

### 🐛 Bug Fixes
- Fixed login error messages not displaying
- Added `session_write_close()` in BaseController redirect method
- Improved session data persistence

---

## [1.0.3] - 2025-10-05

### 🆕 New Features
- Complete bilingual support (Greek/English)
- Language switcher in header
- 700+ translation keys

### ⚡ Improvements
- Improved UI/UX consistency
- Better responsive design
- Enhanced mobile experience

---

## [1.0.2] - 2025-10-01

### 🆕 New Features
- Materials inventory management
- Stock tracking
- Material categories

### 🐛 Bug Fixes
- Various UI fixes
- Database query optimizations

---

## [1.0.1] - 2025-09-25

### 🆕 New Features
- Quotes management
- Invoice generation
- PDF export functionality

### ⚡ Improvements
- Better dashboard statistics
- Improved date handling

---

## [1.0.0] - 2025-09-20

### 🎉 Initial Release

#### Core Features
- **Customer Management**: Support for both individuals and companies
- **Project Management**: Track projects with costs, dates, and status
- **Appointments**: Schedule and manage appointments with calendar view
- **User Management**: Admin and technician roles
- **Dashboard**: Overview of recent activities and statistics
- **Authentication**: Secure login system with CSRF protection
- **Responsive Design**: Works on desktop, tablet, and mobile devices

#### Technical Features
- PHP 7.4+ with PDO for database access
- MySQL/MariaDB database
- MVC architecture pattern
- Bootstrap 5 UI framework
- FontAwesome icons
- Session-based authentication
- CSRF token protection
- File upload support

---

## Legend

- 🎉 **Initial Release**
- 🆕 **New Features**
- ⚡ **Improvements**
- 🐛 **Bug Fixes**
- 🔒 **Security**
- 📝 **Documentation**
- 🌍 **Translations**
- 💥 **Breaking Changes**

---

**HandyCRM** © 2024-2025 Theodore Sfakianakis
