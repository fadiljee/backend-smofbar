<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\Link;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountService;
use App\Services\EmployeeImporter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SmofbarApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_cannot_access_protected_endpoints(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->getJson('/api/pages')->assertUnauthorized();
        $this->getJson('/api/news')->assertUnauthorized();
    }

    public function test_login_with_nip_and_must_change_password_gate(): void
    {
        $employee = Employee::create([
            'nip' => '199001012015011001',
            'name' => 'Budi Santoso',
            'email' => 'budi@bps.go.id',
            'status' => 'pns',
        ]);

        $user = (new User)->forceFill([
            'employee_id' => $employee->id,
            'email' => 'budi@bps.go.id',
            'password' => 'TempPass1234',
            'must_change_password' => true,
            'is_active' => true,
        ]);
        $user->save();

        $this->postJson('/api/login', [
            'login' => '199001012015011001',
            'password' => 'TempPass1234',
        ])->assertOk()->assertJsonPath('data.must_change_password', true);

        // Terkunci 423 sebelum ganti password
        $this->getJson('/api/pages')->assertStatus(423);

        // Ganti password
        $this->putJson('/api/password', [
            'current_password' => 'TempPass1234',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertNoContent();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->getJson('/api/pages')->assertOk();
    }

    public function test_team_admin_can_only_manage_own_team_links(): void
    {
        $umum = Team::where('code', 'umum')->firstOrFail();
        $sdm = Team::where('code', 'sdm')->firstOrFail();

        $employee = Employee::create(['nip' => '199101012015011002', 'name' => 'Admin Umum', 'status' => 'pns']);
        $user = (new User)->forceFill([
            'employee_id' => $employee->id,
            'password' => 'Password1234',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $user->save();
        $user->teams()->attach($umum->id, ['role' => 'admin', 'is_primary' => true]);

        $this->actingAs($user)
            ->withSession(['login_at' => now()->timestamp])
            ->postJson('/api/links', [
                'team_id' => $umum->id,
                'section' => 'layanan',
                'title' => 'Tautan Umum',
                'url' => 'https://bps.go.id',
            ])->assertCreated();

        $this->actingAs($user)
            ->withSession(['login_at' => now()->timestamp])
            ->postJson('/api/links', [
                'team_id' => $sdm->id,
                'section' => 'layanan',
                'title' => 'Tautan SDM',
                'url' => 'https://bps.go.id',
            ])->assertForbidden();

        $this->assertSame(1, Link::count());
    }

    public function test_csv_import_preview_apply_and_one_time_credentials_download(): void
    {
        Storage::fake('local');
        $csv = "nip,nama,email,jabatan,golongan,status,tim,telepon\n"
            ."199203052018012002,Siti Aminah,siti@bps.go.id,Pranata Komputer,III/b,pns,pti;umum,08123456789\n";
        Storage::put('private/imports/test.csv', $csv);

        $batch = ImportBatch::create([
            'filename' => 'test.csv',
            'file_path' => 'private/imports/test.csv',
            'file_hash' => hash('sha256', $csv),
            'status' => 'previewed',
        ]);

        $importer = app(EmployeeImporter::class);
        $summary = $importer->preview($batch);

        $this->assertSame(1, $summary['new']);
        $this->assertEmpty($summary['errors']);

        $importer->apply($batch->fresh());
        $batch->refresh();

        $this->assertSame('applied', $batch->status);
        $this->assertNotNull($batch->credentials_path);
        $this->assertDatabaseHas('employees', ['nip' => '199203052018012002']);

        $response = $importer->downloadCredentials($batch);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('199203052018012002', $response->getContent());
        $this->assertNull($batch->fresh()->credentials_path);
    }

    public function test_cannot_deactivate_last_super_admin(): void
    {
        $emp = Employee::create(['nip' => '198801012010011001', 'name' => 'Super', 'status' => 'pns']);
        $super = (new User)->forceFill([
            'employee_id' => $emp->id,
            'password' => 'Password1234',
            'is_super_admin' => true,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $super->save();

        $this->expectException(HttpException::class);
        app(AccountService::class)->deactivate($super);
    }
}
