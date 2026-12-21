<?php

namespace Tests\Unit;

use App\Models\Link;
use App\Models\News;
use App\Models\Slide;
use App\Models\SocialSurvey;
use App\Models\SocialSurveyAssignment;
use App\Models\Team;
use App\Models\User;
use Tests\TestCase;

class TeamOwnershipTest extends TestCase
{
    public function test_slide_owner_team_maps_by_context(): void
    {
        $potret = new Slide(['context' => 'potret']);
        $distDoc = new Slide(['context' => 'distribusi_dokumentasi']);
        $distInf = new Slide(['context' => 'distribusi_inflasi']);
        $prodHayati = new Slide(['context' => 'produksi_hayati']);
        $sosialDoc = new Slide(['context' => 'sosial_dokumentasi']);

        $this->assertSame('humas', $potret->ownerTeamCode());
        $this->assertSame('distribusi', $distDoc->ownerTeamCode());
        $this->assertSame('distribusi', $distInf->ownerTeamCode());
        $this->assertSame('produksi', $prodHayati->ownerTeamCode());
        $this->assertSame('sosial', $sosialDoc->ownerTeamCode());
    }

    public function test_news_owner_team_is_nerwilis(): void
    {
        $this->assertSame('nerwilis', (new News)->ownerTeamCode());
    }

    public function test_social_survey_owner_team_is_sosial(): void
    {
        $this->assertSame('sosial', (new SocialSurvey)->ownerTeamCode());
        $this->assertSame('sosial', (new SocialSurveyAssignment)->ownerTeamCode());
        $this->assertSame(
            'mentok|belo laut|0015|50075|indah permata sari',
            SocialSurveyAssignment::makeRowKey(' MENTOK ', '0015', '50075', 'Indah Permata Sari', 'Belo Laut')
        );
    }

    public function test_link_owner_team_uses_related_team_code(): void
    {
        $link = new Link;
        $link->setRelation('team', new Team(['code' => 'umum']));

        $this->assertSame('umum', $link->ownerTeamCode());
    }

    public function test_user_lock_state_checks_future_timestamp(): void
    {
        $locked = (new User)->forceFill(['locked_until' => now()->addMinutes(10)]);
        $expired = (new User)->forceFill(['locked_until' => now()->subMinute()]);
        $normal = (new User)->forceFill(['locked_until' => null]);

        $this->assertTrue($locked->isLocked());
        $this->assertFalse($expired->isLocked());
        $this->assertFalse($normal->isLocked());
    }
}
