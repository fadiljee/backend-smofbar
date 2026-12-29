<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Console\Command;

class ResetUserPassword extends Command
{
    protected $signature = 'smofbar:reset-password {nip}';

    protected $description = 'Reset password akun pengguna berdasarkan NIP (jalur pemulihan terminal)';

    public function handle(AccountService $accounts): int
    {
        $nip = trim((string) $this->argument('nip'));

        $user = User::query()
            ->with('employee')
            ->whereHas('employee', fn ($q) => $q->where('nip', $nip))
            ->first();

        if (! $user) {
            $this->error("Pengguna dengan NIP {$nip} tidak ditemukan.");

            return self::FAILURE;
        }

        $plain = $accounts->resetPassword($user);

        $this->info("Password untuk {$user->name} ({$nip}) berhasil direset.");
        $this->warn("Password baru : {$plain}");
        $this->line('Semua sesi aktif telah dihapus. Wajib diganti pada login berikutnya.');

        return self::SUCCESS;
    }
}
