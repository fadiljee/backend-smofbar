<?php

namespace Tests\Unit;

use App\Services\NewsAiClassifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsAiClassifierTest extends TestCase
{
    public function test_returns_rule_based_items_untouched_when_disabled_or_missing_key(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'sosial' => 2, 'umum' => 3]);
        $items = [
            [
                'category_id' => 3,
                'title' => 'Penyaluran Bantuan di Bangka Barat',
                'source' => 'RRI',
                'region' => 'Bangka Barat',
                'summary' => null,
            ],
        ];

        $classifier = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: '');
        $this->assertFalse($classifier->isConfigured());

        $result = $classifier->classifyBatch($items, $categories);
        $this->assertFalse($result['used']);
        $this->assertFalse($result['fallback']);
        $this->assertSame(0, $result['rejected']);
        $this->assertSame($items, $result['items']);
        Http::assertNothingSent();
    }

    public function test_gemini_classifies_filters_and_uses_header_key_only(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'sosial' => 2, 'umum' => 3]);
        $items = [
            [
                'category_id' => 3,
                'title' => 'PT Timah Salurkan Bantuan Rumah Layak Huni di Mentok',
                'source' => 'Portal',
                'region' => 'Bangka Barat',
                'summary' => 'Program sosial membantu keluarga prasejahtera di Mentok.',
            ],
            [
                'category_id' => 3,
                'title' => 'Insiden Kebakaran Gudang Kosong di Bangka Barat',
                'source' => 'Portal',
                'region' => 'Bangka Barat',
                'summary' => 'Warga melaporkan penemuan kerangka saat pembersihan.',
            ],
            [
                'category_id' => 1,
                'title' => 'Pasar Ikan Mentok Ramai Pengunjung',
                'source' => 'RRI',
                'region' => 'Mentok',
                'summary' => null,
            ],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'thought' => true,
                                    'text' => 'internal reasoning',
                                ],
                                [
                                    'text' => json_encode([
                                        'decisions' => [
                                            [
                                                'idx' => 0,
                                                'keep' => true,
                                                'category' => 'sosial',
                                                'region' => 'Mentok',
                                                'summary' => 'PT Timah menyalurkan bantuan rumah layak huni bagi warga Mentok.',
                                            ],
                                            [
                                                'idx' => 1,
                                                'keep' => false,
                                                'category' => 'umum',
                                                'region' => 'Bangka Barat',
                                                'summary' => null,
                                            ],
                                            [
                                                'idx' => 2,
                                                'keep' => true,
                                                'category' => 'slug-tidak-valid',
                                                'region' => 'Kota Fiktif',
                                                'summary' => null,
                                            ],
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $classifier = new NewsAiClassifier(
            enabled: true,
            provider: 'gemini',
            apiKey: 'secret-gemini-key',
            model: 'gemini-3.5-flash-lite',
            batchSize: 10
        );

        $result = $classifier->classifyBatch($items, $categories);

        $this->assertTrue($result['used']);
        $this->assertFalse($result['fallback']);
        $this->assertSame(1, $result['rejected']);
        $this->assertCount(2, $result['items']);

        $this->assertSame(2, $result['items'][0]['category_id']);
        $this->assertSame('Mentok', $result['items'][0]['region']);
        $this->assertStringContainsString('rumah layak huni', (string) $result['items'][0]['summary']);

        // Invalid category/region fall back cleanly to Lapis 1 values
        $this->assertSame(1, $result['items'][1]['category_id']);
        $this->assertSame('Mentok', $result['items'][1]['region']);

        Http::assertSent(static function (Request $req): bool {
            return $req->hasHeader('x-goog-api-key', 'secret-gemini-key')
                && ! str_contains($req->url(), 'secret-gemini-key');
        });
    }

    public function test_openai_compatible_provider_parses_json_decisions(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'pendidikan' => 4, 'umum' => 3]);
        $items = [
            [
                'news_category_id' => 3,
                'title' => 'Ribuan Siswa Bangka Barat Terima Seragam Gratis',
                'source' => 'RRI',
                'region' => 'Bangka Barat',
                'summary' => 'Pemkab membagikan seragam bagi pelajar SD dan SMP.',
            ],
        ];

        Http::fake([
            'https://proxy.example/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => "```json\n{\"decisions\":[{\"idx\":0,\"keep\":true,\"category\":\"pendidikan\",\"region\":\"Bangka Barat\",\"summary\":\"Pemkab Bangka Barat membagikan seragam gratis untuk pelajar.\"}]}\n```",
                        ],
                    ],
                ],
            ], 200),
        ]);

        $classifier = new NewsAiClassifier(
            enabled: true,
            provider: 'openai',
            apiKey: 'secret-openai-key',
            model: 'gpt-4o-mini',
            baseUrl: 'https://proxy.example/v1'
        );

        $result = $classifier->classifyBatch($items, $categories);

        $this->assertTrue($result['used']);
        $this->assertFalse($result['fallback']);
        $this->assertCount(1, $result['items']);
        $this->assertSame(4, $result['items'][0]['news_category_id']);
        $this->assertStringContainsString('seragam gratis', (string) $result['items'][0]['summary']);

        Http::assertSent(static fn (Request $req): bool => $req->hasHeader('Authorization', 'Bearer secret-openai-key'));
    }

    public function test_gracefully_falls_back_on_http_error_connection_failure_and_bad_json(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'umum' => 3]);
        $items = [
            [
                'category_id' => 1,
                'title' => 'Inflasi Bangka Barat Stabil',
                'source' => 'RRI',
                'region' => 'Bangka Barat',
                'summary' => null,
            ],
        ];

        $classifier = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'test-key', retryDelayMs: 0);

        Http::fakeSequence('https://generativelanguage.googleapis.com/*')
            ->push('Server Error', 500)
            ->push('Rate Limit', 429)
            ->push('Rate Limit Again', 429)
            ->pushFailedConnection('timeout')
            ->pushFailedConnection('timeout')
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'not-json']]]]]], 200);

        for ($i = 0; $i < 4; $i++) {
            $result = $classifier->classifyBatch($items, $categories);
            $this->assertFalse($result['used']);
            $this->assertTrue($result['fallback']);
            $this->assertSame(0, $result['rejected']);
            $this->assertSame($items, $result['items']);
        }
    }

    public function test_retries_once_on_transient_503_and_429_and_does_not_retry_on_401(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'umum' => 3]);
        $items = [
            [
                'category_id' => 3,
                'title' => 'Inflasi Bangka Barat Stabil',
                'source' => 'RRI',
                'region' => 'Bangka Barat',
                'summary' => null,
            ],
        ];

        $okPayload = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => json_encode(['decisions' => [['idx' => 0, 'keep' => true, 'category' => 'ekonomi', 'region' => 'Bangka Barat', 'summary' => null]]])],
                        ],
                    ],
                ],
            ],
        ];

        Http::fakeSequence('https://ai503.example/*')
            ->push('Service Unavailable', 503)
            ->push($okPayload, 200);

        Http::fakeSequence('https://ai429.example/*')
            ->push('Rate Limit', 429)
            ->push($okPayload, 200);

        Http::fake([
            'https://ai401.example/*' => Http::response('Unauthorized', 401),
        ]);

        $c503 = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', baseUrl: 'https://ai503.example', retryDelayMs: 0);
        $r503 = $c503->classifyBatch($items, $categories);
        $this->assertTrue($r503['used']);
        $this->assertFalse($r503['fallback']);
        $this->assertSame(1, $r503['items'][0]['category_id']);

        $c429 = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', baseUrl: 'https://ai429.example', retryDelayMs: 0);
        $r429 = $c429->classifyBatch($items, $categories);
        $this->assertTrue($r429['used']);
        $this->assertFalse($r429['fallback']);
        $this->assertSame(1, $r429['items'][0]['category_id']);

        $c401 = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', baseUrl: 'https://ai401.example', retryDelayMs: 0);
        $r401 = $c401->classifyBatch($items, $categories);
        $this->assertFalse($r401['used']);
        $this->assertTrue($r401['fallback']);

        $count503 = count(Http::recorded(static fn (Request $req): bool => str_starts_with($req->url(), 'https://ai503.example/')));
        $count429 = count(Http::recorded(static fn (Request $req): bool => str_starts_with($req->url(), 'https://ai429.example/')));
        $count401 = count(Http::recorded(static fn (Request $req): bool => str_starts_with($req->url(), 'https://ai401.example/')));

        $this->assertSame(2, $count503);
        $this->assertSame(2, $count429);
        $this->assertSame(1, $count401);
    }

    public function test_test_connection_reports_unconfigured_success_retry_and_errors(): void
    {
        Http::preventStrayRequests();

        $unconfigured = new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: '');
        $resNone = $unconfigured->testConnection();
        $this->assertFalse($resNone['configured']);
        $this->assertFalse($resNone['ok']);
        Http::assertNothingSent();

        $okPayload = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => '{"decisions":[{"idx":0,"keep":true,"category":"ekonomi","region":"Mentok","summary":null}]}'],
                        ],
                    ],
                ],
            ],
        ];

        Http::fakeSequence('https://ping-ok.example/*')
            ->push('Busy', 503)
            ->push($okPayload, 200);

        Http::fake([
            'https://ping-401.example/*' => Http::response('Invalid key', 401),
            'https://ping-404.example/*' => Http::response('Not found', 404),
        ]);

        $resOk = (new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', model: 'gemini-3.5-flash-lite', baseUrl: 'https://ping-ok.example', retryDelayMs: 0))->testConnection();
        $this->assertTrue($resOk['configured']);
        $this->assertTrue($resOk['ok']);
        $this->assertSame(200, $resOk['status']);
        $this->assertGreaterThanOrEqual(0, $resOk['latency_ms']);

        $res401 = (new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', baseUrl: 'https://ping-401.example', retryDelayMs: 0))->testConnection();
        $this->assertFalse($res401['ok']);
        $this->assertSame(401, $res401['status']);
        $this->assertStringContainsString('tidak valid', $res401['message']);

        $res404 = (new NewsAiClassifier(enabled: true, provider: 'gemini', apiKey: 'k', baseUrl: 'https://ping-404.example', retryDelayMs: 0))->testConnection();
        $this->assertFalse($res404['ok']);
        $this->assertSame(404, $res404['status']);
        $this->assertStringContainsString('tidak ditemukan', $res404['message']);
    }
}
