<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NewsAiClassifier
{
    public const VALID_CATEGORIES = [
        'ekonomi',
        'pertambangan',
        'pertanian',
        'perikanan',
        'lingkungan',
        'pemerintahan',
        'ketenagakerjaan',
        'kemiskinan',
        'kesehatan',
        'pendidikan',
        'kependudukan',
        'sosial',
        'umum',
    ];

    public const VALID_REGIONS = [
        'Bangka Barat',
        'Mentok',
        'Parittiga',
        'Simpang Teritip',
        'Jebus',
        'Kelapa',
        'Tempilang',
    ];

    private bool $enabled;

    private string $provider;

    private string $apiKey;

    private string $model;

    private string $baseUrl;

    private int $timeout;

    private int $batchSize;

    private int $retryDelayMs;

    public function __construct(
        ?bool $enabled = null,
        ?string $provider = null,
        ?string $apiKey = null,
        ?string $model = null,
        ?string $baseUrl = null,
        ?int $timeout = null,
        ?int $batchSize = null,
        int $retryDelayMs = 1000
    ) {
        $config = config('services.news_ai', []);

        $this->enabled = $enabled ?? (bool) ($config['enabled'] ?? true);
        $this->provider = strtolower(trim((string) ($provider ?? ($config['provider'] ?? 'gemini')))) ?: 'gemini';
        $this->apiKey = trim((string) ($apiKey ?? ($config['api_key'] ?? '')));
        $this->model = trim((string) ($model ?? ($config['model'] ?? 'gemini-3.5-flash-lite'))) ?: 'gemini-3.5-flash-lite';
        $this->baseUrl = rtrim(trim((string) ($baseUrl ?? ($config['base_url'] ?? ''))), '/');
        $this->timeout = max(3, min((int) ($timeout ?? ($config['timeout'] ?? 15)), 45));
        $this->batchSize = max(1, min((int) ($batchSize ?? ($config['batch_size'] ?? 20)), 30));
        $this->retryDelayMs = max(0, min($retryDelayMs, 5000));
    }

    public function isConfigured(): bool
    {
        return $this->enabled && $this->apiKey !== '';
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * Klasifikasikan berita baru secara batch dengan cloud LLM.
     * Jika API key kosong, error, timeout, atau JSON tidak valid, otomatis fallback ke hasil Lapis 1.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{items: array<int, array<string, mixed>>, used: bool, rejected: int, fallback: bool}
     */
    public function classifyBatch(array $items, Collection $categories): array
    {
        if (! $this->isConfigured() || $items === []) {
            return [
                'items' => array_values($items),
                'used' => false,
                'rejected' => 0,
                'fallback' => false,
            ];
        }

        $slugById = $categories->flip();
        $resultItems = [];
        $used = false;
        $rejected = 0;
        $fallback = false;

        foreach (array_chunk(array_values($items), $this->batchSize) as $chunk) {
            $payloadItems = [];
            foreach ($chunk as $idx => $item) {
                $catId = $item['news_category_id'] ?? $item['category_id'] ?? null;
                $payloadItems[] = [
                    'idx' => $idx,
                    'title' => (string) ($item['title'] ?? ''),
                    'source' => (string) ($item['source'] ?? ''),
                    'summary' => isset($item['summary']) ? (string) $item['summary'] : null,
                    'rule_region' => (string) ($item['region'] ?? 'Bangka Barat'),
                    'rule_category' => (string) ($slugById->get($catId) ?? 'umum'),
                ];
            }

            $decisions = $this->requestDecisions($payloadItems);
            if ($decisions === null) {
                $fallback = true;
                array_push($resultItems, ...$chunk);

                continue;
            }

            $used = true;
            $decisionMap = [];
            foreach ($decisions as $decision) {
                if (is_array($decision) && isset($decision['idx']) && is_numeric($decision['idx'])) {
                    $decisionMap[(int) $decision['idx']] = $decision;
                }
            }

            foreach ($chunk as $idx => $item) {
                if (! isset($decisionMap[$idx])) {
                    $resultItems[] = $item;

                    continue;
                }

                $decision = $decisionMap[$idx];
                if (array_key_exists('keep', $decision) && $decision['keep'] === false) {
                    $rejected++;

                    continue;
                }

                if (isset($decision['category']) && is_string($decision['category'])) {
                    $catSlug = strtolower(trim($decision['category']));
                    if (in_array($catSlug, self::VALID_CATEGORIES, true) && isset($categories[$catSlug])) {
                        $catId = $categories[$catSlug];
                        if (array_key_exists('category_id', $item) || ! array_key_exists('news_category_id', $item)) {
                            $item['category_id'] = $catId;
                        }
                        if (array_key_exists('news_category_id', $item)) {
                            $item['news_category_id'] = $catId;
                        }
                    }
                }

                if (isset($decision['region']) && is_string($decision['region'])) {
                    $region = trim($decision['region']);
                    if (in_array($region, self::VALID_REGIONS, true)) {
                        $item['region'] = $region;
                    }
                }

                if (isset($decision['summary']) && is_string($decision['summary']) && trim($decision['summary']) !== '') {
                    $cleaned = NewsFetcher::cleanSummary(
                        $decision['summary'],
                        (string) ($item['title'] ?? ''),
                        (string) ($item['source'] ?? '')
                    );
                    if ($cleaned !== null) {
                        $item['summary'] = $cleaned;
                    }
                }

                $resultItems[] = $item;
            }
        }

        return [
            'items' => $resultItems,
            'used' => $used,
            'rejected' => $rejected,
            'fallback' => $fallback,
        ];
    }

    /**
     * Uji koneksi API key dan model AI saat ini secara cepat.
     *
     * @return array{configured: bool, ok: bool, provider: string, model: string, latency_ms: int, status: ?int, message: string}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'configured' => false,
                'ok' => false,
                'provider' => $this->provider,
                'model' => $this->model,
                'latency_ms' => 0,
                'status' => null,
                'message' => 'API key AI belum dikonfigurasi (Mode Rule-Based V2).',
            ];
        }

        $pingPrompt = 'Kembalikan HANYA objek JSON valid: {"decisions":[{"idx":0,"keep":true,"category":"ekonomi","region":"Mentok","summary":null}]}';
        $startNs = hrtime(true);
        $resp = $this->sendPrompt($pingPrompt);
        $latencyMs = (int) round((hrtime(true) - $startNs) / 1_000_000);

        if ($resp['ok']) {
            if ($this->decodeDecisions($resp['text']) !== null) {
                return [
                    'configured' => true,
                    'ok' => true,
                    'provider' => $this->provider,
                    'model' => $this->model,
                    'latency_ms' => $latencyMs,
                    'status' => $resp['status'],
                    'message' => "Koneksi AI ({$this->model}) berhasil ({$latencyMs} ms).",
                ];
            }

            return [
                'configured' => true,
                'ok' => false,
                'provider' => $this->provider,
                'model' => $this->model,
                'latency_ms' => $latencyMs,
                'status' => $resp['status'],
                'message' => 'Server AI merespons, tetapi format JSON tidak sesuai skema.',
            ];
        }

        $status = $resp['status'];
        $message = match ($status) {
            401, 403 => 'API key AI tidak valid atau tidak memiliki izin.',
            404 => "Model {$this->model} tidak ditemukan pada provider {$this->provider}.",
            429 => 'Kuota atau rate limit API AI tercapai (HTTP 429).',
            503 => 'Server AI sedang padat sementara (HTTP 503). Coba lagi beberapa detik.',
            default => 'Gagal terhubung ke server AI (timeout atau jaringan).',
        };

        return [
            'configured' => true,
            'ok' => false,
            'provider' => $this->provider,
            'model' => $this->model,
            'latency_ms' => $latencyMs,
            'status' => $status,
            'message' => $message,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $payloadItems
     * @return array<int, mixed>|null
     */
    private function requestDecisions(array $payloadItems): ?array
    {
        $resp = $this->sendPrompt($this->buildPrompt($payloadItems));

        if (! $resp['ok']) {
            $context = ['provider' => $this->provider];
            if ($resp['status'] !== null) {
                $context['status'] = $resp['status'];
            }
            if ($resp['error'] !== null) {
                $context['error'] = $resp['error'];
            }
            Log::warning('NewsAiClassifier fallback to Rule-Based V2', $context);

            return null;
        }

        return $this->decodeDecisions($resp['text']);
    }

    /**
     * Kirim prompt ke provider AI dengan 1x retry otomatis khusus error sementara (429/503/koneksi).
     *
     * @return array{ok: bool, status: ?int, text: string, error: ?string}
     */
    private function sendPrompt(string $prompt): array
    {
        $lastStatus = null;
        $lastError = null;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                if ($this->provider === 'openai') {
                    $base = $this->baseUrl !== '' ? $this->baseUrl : 'https://api.openai.com/v1';
                    $response = Http::connectTimeout(4)
                        ->timeout($this->timeout)
                        ->withToken($this->apiKey)
                        ->post("{$base}/chat/completions", [
                            'model' => $this->model,
                            'temperature' => 0.1,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                [
                                    'role' => 'system',
                                    'content' => 'Anda adalah kurator berita BPS Kabupaten Bangka Barat. Jawab hanya dengan JSON valid tanpa penjelasan tambahan.',
                                ],
                                [
                                    'role' => 'user',
                                    'content' => $prompt,
                                ],
                            ],
                        ]);

                    if ($response->successful()) {
                        return [
                            'ok' => true,
                            'status' => $response->status(),
                            'text' => (string) ($response->json('choices.0.message.content') ?? ''),
                            'error' => null,
                        ];
                    }
                } else {
                    $base = $this->baseUrl !== '' ? $this->baseUrl : 'https://generativelanguage.googleapis.com/v1beta';
                    $url = "{$base}/models/".rawurlencode($this->model).':generateContent';

                    $response = Http::connectTimeout(4)
                        ->timeout($this->timeout)
                        ->withHeaders([
                            'x-goog-api-key' => $this->apiKey,
                        ])
                        ->post($url, [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['text' => $prompt],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.1,
                                'responseMimeType' => 'application/json',
                            ],
                        ]);

                    if ($response->successful()) {
                        $parts = $response->json('candidates.0.content.parts');

                        return [
                            'ok' => true,
                            'status' => $response->status(),
                            'text' => is_array($parts) ? $this->extractGeminiResponseText($parts) : '',
                            'error' => null,
                        ];
                    }
                }

                $lastStatus = $response->status();
                $lastError = null;

                if ($attempt === 0 && in_array($lastStatus, [429, 503], true)) {
                    if ($this->retryDelayMs > 0) {
                        usleep($this->retryDelayMs * 1000);
                    }

                    continue;
                }

                return [
                    'ok' => false,
                    'status' => $lastStatus,
                    'text' => '',
                    'error' => null,
                ];
            } catch (ConnectionException $e) {
                $lastStatus = null;
                $lastError = mb_substr($e->getMessage(), 0, 180);

                if ($attempt === 0) {
                    if ($this->retryDelayMs > 0) {
                        usleep($this->retryDelayMs * 1000);
                    }

                    continue;
                }

                return [
                    'ok' => false,
                    'status' => null,
                    'text' => '',
                    'error' => $lastError,
                ];
            } catch (\Throwable $e) {
                return [
                    'ok' => false,
                    'status' => null,
                    'text' => '',
                    'error' => mb_substr($e->getMessage(), 0, 180),
                ];
            }
        }

        return [
            'ok' => false,
            'status' => $lastStatus,
            'text' => '',
            'error' => $lastError,
        ];
    }

    /**
     * @param  array<int, mixed>  $parts
     */
    private function extractGeminiResponseText(array $parts): string
    {
        $fallback = '';
        foreach ($parts as $part) {
            if (! is_array($part) || ! isset($part['text']) || ! is_string($part['text'])) {
                continue;
            }
            if ($fallback === '') {
                $fallback = $part['text'];
            }
            if (($part['thought'] ?? false) === true) {
                continue;
            }

            return $part['text'];
        }

        return $fallback;
    }

    /**
     * @param  array<int, array<string, mixed>>  $payloadItems
     */
    private function buildPrompt(array $payloadItems): string
    {
        $categoriesJson = implode(', ', self::VALID_CATEGORIES);
        $regionsJson = implode(', ', self::VALID_REGIONS);
        $itemsJson = json_encode($payloadItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return implode("\n", [
            'Tugas: Kurasi berita untuk dashboard BPS Kabupaten Bangka Barat (SMOFBAR).',
            'Aturan untuk setiap item:',
            '1. keep=false jika berita tentang kriminalitas, kecelakaan maut, penemuan jenazah/kerangka, penangkapan/hukum pidana, ucapan selamat seremonial tanpa substansi, atau halaman indeks/topik/kumpulan berita.',
            '2. keep=true jika berita faktual dan relevan bagi Bangka Barat (ekonomi, sektoral, sosial, kesehatan, pendidikan, pemerintahan, lingkungan, atau peristiwa masyarakat positif).',
            '3. Pilih tepat satu category dari: '.$categoriesJson.'.',
            '4. Pilih tepat satu region dari: '.$regionsJson.'.',
            '5. Jika summary asli tersedia atau perlu dirapikan, buat ringkasan faktual 1 kalimat singkat (maks 220 karakter) tanpa mengarang fakta baru. Jika hanya ada judul dan tidak ada fakta tambahan, isi summary=null.',
            'Kembalikan HANYA objek JSON dengan skema: {"decisions":[{"idx":0,"keep":true,"category":"ekonomi","region":"Mentok","summary":null}]}',
            'Data berita:',
            (string) $itemsJson,
        ]);
    }

    /**
     * @return array<int, mixed>|null
     */
    private function decodeDecisions(string $rawText): ?array
    {
        $trimmed = trim($rawText);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $trimmed, $match) === 1) {
            $trimmed = trim($match[1]);
        }

        $decoded = json_decode($trimmed, true);
        if (! is_array($decoded) || ! isset($decoded['decisions']) || ! is_array($decoded['decisions'])) {
            return null;
        }

        return $decoded['decisions'];
    }
}
