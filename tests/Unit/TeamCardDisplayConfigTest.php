<?php

namespace Tests\Unit;

use App\Models\TeamCard;
use Tests\TestCase;

class TeamCardDisplayConfigTest extends TestCase
{
    public function test_sanitize_keeps_valid_display_config(): void
    {
        $config = TeamCard::sanitizeDisplayConfig([
            'span' => 'full',
            'variant' => 'mint',
            'item_style' => 'list',
            'icon' => 'spreadsheet',
            'icon_tone' => 'teal',
            'kicker' => '  Seksi 01 · Arsip  ',
            'badge_text' => '  UTAMA  ',
            'show_count' => true,
        ]);

        $this->assertSame([
            'span' => 'full',
            'variant' => 'mint',
            'item_style' => 'list',
            'icon' => 'spreadsheet',
            'icon_tone' => 'teal',
            'kicker' => 'Seksi 01 · Arsip',
            'badge_text' => 'UTAMA',
            'show_count' => true,
        ], $config);
    }

    public function test_sanitize_strips_invalid_enums_and_unknown_keys(): void
    {
        $config = TeamCard::sanitizeDisplayConfig([
            'span' => 'gigantic',
            'variant' => 'neon',
            'item_style' => 'carousel',
            'icon' => 'rocket',
            'icon_tone' => 'purple',
            'unknown' => 'should-drop',
            'kicker' => str_repeat('A', 100),
            'badge_text' => str_repeat('B', 60),
        ]);

        $this->assertSame([
            'kicker' => str_repeat('A', 80),
            'badge_text' => str_repeat('B', 40),
        ], $config);
    }

    public function test_sanitize_omits_empty_strings_and_returns_null_when_empty(): void
    {
        $this->assertNull(TeamCard::sanitizeDisplayConfig(null));
        $this->assertNull(TeamCard::sanitizeDisplayConfig([]));
        $this->assertNull(TeamCard::sanitizeDisplayConfig([
            'kicker' => '   ',
            'badge_text' => '',
            'span' => 'invalid',
        ]));
    }

    public function test_sanitize_preserves_show_count_false(): void
    {
        $config = TeamCard::sanitizeDisplayConfig([
            'show_count' => false,
        ]);

        $this->assertSame(['show_count' => false], $config);
    }
}
