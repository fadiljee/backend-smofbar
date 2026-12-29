<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Carbon\Carbon;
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
        $emailsToReset = [];
        $credentialsPath = null;

        try {
            DB::transaction(function () use ($batch, $teams, &$credentials, &$emailsToReset, &$credentialsPath): void {
                $rows = collect($this->rows($batch))->map(fn ($r) => $this->normalize($r));

                foreach ($rows as $row) {
                    $emp = Employee::withTrashed()->updateOrCreate(
                        ['nip' => $row['nip']],
                        [
                            'nip_bps' => $row['nip_bps'],
                            'name' => $row['nama'],
                            'email' => $row['email'],
                            'personal_email' => $row['personal_email'],
                            'position' => $row['jabatan'],
                            'division' => $row['division'],
                            'grade' => $row['golongan'],
                            'rank' => $row['rank'],
                            'status' => $row['status'],
                            'phone' => $row['telepon'],
                            'bank_name' => $row['bank_name'],
                            'bank_account_number' => $row['bank_account_number'],
                            'official_vehicle' => $row['official_vehicle'],
                            'vehicle_plate' => $row['vehicle_plate'],
                            'npwp' => $row['npwp'],
                            'nik' => $row['nik'],
                            'tmt_bps_babar' => $row['tmt_bps_babar'],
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
                            $emailsToReset[] = $row['email'];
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

                    if (count($row['tim']) > 0) {
                        $this->syncTeams($user, $row['tim'], $teams);
                    }
                }

                $credentialsPath = $credentials ? $this->storeCredentials($batch, $credentials) : null;

                $batch->update([
                    'status' => 'applied',
                    'applied_at' => now(),
                    'credentials_path' => $credentialsPath,
                ]);
            });
        } catch (\Throwable $e) {
            if ($credentialsPath && Storage::exists($credentialsPath)) {
                Storage::delete($credentialsPath);
            }
            throw $e;
        }

        foreach ($emailsToReset as $email) {
            Password::sendResetLink(['email' => $email]);
        }

        ActivityLogger::log('import.apply', $batch, [
            'new' => $batch->new_count,
            'updated' => $batch->updated_count,
        ]);
    }

    /** Unduh kredensial hanya sekali, lalu hapus file terenkripsinya. */
    public function downloadCredentials(ImportBatch $batch): Response
    {
        abort_if(
            ! $batch->credentials_path || $batch->credentials_downloaded_at || ! Storage::exists($batch->credentials_path),
            410,
            'File kredensial sudah diunduh, tidak ditemukan, atau kedaluwarsa.'
        );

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
        $path = Storage::path($batch->file_path);
        $firstLine = '';
        $fh = fopen($path, 'r');
        if ($fh !== false) {
            $firstLine = (string) fgets($fh);
            fclose($fh);
        }

        $delimiter = ',';
        $semiCount = substr_count($firstLine, ';');
        $commaCount = substr_count($firstLine, ',');
        $tabCount = substr_count($firstLine, "\t");
        if ($tabCount > $commaCount && $tabCount >= $semiCount) {
            $delimiter = "\t";
        } elseif ($semiCount > $commaCount) {
            $delimiter = ';';
        }

        $csv = Reader::createFromPath($path, 'r');
        $csv->setDelimiter($delimiter);

        $headers = null;
        foreach ($csv->getRecords() as $index => $record) {
            $cells = array_values($record);
            if ($headers === null) {
                $seen = [];
                $headers = [];
                foreach ($cells as $colIdx => $rawHeader) {
                    $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string) $rawHeader);
                    $clean = strtolower(trim(preg_replace('/\s+/', ' ', (string) $clean)));
                    if ($clean === '') {
                        $headers[$colIdx] = "__empty_{$colIdx}";
                        continue;
                    }
                    $count = ($seen[$clean] ?? 0) + 1;
                    $seen[$clean] = $count;
                    $headers[$colIdx] = $count === 1 ? $clean : "{$clean}__dup{$count}";
                }
                continue;
            }

            // Lewati baris yang seluruh selnya kosong (biasa muncul dari ekspor Excel)
            $hasContent = false;
            foreach ($cells as $c) {
                if (trim((string) $c) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if (! $hasContent) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $colIdx => $headerKey) {
                $assoc[$headerKey] = $cells[$colIdx] ?? '';
            }

            yield $index => $assoc;
        }
    }

    private function pickField(array $normalized, array $keys): ?string
    {
        foreach ($keys as $k) {
            if (isset($normalized[$k]) && $normalized[$k] !== '') {
                return $normalized[$k];
            }
        }

        return null;
    }

    private function parseDate(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }

        try {
            if (preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4}$/', $raw)) {
                $sep = str_contains($raw, '/') ? '/' : '-';
                return Carbon::createFromFormat("d{$sep}m{$sep}Y", $raw)->format('Y-m-d');
            }

            return Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalize(array $r): array
    {
        $normalized = [];
        foreach ($r as $key => $value) {
            if (str_starts_with((string) $key, '__empty_')) {
                continue;
            }
            $cleanKey = preg_replace('/^\xEF\xBB\xBF/', '', (string) $key);
            $cleanKey = preg_replace('/__dup\d+$/', '', (string) $cleanKey);
            $cleanKey = strtolower(trim(preg_replace('/\s+/', ' ', (string) $cleanKey)));
            $val = trim((string) $value);
            if ($cleanKey !== '' && (! isset($normalized[$cleanKey]) || $normalized[$cleanKey] === '')) {
                $normalized[$cleanKey] = $val;
            }
        }

        $nipRaw = $this->pickField($normalized, ['nip']) ?? '';
        $nipClean = preg_replace('/\s+/', '', ltrim($nipRaw, "'"));

        $emailRaw = $this->pickField($normalized, ['email bps', 'email_bps', 'email']);
        $gmailRaw = $this->pickField($normalized, ['gmail', 'email pribadi', 'personal_email']);

        $grade = $this->pickField($normalized, ['golongan', 'grade', 'gol ruang', 'gol. ruang']);
        $rank = $this->pickField($normalized, ['pangkat', 'rank']);
        $rankGrade = $this->pickField($normalized, ['pangkat/gol ruang', 'pangkat/gol. ruang', 'pangkat / gol ruang']);
        if ($rankGrade && (! $rank || ! $grade)) {
            $parts = array_map('trim', explode('/', $rankGrade, 2));
            if (! $rank && ($parts[0] ?? '') !== '') {
                $rank = $parts[0];
            }
            if (! $grade && ($parts[1] ?? '') !== '') {
                $grade = $parts[1];
            }
        }

        $tmtRaw = $this->pickField($normalized, ['tmt bps babar', 'tmt_bps_babar', 'tmt']);
        $timRaw = $this->pickField($normalized, ['tim', 'tim kerja']) ?? '';

        return [
            'nip' => $nipClean,
            'nip_bps' => ltrim((string) ($this->pickField($normalized, ['nip bps', 'nip_bps']) ?? ''), "'") ?: null,
            'nama' => $this->pickField($normalized, ['nama', 'name']) ?? '',
            'email' => $emailRaw ? strtolower($emailRaw) : null,
            'personal_email' => $gmailRaw ? strtolower($gmailRaw) : null,
            'jabatan' => $this->pickField($normalized, ['jabatan', 'position']),
            'division' => $this->pickField($normalized, ['fungsi/subbag', 'fungsi / subbag', 'fungsi', 'subbag', 'division', 'unit kerja']),
            'golongan' => $grade,
            'rank' => $rank,
            'status' => strtolower($this->pickField($normalized, ['status', 'status pegawai']) ?? 'pns') ?: 'pns',
            'telepon' => ltrim((string) ($this->pickField($normalized, ['telepon', 'phone', 'no hp', 'no. hp']) ?? ''), "'") ?: null,
            'bank_name' => $this->pickField($normalized, ['nama bank', 'bank', 'bank_name']),
            'bank_account_number' => ltrim((string) ($this->pickField($normalized, ['nomor rekening', 'no rekening', 'no. rekening', 'bank_account_number']) ?? ''), "'") ?: null,
            'official_vehicle' => $this->pickField($normalized, ['kendaraan dinas', 'official_vehicle']),
            'vehicle_plate' => $this->pickField($normalized, ['nomor plat', 'no plat', 'no. plat', 'plat nomor', 'vehicle_plate']),
            'npwp' => ltrim((string) ($this->pickField($normalized, ['npwp']) ?? ''), "'") ?: null,
            'nik' => ltrim((string) ($this->pickField($normalized, ['nik']) ?? ''), "'") ?: null,
            'tmt_bps_babar' => $this->parseDate($tmtRaw),
            'tmt_raw' => $tmtRaw,
            'tim' => array_values(array_filter(array_map(
                fn (string $code) => strtolower(trim($code)),
                explode(';', $timRaw)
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
        $maxLengths = [
            'nama' => [150, 'Nama'],
            'nip_bps' => [30, 'NIP BPS'],
            'email' => [150, 'Email BPS'],
            'personal_email' => [150, 'Gmail'],
            'jabatan' => [120, 'Jabatan'],
            'division' => [120, 'Fungsi/Subbag'],
            'golongan' => [20, 'Golongan'],
            'rank' => [80, 'Pangkat'],
            'telepon' => [20, 'Telepon'],
            'bank_name' => [80, 'Nama Bank'],
            'bank_account_number' => [50, 'Nomor Rekening'],
            'official_vehicle' => [120, 'Kendaraan Dinas'],
            'vehicle_plate' => [30, 'Nomor Plat'],
            'npwp' => [40, 'NPWP'],
            'nik' => [30, 'NIK'],
        ];
        foreach ($maxLengths as $key => [$max, $label]) {
            if ($row[$key] !== null && mb_strlen((string) $row[$key]) > $max) {
                $errors[] = "{$label} melebihi batas {$max} karakter";
            }
        }
        if (! in_array($row['status'], self::STATUSES, true)) {
            $errors[] = 'Status tidak dikenal';
        }
        if ($row['email'] && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email BPS tidak valid';
        }
        if ($row['personal_email'] && ! filter_var($row['personal_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Gmail tidak valid';
        }
        if ($row['email'] && isset($seenEmails[$row['email']])) {
            $errors[] = 'Email duplikat di file';
        }
        if (
            $row['email']
            && (
                Employee::withTrashed()->where('email', $row['email'])->where('nip', '!=', $row['nip'])->exists()
                || User::withTrashed()->where('email', $row['email'])->whereDoesntHave('employee', fn ($q) => $q->where('nip', $row['nip']))->exists()
            )
        ) {
            $errors[] = 'Email sudah dipakai pegawai lain';
        }
        if ($row['tmt_raw'] && ! $row['tmt_bps_babar']) {
            $errors[] = 'Format TMT BPS Babar tidak valid (gunakan YYYY-MM-DD atau DD/MM/YYYY)';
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
            || $e->nip_bps !== $r['nip_bps']
            || $e->email !== $r['email']
            || $e->personal_email !== $r['personal_email']
            || $e->position !== $r['jabatan']
            || $e->division !== $r['division']
            || $e->grade !== $r['golongan']
            || $e->rank !== $r['rank']
            || $e->status !== $r['status']
            || $e->phone !== $r['telepon']
            || $e->bank_name !== $r['bank_name']
            || $e->bank_account_number !== $r['bank_account_number']
            || $e->official_vehicle !== $r['official_vehicle']
            || $e->vehicle_plate !== $r['vehicle_plate']
            || $e->npwp !== $r['npwp']
            || $e->nik !== $r['nik']
            || $e->tmt_bps_babar?->format('Y-m-d') !== $r['tmt_bps_babar']
            || ! $e->is_active
            || $e->trashed();
    }
}
