<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\SektoralActivity;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SektoralActivitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SektoralActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function makeUser(string $nip, string $name, ?string $adminTeamCode = null): User
    {
        $employee = Employee::create([
            'nip' => $nip,
            'name' => $name,
            'status' => 'pns',
        ]);

        $user = (new User)->forceFill([
            'employee_id' => $employee->id,
            'password' => 'Password1234',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $user->save();

        if ($adminTeamCode !== null) {
            $team = Team::where('code', $adminTeamCode)->firstOrFail();
            $user->teams()->attach($team->id, ['role' => 'admin', 'is_primary' => true]);
        }

        return $user;
    }

    public function test_seeder_imports_114_normalized_rows_idempotently(): void
    {
        $this->seed(SektoralActivitySeeder::class);
        $this->seed(SektoralActivitySeeder::class); // idempotent guard

        $this->assertSame(114, SektoralActivity::where('batch_year', 2027)->count());

        // Baris 4 CSV tanpa Unit Kerja mewarisi BKPSDM
        $asn = SektoralActivity::where('title', 'like', '%Aparatur Sipil Negara (ASN)%')->firstOrFail();
        $this->assertSame(
            'Badan Kepegawaian dan Pengembangan Sumber Daya Manusia Daerah Kabupaten Bangka Barat',
            $asn->producer_unit
        );
        $this->assertTrue($asn->is_new_romantik);
        $this->assertSame(3, $asn->romantikProgress());
        $this->assertSame(3, $asn->metadataProgress());

        // Baris salah kolom ("2027 tidak") dipindah ke notes
        $stunting = SektoralActivity::where('row_number', 62)->firstOrFail();
        $this->assertNull($stunting->division);
        $this->assertStringContainsString('2027 tidak', (string) $stunting->notes);

        // Nilai data_utilization = 4 pada baris No 45 menjadi null
        $dkup = SektoralActivity::where('row_number', 45)->firstOrFail();
        $this->assertNull($dkup->data_utilization);

        // Ejaan periode ternormalisasi
        $badPeriods = SektoralActivity::whereIn('period', ['bulanan', 'Semester', 'Triwulan'])->count();
        $this->assertSame(0, $badPeriods);

        $user = $this->makeUser('199201012016011001', 'Pegawai Biasa');
        Sanctum::actingAs($user);

        $this->getJson('/api/sektoral/activities?batch_year=2027')
            ->assertOk()
            ->assertJsonPath('data.summary.total_activities', 114)
            ->assertJsonPath('data.summary.effective_activities', 113)
            ->assertJsonPath('data.summary.duplicate_count', 1)
            ->assertJsonPath('data.summary.romantik_done', 6)
            ->assertJsonPath('data.summary.metadata_done', 13);
    }

    public function test_non_pss_user_cannot_mutate_sektoral_activities(): void
    {
        $nonPss = $this->makeUser('199201012016011002', 'Admin Sosial', 'sosial');
        Sanctum::actingAs($nonPss);

        $this->getJson('/api/sektoral/activities')->assertOk();

        $this->postJson('/api/sektoral/activities', [
            'kl_pemda' => 'Pemerintah Daerah Kabupaten Bangka Barat',
            'producer_unit' => 'Dinas Kesehatan Kabupaten Bangka Barat',
            'title' => 'Tes Unauthorized',
        ])->assertForbidden();
    }

    public function test_pss_admin_crud_checklist_bulk_and_import(): void
    {
        $pssAdmin = $this->makeUser('199201012016011003', 'Ketua PSS', 'pss');
        Sanctum::actingAs($pssAdmin);

        // Validasi URL berbahaya dan kode di luar rentang
        $this->postJson('/api/sektoral/activities', [
            'kl_pemda' => 'Pemerintah Daerah Kabupaten Bangka Barat',
            'producer_unit' => 'Dinas Kesehatan Kabupaten Bangka Barat',
            'title' => 'Tes Validasi',
            'metadata_url' => 'javascript:alert(1)',
            'collection_method' => 9,
            'data_utilization' => 4,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['metadata_url', 'collection_method', 'data_utilization']);

        // Create
        $createRes = $this->postJson('/api/sektoral/activities', [
            'batch_year' => 2027,
            'kl_pemda' => 'Pemerintah Daerah Kabupaten Bangka Barat',
            'producer_unit' => 'Dinas Kesehatan Kabupaten Bangka Barat',
            'title' => 'Survei Kesehatan Daerah 2027',
            'period' => 'bulanan',
            'collection_method' => 2,
            'data_utilization' => 3,
            'is_priority' => true,
            'planned_2027' => true,
        ])->assertCreated();

        $id = $createRes->json('data.id');
        $this->assertSame('Bulanan', $createRes->json('data.period'));
        $this->assertSame(0, $createRes->json('data.romantik_progress'));

        // Toggle 1/3 -> 3/3 + Link INDAH BPS
        $this->putJson("/api/sektoral/activities/{$id}", [
            'romantik_pengajuan' => true,
        ])->assertOk()->assertJsonPath('data.romantik_progress', 1);

        $this->putJson("/api/sektoral/activities/{$id}", [
            'romantik_rekomendasi' => true,
            'romantik_komitmen' => true,
            'metadata_input' => true,
            'metadata_perinda' => true,
            'metadata_sirusa' => true,
            'metadata_url' => 'https://indah.bps.go.id/detail/sample',
        ])->assertOk()
            ->assertJsonPath('data.romantik_progress', 3)
            ->assertJsonPath('data.metadata_progress', 3)
            ->assertJsonPath('data.metadata_url', 'https://indah.bps.go.id/detail/sample')
            ->assertJsonPath('data.updated_by_name', 'Ketua PSS');

        // Bulk update
        $this->patchJson('/api/sektoral/activities/bulk-update', [
            'items' => [
                ['id' => $id, 'planned_2027' => false, 'notes' => 'Ditunda'],
            ],
        ])->assertOk()->assertJsonPath('updated', 1);

        $this->assertDatabaseHas('sektoral_activities', [
            'id' => $id,
            'planned_2027' => false,
            'notes' => 'Ditunda',
        ]);

        // Import append & replace
        $this->postJson('/api/sektoral/activities/import', [
            'batch_year' => 2027,
            'strategy' => 'append',
            'rows' => [
                [
                    'kl_pemda' => 'Kejaksaan Negeri',
                    'producer_unit' => 'Kejaksaan Negeri Bangka Barat',
                    'title' => 'Kompilasi Perkara 2027',
                    'period' => 'triwulan',
                ],
            ],
        ])->assertOk()->assertJsonPath('imported', 1);

        $this->assertSame(2, SektoralActivity::where('batch_year', 2027)->count());

        $this->postJson('/api/sektoral/activities/import', [
            'batch_year' => 2027,
            'strategy' => 'replace',
            'rows' => [
                [
                    'kl_pemda' => 'Kementerian Agama',
                    'producer_unit' => 'Kementerian Agama Bangka Barat',
                    'title' => 'Data Haji 2027',
                ],
            ],
        ])->assertOk()->assertJsonPath('imported', 1);

        $this->assertSame(1, SektoralActivity::where('batch_year', 2027)->count());

        $newId = SektoralActivity::where('batch_year', 2027)->value('id');
        $this->deleteJson("/api/sektoral/activities/{$newId}")->assertNoContent();
        $this->assertSame(0, SektoralActivity::where('batch_year', 2027)->count());
    }
}
