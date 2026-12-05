<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Csv\Reader;

class EmployeeImporter
{
    private const STATUSES = ['pns', 'pppk', 'ppnpn', 'tenaga_ahli'];

    /** Tahap 1: baca dan validasi, TANPA menulis data pegawai. */
    public function preview(ImportBatch $batch): array
    {
        $teams = Team::pluck('id', 'code');
        $existing = Employee::withTrashed()->get()->keyBy('nip');
        $seen = [];
        $seenEmails = [];
        $result = [
            'new' => 0,
            'update' => 0,
            'unchanged' => 0,
            'total' => 0,
            'errors' => [],
            'missing' => [],
        ];

        foreach ($this->rows($batch) as $line => $raw) {
            $row = $this->normalize($raw);
            $result['total']++;
            $errors = $this->validateRow($row, $teams, $seen, $seenEmails);

            if ($errors) {
                $result['errors'][] = [
                    'line' => $line + 1,
                    'nip' => $row['nip'],
                    'messages' => $errors,
                ];

                continue;
            }

            $seen[$row['nip']] = true;
            if ($row['email']) {
                $seenEmails[$row['email']] = $row['nip'];
            }

            $emp = $existing->get($row['nip']);
            if (! $emp) {
                $result['new']++;
            } elseif ($this->differs($emp, $row)) {
                $result['update']++;
            } else {
                $result['unchanged']++;
            }
        }

        // Aktif di DB tetapi tidak ada di CSV: hanya ditandai, TIDAK dihapus
        $result['missing'] = $existing
            ->filter(fn (Employee $e) => $e->is_active && ! isset($seen[$e->nip]))
            ->map(fn (Employee $e) => ['nip' => $e->nip, 'name' => $e->name])
            ->values()
            ->all();

        $batch->update([
            'total_rows' => $result['total'],
            'new_count' => $result['new'],
            'updated_count' => $result['update'],
            'error_count' => count($result['errors']),
            'missing_count' => count($result['missing']),
            'errors' => $result['errors'] ?: null,
            'missing' => $result['missing'] ?: null,
            'status' => 'previewed',
        ]);

        return $result;
    }

    /** Tahap 2: tulis ke database. Diblokir jika masih ada baris error. */
    public function apply(ImportBatch $batch): void
    {
        abort_if($batch->error_count > 0, 422, 'Perbaiki baris error pada CSV terlebih dahulu.');
        abort_if($batch->status === 'applied', 409, 'Batch ini sudah diterapkan.');

        $teams = Team::pluck('id', 'code');
        $credentials = [];

        foreach (collect($this->rows($batch))->map(fn ($r) => $this->normalize($r))->chunk(100) as $chunk) {
            DB::transaction(function () use ($chunk, $teams, &$credentials): void {
                foreach ($chunk as $row) {
                    $emp = Employee::withTrashed()->updateOrCreate(
                        ['nip' => $row['nip']],
                        [
                            'name' => $row['nama'],
                            'email' => $row['email'],
                            'position' => $row['jabatan'],
                            'grade' => $row['golongan'],
                            'status' => $row['status'],
                            'phone' => $row['telepon'],
                            'is_active' => true,
                        ]
                    );

                    if ($emp->trashed()) {
                        $emp->restore();
                    }

                    $user = User::withTrashed()->firstOrNew(['employee_id' => $emp->id]);
                    if (! $user->exists) {
                        $plain = Str::password(12, symbols: false);
                        $user->forceFill([
                            'email' => $row['email'],
                            'password' => $plain,
                            'must_change_password' => true,
                            'is_active' => true,
                        ])->save();

                        if (config('smofbar.onboarding') === 'email' && $row['email']) {
                            Password::sendResetLink(['email' => $row['email']]);
                        } else {
                            $credentials[] = [$row['nip'], $row['nama'], $plain];
                        }
                    } else {
                        if ($user->trashed()) {
                            $user->restore();
                        }
                        if ($user->email !== $row['email']) {
                            $user->update(['email' => $row['email']]);
                        }
                    }

                    $this->syncTeams($user, $row['tim'], $teams);
                }
            });
        }

        $batch->update([
            'status' => 'applied',
            'applied_at' => now(),
            'credentials_path' => $credentials ? $this->storeCredentials($batch, $credentials) : null,
        ]);

        ActivityLogger::log('import.apply', $batch, [
            'new' => $batch->new_count,
            'updated' => $batch->updated_count,
        ]);
    }

    /** Unduh kredensial hanya sekali, lalu hapus file terenkripsinya. */
    public function downloadCredentials(ImportBatch $batch): Response
    {
        abort_if(! $batch->credentials_path || $batch->credentials_downloaded_at, 410, 'File kredensial sudah diunduh atau kedaluwarsa.');

        $csv = Crypt::decryptString(Storage::get($batch->credentials_path));
        Storage::delete($batch->credentials_path);

        $batch->update([
            'credentials_downloaded_at' => now(),
            'credentials_path' => null,
        ]);

        ActivityLogger::log('import.credentials_downloaded', $batch);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="kredensial-batch-'.$batch->id.'.csv"',
        ]);
    }

    /** Keanggotaan mengikuti CSV, tetapi peran admin TIDAK pernah dicabut oleh impor. */
    private function syncTeams(User $user, array $codes, Collection $teams): void
    {
        $current = $user->teams()->get()->keyBy('code');

        foreach ($codes as $i => $code) {
            $id = $teams[$code];
            if ($current->has($code)) {
                $user->teams()->updateExistingPivot($id, ['is_primary' => $i === 0]);
            } else {
                $user->teams()->attach($id, ['role' => 'member', 'is_primary' => $i === 0]);
            }
        }

        $stale = $current
            ->filter(fn ($t) => $t->pivot->role === 'member' && ! in_array($t->code, $codes, true))
            ->pluck('id');

        if ($stale->isNotEmpty()) {
            $user->teams()->detach($stale);
        }
    }

    public function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private function storeCredentials(ImportBatch $batch, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['nip', 'nama', 'password_sementara']);
        foreach ($rows as $row) {
            fputcsv($stream, array_map(fn ($v) => $this->sanitizeCsvCell((string) $v), $row));
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        $path = "private/credentials/batch-{$batch->id}.enc";
        Storage::put($path, Crypt::encryptString($csv));

        return $path;
    }

    private function rows(ImportBatch $batch): iterable
    {
        $csv = Reader::createFromPath(Storage::path($batch->file_path), 'r');
        $csv->setHeaderOffset(0);

        return $csv->getRecords();
    }

    private function normalize(array $r): array
    {
        $normalized = [];
        foreach ($r as $key => $value) {
            $normalized[strtolower(trim((string) $key))] = trim((string) $value);
        }

        return [
            'nip' => $normalized['nip'] ?? '',
            'nama' => $normalized['nama'] ?? '',
            'email' => ($normalized['email'] ?? '') !== '' ? strtolower($normalized['email']) : null,
            'jabatan' => ($normalized['jabatan'] ?? '') !== '' ? $normalized['jabatan'] : null,
            'golongan' => ($normalized['golongan'] ?? '') !== '' ? $normalized['golongan'] : null,
            'status' => strtolower($normalized['status'] ?? 'pns') ?: 'pns',
            'telepon' => ($normalized['telepon'] ?? '') !== '' ? $normalized['telepon'] : null,
            'tim' => array_values(array_filter(array_map(
                fn (string $code) => strtolower(trim($code)),
                explode(';', $normalized['tim'] ?? '')
            ))),
        ];
    }

    private function validateRow(array $row, Collection $teams, array $seen, array $seenEmails): array
    {
        $errors = [];

        if (! preg_match('/^[0-9A-Za-z\-]{5,30}$/', $row['nip'])) {
            $errors[] = 'NIP tidak valid';
        }
        if (isset($seen[$row['nip']])) {
            $errors[] = 'NIP duplikat di file';
        }
        if ($row['nama'] === '') {
            $errors[] = 'Nama kosong';
        }
        if (! in_array($row['status'], self::STATUSES, true)) {
            $errors[] = 'Status tidak dikenal';
        }
        if ($row['email'] && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email tidak valid';
        }
        if ($row['email'] && isset($seenEmails[$row['email']])) {
            $errors[] = 'Email duplikat di file';
        }
        if ($row['email'] && Employee::withTrashed()->where('email', $row['email'])->where('nip', '!=', $row['nip'])->exists()) {
            $errors[] = 'Email sudah dipakai pegawai lain';
        }
        if (! $row['tim']) {
            $errors[] = 'Tim kosong';
        }
        foreach ($row['tim'] as $code) {
            if (! $teams->has($code)) {
                $errors[] = "Tim tidak dikenal: {$code}";
            }
        }

        return $errors;
    }

    private function differs(Employee $e, array $r): bool
    {
        return $e->name !== $r['nama']
            || $e->email !== $r['email']
            || $e->position !== $r['jabatan']
            || $e->grade !== $r['golongan']
            || $e->status !== $r['status']
            || $e->phone !== $r['telepon']
            || ! $e->is_active
            || $e->trashed();
    }
}
