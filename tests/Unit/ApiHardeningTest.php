<?php

namespace Tests\Unit;

use App\Enums\ActivityTarget;
use App\Support\PublicStorageUrl;
use Tests\TestCase;

class ApiHardeningTest extends TestCase
{
    public function test_activity_target_all_teams_enum_value(): void
    {
        $this->assertSame('all_teams', ActivityTarget::AllTeams->value);
    }

    public function test_extract_relative_path_supports_root_app_url(): void
    {
        config(['app.url' => 'https://example.test']);

        $this->assertSame(
            'slides/a.webp',
            PublicStorageUrl::extractRelativePath('https://example.test/storage/slides/a.webp', 'slides')
        );
        $this->assertSame(
            'innovations/logo.png',
            PublicStorageUrl::extractRelativePath('/storage/innovations/logo.png', 'innovations')
        );
    }

    public function test_extract_relative_path_supports_subpath_app_url(): void
    {
        config(['app.url' => 'https://babar.web.bps.go.id/smofbar-api']);

        $this->assertSame(
            'slides/photo.webp',
            PublicStorageUrl::extractRelativePath(
                'https://babar.web.bps.go.id/smofbar-api/storage/slides/photo.webp',
                'slides'
            )
        );
        $this->assertSame(
            'innovations/badge.png',
            PublicStorageUrl::extractRelativePath(
                '/smofbar-api/storage/innovations/badge.png',
                'innovations'
            )
        );
        $this->assertSame(
            'slides/fallback.webp',
            PublicStorageUrl::extractRelativePath('/storage/slides/fallback.webp', 'slides')
        );
    }

    public function test_extract_relative_path_rejects_foreign_host_and_traversal(): void
    {
        config(['app.url' => 'https://babar.web.bps.go.id/smofbar-api']);

        $this->assertNull(
            PublicStorageUrl::extractRelativePath('https://evil.example/smofbar-api/storage/slides/a.webp', 'slides')
        );
        $this->assertNull(
            PublicStorageUrl::extractRelativePath('/smofbar-api/storage/slides/../secret.env', 'slides')
        );
        $this->assertNull(
            PublicStorageUrl::extractRelativePath('/smofbar-api/storage/slides/%2e%2e/secret.env', 'slides')
        );
        $this->assertNull(
            PublicStorageUrl::extractRelativePath('/smofbar-api/storage/slides/nested/a.webp', 'slides')
        );
        $this->assertNull(
            PublicStorageUrl::extractRelativePath(null, 'slides')
        );
    }
}
