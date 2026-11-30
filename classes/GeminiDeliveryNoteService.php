<?php

require_once __DIR__ . '/MaterialUnits.php';
require_once __DIR__ . '/../models/Settings.php';

/**
 * Service for scanning Greek Delivery Notes (Δελτία Αποστολής) via Google Gemini Vision API.
 * Uses server-side cURL with structured JSON output and falls back gracefully if unconfigured or unreachable.
 */
class GeminiDeliveryNoteService
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    public const ALLOWED_MODELS = [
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
     * Return the configured Gemini model constrained to the supported Flash allowlist.
     */
    public static function getConfiguredModel(): string
    {
        $model = trim((string)Settings::get('gemini_model', self::DEFAULT_MODEL));
        return in_array($model, self::ALLOWED_MODELS, true) ? $model : self::DEFAULT_MODEL;
    }

    /**
     * Build the prompt tailored for Greek Delivery Notes (Δελτία Αποστολής).
     */
    public static function buildPrompt(): string
    {
        $allowedUnits = implode(', ', array_keys(MaterialUnits::all()));

        return <<<PROMPT
Είσαι εξειδικευμένος αναγνώστης ελληνικών παραστατικών (Δελτίο Αποστολής, Τιμολόγιο - Δελτίο Αποστολής).
Εξήγαγε ΜΟΝΟ τη λίστα των υλικών / προϊόντων και τις ποσότητές τους από την εικόνα/PDF του παραστατικού.

ΚΑΝΟΝΕΣ ΑΝΑΓΝΩΣΗΣ ΠΙΝΑΚΑ:
1. Κάθε γραμμή υλικού συνήθως ξεκινά στα αριστερά με έναν κωδικό προϊόντος (π.χ. 001234, EL-450, 102030). Ο επόμενος κωδικός προϊόντος σηματοδοτεί την έναρξη του επόμενου υλικού.
2. Η περιγραφή ενός υλικού μπορεί να εκτείνεται σε 2 ή 3 συνεχόμενες γραμμές. Ένωσε όλες τις γραμμές περιγραφής του ίδιου υλικού σε ΕΝΑ καθαρό κείμενο στο πεδίο "name" (με ενιαία κενά, χωρίς αλλαγές γραμμής).
3. ΜΗΝ συμπεριλάβεις στο "name" τον κωδικό προϊόντος (εκτός αν αποτελεί αναπόσπαστο κωδικό μοντέλου μέσα στην περιγραφή), τις ποσότητες, τις τιμές μονάδας, τις εκπτώσεις, το ΦΠΑ ή τα σύνολα.
4. Αγνόησε ΕΝΤΕΛΩΣ: στοιχεία εκδότη/παραλήπτη, ΑΦΜ, ΔΟΥ, ΓΕΜΗ, τηλέφωνα, IBAN, διευθύνσεις, ημερομηνίες, σκοπό διακίνησης, πινακίδες, κεφαλίδες στηλών (Περιγραφή, Ποσότητα, Μ.Μ., Τιμή, Αξία), υποσύνολα, ΦΠΑ, γενικό σύνολο, σύνολο ποσοτήτων, ΜΑΡΚ / ΑΑΔΕ / myDATA / QR και υπογραφές.
5. Για το πεδίο "quantity": δώσε θετικό δεκαδικό αριθμό (μετατρέποντας το ελληνικό κόμμα σε τελεία, π.χ. 2,5 -> 2.5). Αν δεν φαίνεται καθαρά ποσότητα, βάλε 1.
6. Για το πεδίο "unit": επίλεξε την πιο ταιριαστή μονάδα μέτρησης ΜΟΝΟ από τις εξής: [{$allowedUnits}]. (π.χ. ΤΜΧ/ΤΕΜ/ΤΕΜΑΧΙΑ -> τεμ, ΜΕΤΡΑ/Μ/M -> μ, ΚΙΛΑ/KG -> κιλά, ΣΑΚΙΑ -> σακί, ΚΟΥΤΙΑ -> κουτί, ΡΟΛΑ -> ρολό, ΣΕΤ -> σετ). Αν δεν αναφέρεται μονάδα, βάλε "τεμ".

Επίστρεψε αυστηρά έγκυρο JSON της μορφής:
{
  "items": [
    { "name": "Καθαρή περιγραφή υλικού", "quantity": 1, "unit": "τεμ" }
  ]
}
PROMPT;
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
        if (!in_array($model, self::ALLOWED_MODELS, true)) {
            $model = self::DEFAULT_MODEL;
        }

        $endpoint = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($model),
            rawurlencode($apiKey)
        );

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => self::buildPrompt()],
                        [
                            'inline_data' => [
                                'mime_type' => $mimeType,
                                'data' => base64_encode($binaryData),
                            ],
                        ],
                    ],
                ],
            ],
            'generationConfig' => [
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
                                    'name' => ['type' => 'STRING'],
                                    'quantity' => ['type' => 'NUMBER'],
                                    'unit' => ['type' => 'STRING'],
                                ],
                                'required' => ['name', 'quantity', 'unit'],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            ],
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 35,
        ]);

        $responseBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlErr !== '') {
            error_log('GeminiDeliveryNoteService curl error: ' . $curlErr);
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Αποτυχία σύνδεσης με το Gemini API (' . ($curlErr ?: 'network error') . ').',
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errJson = json_decode((string)$responseBody, true);
            $apiMsg = $errJson['error']['message'] ?? ('HTTP ' . $httpCode);
            error_log('GeminiDeliveryNoteService API HTTP ' . $httpCode . ': ' . $apiMsg);
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Gemini API (' . $httpCode . '): ' . $apiMsg,
            ];
        }

        return self::parseGeminiResponse((string)$responseBody, $model);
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
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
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

        $cleanJson = preg_replace('/^```(?:json)?\s*|\s*```$/iu', '', $rawText);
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
                'error' => 'Δεν βρέθηκε έγκυρη λίστα υλικών στην απόκριση Gemini.',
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

            $rawQty = $entry['quantity'] ?? 1;
            if (is_string($rawQty)) {
                $normalizedQtyStr = str_replace(',', '.', preg_replace('/[^\d.,-]/', '', $rawQty));
                $qty = (float)$normalizedQtyStr;
            } else {
                $qty = (float)$rawQty;
            }
            if ($qty <= 0) {
                $qty = 1.0;
            }
            $qty = round($qty, 3);

            $unit = MaterialUnits::normalize((string)($entry['unit'] ?? 'τεμ'), 'τεμ');

            $items[] = [
                'name' => $name,
                'quantity' => $qty,
                'unit' => $unit,
                'unit_price' => 1.00,
                'catalog_material_id' => null,
            ];
            $rawLines[] = sprintf('%s | %s %s', $name, (string)$qty, $unit);
        }

        if (empty($items)) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Το Gemini AI δεν εντόπισε υλικά στη φωτογραφία.',
            ];
        }

        return [
            'success' => true,
            'engine' => 'gemini',
            'model' => $model,
            'items' => $items,
            'raw_text' => implode("\n", $rawLines),
        ];
    }
}
