<?php

namespace Database\Seeders;

use App\Models\News;
use App\Models\NewsCategory;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class NewsSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/nerwilis-news.json');
        if (! is_file($jsonPath)) {
            return;
        }

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        $items = $payload['items'] ?? [];
        if (! is_array($items) || empty($items)) {
            return;
        }

        $categories = NewsCategory::pluck('id', 'slug');
        $fetchedAt = ! empty($payload['updatedAt'])
            ? Carbon::parse($payload['updatedAt'])
            : now();

        foreach ($items as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $url = trim((string) ($item['articleUrl'] ?? $item['url'] ?? ''));
            if ($title === '' || $url === '') {
                continue;
            }

            $categorySlug = $this->mapCategorySlug((string) ($item['category'] ?? 'Umum'));
            $publishedAt = ! empty($item['publishedIso'])
                ? Carbon::parse($item['publishedIso'])
                : now();

            $urlHash = hash('sha256', $url);
            $titleHash = hash('sha256', (string) Str::of($title)->lower()->squish());

            News::updateOrCreate(
                ['url_hash' => $urlHash],
                [
                    'news_category_id' => $categories[$categorySlug] ?? ($categories['umum'] ?? null),
                    'title' => Str::limit($title, 295, ''),
                    'url' => Str::limit($url, 995, ''),
                    'title_hash' => $titleHash,
                    'source' => Str::limit(trim((string) ($item['source'] ?? 'Google News')), 95, ''),
                    'region' => Str::limit(trim((string) ($item['location'] ?? 'Bangka Barat')), 55, ''),
                    'summary' => $item['summary'] ?? null,
                    'image_url' => $item['imageUrl'] ?? null,
                    'published_at' => $publishedAt,
                    'fetched_at' => $fetchedAt,
                ]
            );
        }
    }

    private function mapCategorySlug(string $label): string
    {
        $normalized = strtolower(trim($label));

        return match (true) {
            str_contains($normalized, 'ekonomi') => 'ekonomi',
            str_contains($normalized, 'tambang') || str_contains($normalized, 'timah') => 'pertambangan',
            str_contains($normalized, 'tani') || str_contains($normalized, 'kebun') => 'pertanian',
            str_contains($normalized, 'ikan') || str_contains($normalized, 'nelayan') => 'perikanan',
            str_contains($normalized, 'pemerintah') => 'pemerintahan',
            str_contains($normalized, 'lingkungan') => 'lingkungan',
            default => 'umum',
        };
    }
}
