<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MakeSuperAdmin extends Command
{
    protected $signature = 'smofbar:make-super-admin {nip} {name} {email?}';

    protected $description = 'Buat atau promosikan akun Super Admin SMOFBAR dengan password acak sekali pakai';

    public function handle(): int
    {
        $nip = trim((string) $this->argument('nip'));
        $name = trim((string) $this->argument('name'));
        $email = $this->argument('email') ? strtolower(trim((string) $this->argument('email'))) : null;

        if (! preg_match('/^[0-9A-Za-z\-]{5,30}$/', $nip)) {
            $this->error('Format NIP tidak valid.');

            return self::FAILURE;
        }

        $plainPassword = Str::password(14, symbols: false);

        $user = DB::transaction(function () use ($nip, $name, $email, $plainPassword): User {
            $employee = Employee::withTrashed()->updateOrCreate(
                ['nip' => $nip],
                [
                    'name' => $name,
                    'email' => $email,
                    'status' => 'pns',
                    'is_active' => true,
                ]
            );

            if ($employee->trashed()) {
                $employee->restore();
            }

            $user = User::withTrashed()->firstOrNew(['employee_id' => $employee->id]);
            $user->forceFill([
                'email' => $email,
                'password' => $plainPassword,
                'is_super_admin' => true,
                'is_active' => true,
                'must_change_password' => true,
                'failed_attempts' => 0,
                'locked_until' => null,
                'deleted_at' => null,
            ])->save();

            return $user;
        });

        ActivityLogger::log('super.cli_created', $user, ['nip' => $nip]);

        $this->info('Super Admin berhasil dibuat/diperbarui.');
        $this->line("NIP      : {$nip}");
        $this->line("Nama     : {$name}");
        $this->line('Email    : '.($email ?? '-'));
        $this->warn("Password : {$plainPassword}");
        $this->line('Catat password di atas sekarang (tidak ditampilkan lagi). Wajib diganti pada login pertama.');

        return self::SUCCESS;
    }
}
