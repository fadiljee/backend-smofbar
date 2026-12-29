<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Console\Command;

class UnlockUser extends Command
{
    protected $signature = 'smofbar:unlock {nip}';

    protected $description = 'Buka kunci sementara akun pengguna berdasarkan NIP';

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

        $accounts->unlock($user);
        $this->info("Akun {$user->name} ({$nip}) berhasil dibuka kuncinya.");

        return self::SUCCESS;
    }
}
