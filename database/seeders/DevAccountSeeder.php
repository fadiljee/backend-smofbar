<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

class DevAccountSeeder extends Seeder
{
    /**
     * Akun contoh 3 role untuk pengujian lokal (JANGAN dijalankan di produksi).
     */
    public function run(): void
    {
        $teams = Team::pluck('id', 'code');

        $accounts = [
            [
                'nip' => '199001012015011001',
                'name' => 'Super Admin SMOFBAR',
                'email' => 'superadmin@bps.go.id',
                'position' => 'Kepala Subbagian Umum',
                'grade' => 'III/d',
                'status' => 'pns',
                'phone' => '081200000001',
                'is_super_admin' => true,
                'teams' => [
                    'umum' => ['role' => 'admin', 'is_primary' => true],
                ],
            ],
            [
                'nip' => '199102022016011002',
                'name' => 'Ketua Tim Kerja',
                'email' => 'ketuatim@bps.go.id',
                'position' => 'Statistisi Ahli Muda',
                'grade' => 'III/c',
                'status' => 'pns',
                'phone' => '081200000002',
                'is_super_admin' => false,
                'teams' => [
                    'umum' => ['role' => 'admin', 'is_primary' => true],
                    'sdm' => ['role' => 'admin', 'is_primary' => false],
                    'nerwilis' => ['role' => 'admin', 'is_primary' => false],
                ],
            ],
            [
                'nip' => '199303032018012003',
                'name' => 'Anggota Tim Pegawai',
                'email' => 'pegawai@bps.go.id',
                'position' => 'Statistisi Ahli Pertama',
                'grade' => 'III/a',
                'status' => 'pns',
                'phone' => '081200000003',
                'is_super_admin' => false,
                'teams' => [
                    'umum' => ['role' => 'member', 'is_primary' => true],
                ],
            ],
        ];

        foreach ($accounts as $item) {
            $employee = Employee::withTrashed()->updateOrCreate(
                ['nip' => $item['nip']],
                [
                    'name' => $item['name'],
                    'email' => $item['email'],
                    'position' => $item['position'],
                    'grade' => $item['grade'],
                    'status' => $item['status'],
                    'phone' => $item['phone'],
                    'is_active' => true,
                ]
            );

            if ($employee->trashed()) {
                $employee->restore();
            }

            $user = User::withTrashed()->firstOrNew(['employee_id' => $employee->id]);
            $user->forceFill([
                'email' => $item['email'],
                'password' => 'Password1234',
                'is_super_admin' => $item['is_super_admin'],
                'is_active' => true,
                'must_change_password' => false,
                'failed_attempts' => 0,
                'locked_until' => null,
            ])->save();

            if ($user->trashed()) {
                $user->restore();
            }

            $sync = [];
            foreach ($item['teams'] as $code => $pivot) {
                if (isset($teams[$code])) {
                    $sync[$teams[$code]] = $pivot;
                }
            }
            $user->teams()->sync($sync);
        }
    }
}
