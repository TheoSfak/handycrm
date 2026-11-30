<?php

require_once __DIR__ . '/GeminiDeliveryNoteService.php';
require_once __DIR__ . '/../models/Settings.php';

/**
 * Service for scanning Greek Delivery Notes (Δελτία Αποστολής) via DeepSeek Vision API (api.deepseek.com).
 * Uses OpenAI-compatible chat/completions with base64 image_url payloads and structured JSON extraction.
 */
class DeepSeekDeliveryNoteService
{
    public const DEFAULT_MODEL = 'deepseek-flash';
    public const ENDPOINT = 'https://api.deepseek.com/chat/completions';

    public const ALLOWED_MODELS = [
        'deepseek-flash',
        'deepseek-v4-flash-vision-exp',
    ];

    /**
     * Check whether a non-empty DeepSeek API key is saved in CRM settings.
     */
    public static function isConfigured(): bool
    {
        return trim((string)Settings::get('deepseek_api_key', '')) !== '';
    }

    /**
     * Return the configured DeepSeek model identifier.
     */
    public static function getConfiguredModel(): string
    {
        $model = trim((string)Settings::get('deepseek_model', self::DEFAULT_MODEL));
        if ($model === '') {
            return self::DEFAULT_MODEL;
        }
        if (in_array($model, self::ALLOWED_MODELS, true) || preg_match('/^deepseek-[a-z0-9.-]+$/i', $model)) {
            return $model;
        }
        return self::DEFAULT_MODEL;
    }

    /**
     * Build ordered list of candidate DeepSeek models when failover is triggered on 404/429/503.
     */
    public static function buildCandidateModels(string $preferredModel, string $apiKey = ''): array
    {
        $candidates = [$preferredModel, 'deepseek-flash', 'deepseek-v4-flash-vision-exp'];

        if ($apiKey !== '' && function_exists('curl_init')) {
            $ch = curl_init('https://api.deepseek.com/models');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT => 10,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code >= 200 && $code < 300 && is_string($body) && $body !== '') {
                $json = json_decode($body, true);
                foreach (($json['data'] ?? []) as $m) {
                    $id = trim((string)($m['id'] ?? ''));
                    if ($id !== '' && (stripos($id, 'flash') !== false || stripos($id, 'vision') !== false || stripos($id, 'vl') !== false)) {
                        $candidates[] = $id;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    /**
     * Test connectivity & key validity against DeepSeek API.
     */
    public static function testConnection(?string $apiKeyOverride = null, ?string $modelOverride = null): array
    {
        $apiKey = trim((string)($apiKeyOverride ?? Settings::get('deepseek_api_key', '')));
        if ($apiKey === '') {
            return [
                'success' => false,
                'message' => 'Δεν έχει εισαχθεί DeepSeek API Key.',
            ];
        }

        $requestedModel = trim((string)($modelOverride ?? self::getConfiguredModel()));
        if ($requestedModel === '') {
            $requestedModel = self::DEFAULT_MODEL;
        }

        $runner = function (string $targetModel) use ($apiKey): array {
            return self::executeChatRequest($apiKey, [
                'model' => $targetModel,
                'messages' => [
                    ['role' => 'user', 'content' => 'Reply strictly in JSON: {"ok":true}'],
                ],
                'temperature' => 0.0,
                'max_tokens' => 32,
                'response_format' => ['type' => 'json_object'],
            ], 15);
        };

        $tried = [$requestedModel];
        $resp = $runner($requestedModel);
        $activeModel = $requestedModel;

        if (!$resp['ok'] && GeminiDeliveryNoteService::isRetryableHttpCode((int)($resp['http_code'] ?? 0))) {
            foreach (self::buildCandidateModels($requestedModel, $apiKey) as $altModel) {
                if (in_array($altModel, $tried, true)) {
                    continue;
                }
                $tried[] = $altModel;
                $altResp = $runner($altModel);
                if ($altResp['ok']) {
                    $resp = $altResp;
                    $activeModel = $altModel;
                    break;
                }
            }
        }

        if (!$resp['ok']) {
            return [
                'success' => false,
                'message' => $resp['error'],
                'model' => $requestedModel,
            ];
        }

        $msg = $activeModel !== $requestedModel
            ? sprintf('Επιτυχής σύνδεση DeepSeek μέσω εναλλακτικού μοντέλου %s.', $activeModel)
            : 'Επιτυχής σύνδεση! Το DeepSeek API key είναι ενεργό με το μοντέλο ' . $activeModel . '.';

        return [
            'success' => true,
            'message' => $msg,
            'model' => $activeModel,
        ];
    }

    /**
     * Send an image binary payload to DeepSeek Vision API and extract normalized material lines.
     */
    public static function scanBinaryContent(
        string $binaryData,
        string $mimeType,
        ?string $apiKeyOverride = null,
        ?string $modelOverride = null
    ): array {
        $apiKey = trim((string)($apiKeyOverride ?? Settings::get('deepseek_api_key', '')));
        if ($apiKey === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Δεν έχει ρυθμιστεί DeepSeek API key στις Ρυθμίσεις.',
            ];
        }

        if ($binaryData === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Κενό αρχείο εικόνας.',
            ];
        }

        $supportedImages = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mimeType, $supportedImages, true)) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Το DeepSeek Vision υποστηρίζει μόνο εικόνες (JPEG/PNG/WebP).',
            ];
        }

        $model = trim((string)($modelOverride ?? self::getConfiguredModel()));
        if ($model === '') {
            $model = self::DEFAULT_MODEL;
        }

        $prompt = GeminiDeliveryNoteService::buildPrompt();
        $dataUri = 'data:' . $mimeType . ';base64,' . base64_encode($binaryData);

        $runScanForModel = function (string $targetModel) use ($apiKey, $prompt, $dataUri): array {
            $basePayload = [
                'model' => $targetModel,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            ['type' => 'image_url', 'image_url' => ['url' => $dataUri]],
                        ],
                    ],
                ],
                'temperature' => 0.05,
                'max_tokens' => 4096,
            ];

            $payloadWithJson = $basePayload;
            $payloadWithJson['response_format'] = ['type' => 'json_object'];

            $r = self::executeChatRequest($apiKey, $payloadWithJson, 60);
            if (!$r['ok'] && ($r['http_code'] ?? 0) === 400) {
                $r = self::executeChatRequest($apiKey, $basePayload, 60);
            }
            return $r;
        };

        $usedModel = $model;
        $resp = $runScanForModel($usedModel);

        if (!$resp['ok'] && GeminiDeliveryNoteService::isRetryableHttpCode((int)($resp['http_code'] ?? 0))) {
            $tried = [$usedModel];
            foreach (self::buildCandidateModels($usedModel, $apiKey) as $altModel) {
                if (in_array($altModel, $tried, true)) {
                    continue;
                }
                $tried[] = $altModel;
                if (in_array((int)($resp['http_code'] ?? 0), [429, 503], true)) {
                    usleep(450000);
                }
                $altResp = $runScanForModel($altModel);
                if ($altResp['ok']) {
                    $usedModel = $altModel;
                    $resp = $altResp;
                    break;
                }
            }
        }

        if (!$resp['ok']) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => $resp['error'],
            ];
        }

        return self::parseDeepSeekResponse((string)$resp['body'], $usedModel);
    }

    /**
     * Execute HTTP POST request against DeepSeek /chat/completions endpoint via cURL.
     */
    private static function executeChatRequest(string $apiKey, array $payload, int $timeoutSec): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'Η επέκταση cURL δεν είναι διαθέσιμη στον server.'];
        }

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_TIMEOUT => $timeoutSec,
        ]);

        $responseBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false || $curlErr !== '') {
            error_log('DeepSeekDeliveryNoteService curl error: ' . $curlErr);
            return [
                'ok' => false,
                'http_code' => 0,
                'error' => 'Αποτυχία σύνδεσης με το DeepSeek API (' . ($curlErr ?: 'network error') . ').',
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errJson = json_decode((string)$responseBody, true);
            $apiMsg = $errJson['error']['message'] ?? ('HTTP ' . $httpCode);
            error_log('DeepSeekDeliveryNoteService API HTTP ' . $httpCode . ': ' . $apiMsg);
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'error' => 'DeepSeek API (' . $httpCode . '): ' . $apiMsg,
            ];
        }

        return ['ok' => true, 'http_code' => $httpCode, 'body' => (string)$responseBody];
    }

    /**
     * Parse OpenAI-compatible DeepSeek /chat/completions JSON into CRM-ready material lines.
     */
    public static function parseDeepSeekResponse(string $responseBody, string $model = self::DEFAULT_MODEL): array
    {
        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Μη έγκυρη απόκριση JSON από DeepSeek API.',
            ];
        }

        $content = trim((string)($decoded['choices'][0]['message']['content'] ?? ''));
        if ($content === '') {
            return [
                'success' => false,
                'fallback' => true,
                'error' => 'Το DeepSeek API δεν επέστρεψε δεδομένα κειμένου.',
            ];
        }

        return GeminiDeliveryNoteService::normalizeStructuredPayload($content, 'deepseek', $model);
    }
}
