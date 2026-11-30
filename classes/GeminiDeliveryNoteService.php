<?php

require_once __DIR__ . '/MaterialUnits.php';
require_once __DIR__ . '/../models/Settings.php';

/**
 * Service for scanning Greek Delivery Notes (Δελτία Αποστολής) via Google Gemini Vision API.
 * Uses server-side cURL with structured JSON output and falls back gracefully if unconfigured or unreachable.
 */
class GeminiDeliveryNoteService
{
    public const DEFAULT_MODEL = 'gemini-3.8-flash';

    public const ALLOWED_MODELS = [
        'gemini-3.8-flash',
        'gemini-flash-latest',
        'gemini-3.8-flash-lite',
        'gemini-2.5-flash',
        'gemini-2.5-flash-lite',
        'gemini-2.0-flash',
    ];

    /**
     * Check whether a non-empty Gemini API key is saved in CRM settings.
     */
    public static function isConfigured(): bool
    {
        return trim((string)Settings::get('gemini_api_key', '')) !== '';
    }

    /**
     * Return the configured Gemini model constrained to valid model identifiers.
     */
    public static function getConfiguredModel(): string
    {
        $model = trim((string)Settings::get('gemini_model', self::DEFAULT_MODEL));
        if ($model === '') {
            return self::DEFAULT_MODEL;
        }
        if (in_array($model, self::ALLOWED_MODELS, true) || preg_match('/^gemini-[a-z0-9.-]+$/i', $model)) {
            return $model;
        }
        return self::DEFAULT_MODEL;
    }

    /**
     * Build ordered list of fallback Flash models to try when a selected model hits 404/503/429.
     */
    public static function buildCandidateModels(string $preferredModel, string $apiKey = ''): array
    {
        $candidates = [
            $preferredModel,
            'gemini-3.8-flash',
            'gemini-3.8-flash-lite',
            'gemini-flash-latest',
            'gemini-flash-lite-latest',
        ];

        if ($apiKey !== '' && function_exists('curl_init')) {
            $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models?key=' . rawurlencode($apiKey));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT => 10,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code >= 200 && $code < 300 && is_string($body) && $body !== '') {
                $json = json_decode($body, true);
                $discovered = [];
                foreach (($json['models'] ?? []) as $m) {
                    $fullName = (string)($m['name'] ?? '');
                    $short = preg_replace('#^models/#', '', $fullName);
                    $methods = $m['supportedGenerationMethods'] ?? [];
                    if (
                        in_array('generateContent', $methods, true)
                        && stripos($short, 'gemini') !== false
                        && stripos($short, 'flash') !== false
                        && !preg_match('/(tts|audio|image|live|embedding|robotics|computer)/i', $short)
                    ) {
                        $discovered[] = $short;
                    }
                }
                rsort($discovered, SORT_NATURAL | SORT_FLAG_CASE);
                $candidates = array_merge($candidates, $discovered);
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * Parse a European/Greek or US quantity string (e.g. "300,00", "1.250,50", "12,5") safely into float.
     * Avoids turning "300,00" into 30000.
     */
    public static function parseQuantityValue($rawQty): float
    {
        if (is_int($rawQty) || is_float($rawQty)) {
            $val = (float)$rawQty;
            return $val > 0 ? round($val, 3) : 1.0;
        }

        $str = trim((string)$rawQty);
        if ($str === '') {
            return 1.0;
        }

        // Guard against OCR/model dropping comma between integer and trailing ",00": e.g. "300 00" -> "300.00"
        if (preg_match('/^(\d+)\s+(0{1,3})$/', $str, $m)) {
            $val = (float)$m[1];
            return $val > 0 ? round($val, 3) : 1.0;
        }

        // Keep only digits, separators, and minus
        $clean = preg_replace('/[^\d.,-]/', '', str_replace(' ', '', $str));
        if ($clean === '' || $clean === '-') {
            return 1.0;
        }

        $hasComma = strpos($clean, ',') !== false;
        $hasDot = strpos($clean, '.') !== false;

        if ($hasComma && $hasDot) {
            $lastComma = strrpos($clean, ',');
            $lastDot = strrpos($clean, '.');
            if ($lastComma > $lastDot) {
                // European thousands + decimal comma: "1.300,50" -> "1300.50"
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                // US thousands + decimal dot: "1,300.50" -> "1300.50"
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            // Single or European decimal comma: "300,00" -> "300.00", "12,5" -> "12.5"
            $parts = explode(',', $clean);
            if (count($parts) === 2) {
                $clean = $parts[0] . '.' . $parts[1];
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            // Multiple dots (e.g. "1.200.000") are thousands separators
            if (substr_count($clean, '.') > 1) {
                $clean = str_replace('.', '', $clean);
            }
        }

        $val = (float)$clean;
        return $val > 0 ? round($val, 3) : 1.0;
    }

    /**
     * Build the prompt tailored for Greek Delivery Notes (Δελτία Αποστολής).
     */
    public static function buildPrompt(): string
    {
        $allowedUnits = implode(', ', array_keys(MaterialUnits::all()));

        return <<<PROMPT
Είσαι εξειδικευμένος αναγνώστης ελληνικών παραστατικών (Δελτίο Αποστολής, Τιμολόγιο - Δελτίο Αποστολής).
Εξήγαγε ΟΛΕΣ ανεξαιρέτως τις γραμμές υλικών / προϊόντων από τον πίνακα ειδών της εικόνας ή του PDF.

ΠΟΛΥ ΣΗΜΑΝΤΙΚΟΙ ΚΑΝΟΝΕΣ ΑΚΡΙΒΕΙΑΣ:
1. ΣΑΡΩΣΕ ΚΑΘΕ ΚΩΔΙΚΟ ΠΡΟΪΟΝΤΟΣ: Συνήθως κάθε υλικό ξεκινά αριστερά με έναν κωδικό είδους (π.χ. 001234, EL-450, ΑΒ12). Αν υπάρχουν 5 (ή Ν) γραμμές/κωδικοί στον πίνακα, ΠΡΕΠΕΙ να επιστρέψεις ΚΑΙ τις 5 (όλες από την πρώτη μέχρι την τελευταία) — μην παραλείψεις καμία γραμμή! Κατέγραψε τον κωδικό στο "product_code".
2. ΠΟΛΥΓΡΑΜΜΙΚΕΣ ΠΕΡΙΓΡΑΦΕΣ: Αν η περιγραφή ενός υλικού συνεχίζεται σε 2η ή 3η γραμμή κάτω από την πρώτη γραμμή (χωρίς νέο κωδικό προϊόντος στα αριστερά), ένωσε τες σε ΕΝΑ πλήρες, σωστό ελληνικό κείμενο στο πεδίο "name". Διόρθωσε σωστά τα ελληνικά γράμματα (π.χ. ΚΑΛΩΔΙΟ, ΠΡΙΖΑ, ΣΩΛΗΝΑΣ, ΠΙΝΑΚΑΣ, ΑΣΦΑΛΕΙΑ) όπως αναγράφονται. Μην βάλεις μέσα στο "name" κωδικούς παραγγελίας, ποσότητες, τιμές, ΦΠΑ ή σύνολα.
3. ΠΡΟΣΟΧΗ ΣΤΙΣ ΠΟΣΟΤΗΤΕΣ ("quantity_text"): Στα ελληνικά παραστατικά οι ποσότητες γράφονται συχνά με κόμμα και δύο δεκαδικά, π.χ. "300,00" (= 300), "5,00" (= 5), "12,50" (= 12.5). Αντέγραψε ΑΚΡΙΒΩΣ την ποσότητα ως κείμενο όπως τυπώθηκε (με το κόμμα της, π.χ. "300,00") στο πεδίο "quantity_text". ΜΗΝ παραλείψεις ποτέ το κόμμα (μην μετατρέπεις το 300,00 σε 30000!). Μην μπερδεύεις τη στήλη Ποσότητα με Τιμή Μονάδας, Έκπτωση, ΦΠΑ ή Αξία.
4. ΜΟΝΑΔΑ ΜΕΤΡΗΣΗΣ ("unit"): Διάλεξε ΜΟΝΟ από: [{$allowedUnits}] (π.χ. ΤΜΧ/ΤΕΜ/ΤΕΜΑΧΙΑ -> τεμ, ΜΕΤΡΑ/Μ/M -> μ, ΚΙΛΑ/KG -> κιλά, ΣΑΚΙΑ -> σακί, ΚΟΥΤΙΑ -> κουτί, ΡΟΛΑ -> ρολό, ΣΕΤ -> σετ). Αν δεν υπάρχει, βάλε "τεμ".
5. ΑΓΝΟΗΣΕ ΤΕΛΕΙΩΣ: Στοιχεία εκδότη/πελάτη, ΑΦΜ, ΔΟΥ, ΓΕΜΗ, IBAN, διευθύνσεις, ημερομηνίες, σκοπό διακίνησης, πινακίδες, κεφαλίδες στηλών, υποσύνολα, ΦΠΑ, γενικά σύνολα, σύνολο ποσοτήτων, ΜΑΡΚ / ΑΑΔΕ / myDATA / QR και υπογραφές.

Επίστρεψε αυστηρά έγκυρο JSON της μορφής:
{
  "items": [
    {
      "product_code": "κωδικός ή κενό",
      "name": "Πλήρης ελληνική περιγραφή υλικού",
      "quantity_text": "300,00",
      "unit": "τεμ"
    }
  ]
}
PROMPT;
    }

    /**
     * Determine whether an HTTP error code justifies retrying or failing over to an alternate Flash model.
     */
    public static function isRetryableHttpCode(int $httpCode): bool
    {
        return in_array($httpCode, [0, 404, 429, 500, 502, 503, 504], true);
    }

    /**
     * Execute a Gemini request callable with automatic failover across active Flash models on 404/503/429.
     */
    private static function executeWithFailover(string $preferredModel, string $apiKey, callable $runner): array
    {
        $resp = $runner($preferredModel);
        if (!empty($resp['ok'])) {
            return ['resp' => $resp, 'model' => $preferredModel, 'switched' => false];
        }

        $httpCode = (int)($resp['http_code'] ?? 0);
        if (!self::isRetryableHttpCode($httpCode)) {
            return ['resp' => $resp, 'model' => $preferredModel, 'switched' => false];
        }

        $tried = [$preferredModel];
        $alternatesTried = 0;

        foreach (self::buildCandidateModels($preferredModel, $apiKey) as $altModel) {
            if (in_array($altModel, $tried, true)) {
                continue;
            }
            if ($alternatesTried >= 4) {
                break;
            }
            $tried[] = $altModel;
            $alternatesTried++;

            if (in_array($httpCode, [429, 503], true)) {
                usleep(450000);
            }

            $altResp = $runner($altModel);
            if (!empty($altResp['ok'])) {
                return ['resp' => $altResp, 'model' => $altModel, 'switched' => true];
            }
        }

        // Final backoff retry on the preferred model for brief 503/429 demand spikes
        if (in_array($httpCode, [429, 503], true)) {
            usleep(1200000);
            $retryResp = $runner($preferredModel);
            if (!empty($retryResp['ok'])) {
                return ['resp' => $retryResp, 'model' => $preferredModel, 'switched' => false];
            }
            $resp = $retryResp;
        }

        return ['resp' => $resp, 'model' => $preferredModel, 'switched' => false];
    }

    /**
     * Send a lightweight prompt to verify that the API key & model respond cleanly (with 404/503/429 failover).
     */
    public static function testConnection(?string $apiKeyOverride = null, ?string $modelOverride = null): array
    {
        $apiKey = trim((string)($apiKeyOverride ?? Settings::get('gemini_api_key', '')));
        if ($apiKey === '') {
            return [
                'success' => false,
                'message' => 'Δεν έχει εισαχθεί Gemini API Key.',
            ];
        }

        $requestedModel = trim((string)($modelOverride ?? self::getConfiguredModel()));
        if ($requestedModel === '') {
            $requestedModel = self::DEFAULT_MODEL;
        }

        $outcome = self::executeWithFailover($requestedModel, $apiKey, function (string $targetModel) use ($apiKey): array {
            return self::runPingRequest($apiKey, $targetModel);
        });
        $resp = $outcome['resp'];
        $activeModel = $outcome['model'];

        if (!$resp['ok']) {
            return [
                'success' => false,
                'message' => $resp['error'],
                'model' => $requestedModel,
            ];
        }

        if (!empty($outcome['switched'])) {
            return [
                'success' => true,
                'message' => sprintf(
                    'Επιτυχής σύνδεση μέσω εναλλακτικού μοντέλου %s (το %s παρουσίασε προσωρινό φόρτο/μη διαθεσιμότητα).',
                    $activeModel,
                    $requestedModel
                ),
                'model' => $activeModel,
            ];
        }

        return [
            'success' => true,
            'message' => 'Επιτυχής σύνδεση! Το API key είναι ενεργό με το μοντέλο ' . $activeModel . '.',
            'model' => $activeModel,
        ];
    }

    /**
     * Execute a tiny text ping against a single Gemini model.
     */
    private static function runPingRequest(string $apiKey, string $model): array
    {
        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => 'Reply strictly with JSON: {"ok":true}'],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.0,
                'maxOutputTokens' => 32,
                'responseMimeType' => 'application/json',
            ],
        ];
        if (strpos($model, 'gemini-2.5') === 0) {
            $payload['generationConfig']['thinkingConfig'] = ['thinkingBudget' => 0];
        }
        return self::executeGenerateContentRequest($apiKey, $model, $payload, 15);
    }

    /**
     * Send an image or PDF binary payload to Google Gemini Vision API and extract normalized material items.
     */
    public static function scanBinaryContent(
        string $binaryData,
        string $mimeType,
        ?string $apiKeyOverride = null,
        ?string $modelOverride = null
    ): array {
        $apiKey = trim((string)($apiKeyOverride ?? Settings::get('gemini_api_key', '')));
        if ($apiKey === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Δεν έχει ρυθμιστεί Google Gemini API key στις Ρυθμίσεις.',
            ];
        }

        if ($binaryData === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Κενό αρχείο εικόνας/PDF.',
            ];
        }

        if (!function_exists('curl_init')) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Η επέκταση cURL δεν είναι διαθέσιμη στον server.',
            ];
        }

        $model = trim((string)($modelOverride ?? self::getConfiguredModel()));
        if ($model === '') {
            $model = self::DEFAULT_MODEL;
        }

        $baseGenerationConfig = [
            'temperature' => 0.05,
            'responseMimeType' => 'application/json',
            'responseSchema' => [
                'type' => 'OBJECT',
                'properties' => [
                    'items' => [
                        'type' => 'ARRAY',
                        'items' => [
                            'type' => 'OBJECT',
                            'properties' => [
                                'product_code' => ['type' => 'STRING'],
                                'name' => ['type' => 'STRING'],
                                'quantity_text' => ['type' => 'STRING'],
                                'unit' => ['type' => 'STRING'],
                            ],
                            'required' => ['name', 'quantity_text', 'unit'],
                        ],
                    ],
                ],
                'required' => ['items'],
            ],
        ];

        $contents = [
            [
                'parts' => [
                    ['text' => self::buildPrompt()],
                    [
                        'inlineData' => [
                            'mimeType' => $mimeType,
                            'data' => base64_encode($binaryData),
                        ],
                    ],
                ],
            ],
        ];

        $runScanForModel = function (string $targetModel) use ($apiKey, $contents, $baseGenerationConfig): array {
            $enhancedConfig = $baseGenerationConfig;
            if (preg_match('/^gemini-(?:2\.5|3\.|flash-latest)/i', $targetModel)) {
                $enhancedConfig['mediaResolution'] = 'MEDIA_RESOLUTION_HIGH';
            }
            if (strpos($targetModel, 'gemini-2.5') === 0) {
                $enhancedConfig['thinkingConfig'] = ['thinkingBudget' => 512];
            }

            $r = self::executeGenerateContentRequest($apiKey, $targetModel, [
                'contents' => $contents,
                'generationConfig' => $enhancedConfig,
            ], 60);

            if (!$r['ok'] && ($r['http_code'] ?? 0) === 400 && $enhancedConfig !== $baseGenerationConfig) {
                $r = self::executeGenerateContentRequest($apiKey, $targetModel, [
                    'contents' => $contents,
                    'generationConfig' => $baseGenerationConfig,
                ], 60);
            }
            return $r;
        };

        $outcome = self::executeWithFailover($model, $apiKey, $runScanForModel);
        $resp = $outcome['resp'];
        $usedModel = $outcome['model'];

        if (!$resp['ok']) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => $resp['error'],
            ];
        }

        return self::parseGeminiResponse((string)$resp['body'], $usedModel);
    }

    /**
     * Execute HTTP POST request against Gemini v1beta generateContent endpoint via cURL.
     */
    private static function executeGenerateContentRequest(string $apiKey, string $model, array $payload, int $timeoutSec): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'Η επέκταση cURL δεν είναι διαθέσιμη στον server.'];
        }

        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($model),
            rawurlencode($apiKey)
        );

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_TIMEOUT => $timeoutSec,
        ]);

        $responseBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlErr !== '') {
            error_log('GeminiDeliveryNoteService curl error: ' . $curlErr);
            return [
                'ok' => false,
                'http_code' => 0,
                'error' => 'Αποτυχία σύνδεσης με το Gemini API (' . ($curlErr ?: 'network error') . ').',
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errJson = json_decode((string)$responseBody, true);
            $apiMsg = $errJson['error']['message'] ?? ('HTTP ' . $httpCode);
            error_log('GeminiDeliveryNoteService API HTTP ' . $httpCode . ': ' . $apiMsg);
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error' => 'Gemini API (' . $httpCode . '): ' . $apiMsg,
            ];
        }

        return ['ok' => true, 'http_code' => $httpCode, 'body' => (string)$responseBody];
    }

    /**
     * Parse raw JSON returned by Gemini generateContent endpoint into CRM-ready material lines.
     */
    public static function parseGeminiResponse(string $responseBody, string $model = self::DEFAULT_MODEL): array
    {
        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Μη έγκυρη απόκριση JSON από Gemini API.',
            ];
        }

        $parts = $decoded['candidates'][0]['content']['parts'] ?? [];
        $textChunks = [];
        foreach ($parts as $part) {
            if (!is_array($part) || !empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $textChunks[] = $part['text'];
            }
        }
        $rawText = trim(implode("\n", $textChunks));

        if ($rawText === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Το Gemini API δεν επέστρεψε δεδομένα κειμένου.',
            ];
        }

        return self::normalizeStructuredPayload($rawText, 'gemini', $model);
    }

    /**
     * Parse raw JSON text returned by any Vision LLM (Gemini or DeepSeek) into CRM-ready material lines.
     */
    public static function normalizeStructuredPayload(string $rawText, string $engine, string $model): array
    {
        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/iu', '', trim($rawText));
        $structured = json_decode(trim((string)$cleanJson), true);

        if (!is_array($structured)) {
            if (preg_match('/\{[\s\S]*\}/u', (string)$cleanJson, $m)) {
                $structured = json_decode($m[0], true);
            }
        }

        if (!is_array($structured) || !isset($structured['items']) || !is_array($structured['items'])) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Δεν βρέθηκε έγκυρη λίστα υλικών στην απόκριση AI (' . $engine . ').',
            ];
        }

        $items = [];
        $rawLines = [];

        foreach ($structured['items'] as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $name = preg_replace('/\s+/u', ' ', trim((string)($entry['name'] ?? '')));
            if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
                continue;
            }

            $qtySource = $entry['quantity_text'] ?? ($entry['quantity'] ?? '1');
            $qty = self::parseQuantityValue($qtySource);
            $unit = MaterialUnits::normalize((string)($entry['unit'] ?? 'τεμ'), 'τεμ');
            $code = trim((string)($entry['product_code'] ?? ''));

            $items[] = [
                'product_code' => $code,
                'name' => $name,
                'quantity' => $qty,
                'unit' => $unit,
                'unit_price' => 1.00,
                'catalog_material_id' => null,
            ];
            $rawLines[] = $code !== ''
                ? sprintf('[%s] %s | %s %s', $code, $name, (string)$qty, $unit)
                : sprintf('%s | %s %s', $name, (string)$qty, $unit);
        }

        if (empty($items)) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Το AI (' . $engine . ') δεν εντόπισε υλικά στη φωτογραφία.',
            ];
        }

        return [
            'success' => true,
            'engine' => $engine,
            'model' => $model,
            'items' => $items,
            'raw_text' => implode("\n", $rawLines),
        ];
    }
}
