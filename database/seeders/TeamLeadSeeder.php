<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;

class TeamLeadSeeder extends Seeder
{
    /**
     * Seeder 12 akun Ketua Tim (1 akun per tim kerja) untuk pengujian lokal.
     * JANGAN dijalankan di server produksi.
     */
    public function run(): void
    {
        $teams = Team::orderBy('sort_order')->get();

        foreach ($teams as $index => $team) {
            $seq = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $nip = "1992010120180110{$seq}";
            $email = "ketua.{$team->code}@bps.go.id";
            $name = "Ketua Tim {$team->name}";

            $employee = Employee::withTrashed()->updateOrCreate(
                ['nip' => $nip],
                [
                    'name' => $name,
                    'email' => $email,
                    'position' => "Ketua Tim {$team->name}",
                    'grade' => 'III/c',
                    'status' => 'pns',
                    'phone' => "0812000010{$seq}",
                    'is_active' => true,
                ]
            );

            if ($employee->trashed()) {
                $employee->restore();
            }

            $user = User::withTrashed()->firstOrNew(['employee_id' => $employee->id]);
            $user->forceFill([
                'email' => $email,
                'password' => 'Password1234',
                'is_super_admin' => false,
                'is_active' => true,
                'must_change_password' => false,
                'failed_attempts' => 0,
                'locked_until' => null,
            ])->save();

            if ($user->trashed()) {
                $user->restore();
            }

            $user->teams()->sync([
                $team->id => ['role' => 'admin', 'is_primary' => true],
            ]);
        }
    }
}
