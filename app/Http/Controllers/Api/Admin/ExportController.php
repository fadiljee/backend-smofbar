<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EvaluationResponse;
use App\Models\User;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    private function sanitizeCell(mixed $value): string
    {
        $str = is_scalar($value) ? (string) $value : ($value === null ? '' : json_encode($value));
        $str = str_replace(["\r\n", "\r", "\n"], ' ', $str);
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  callable(resource): void  $writer
     */
    private function streamCsv(string $filename, array $headers, callable $writer): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $writer): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            // UTF-8 BOM agar Excel membaca karakter Indonesia dengan benar
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            $writer($out);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    public function activityLogs(Request $request): StreamedResponse
    {
        $query = ActivityLog::query()
            ->with('user.employee:id,nip,name')
            ->orderByDesc('created_at');

        if ($request->filled('action')) {
            $query->where('action', trim((string) $request->string('action')));
        }
        if ($request->filled('date_from')) {
            try {
                $query->where('created_at', '>=', Carbon::parse((string) $request->string('date_from'))->startOfDay());
            } catch (\Throwable) {
            }
        }
        if ($request->filled('date_to')) {
            try {
                $query->where('created_at', '<=', Carbon::parse((string) $request->string('date_to'))->endOfDay());
            } catch (\Throwable) {
            }
        }
        if ($request->filled('q')) {
            $q = '%'.trim((string) $request->string('q')).'%';
            $query->where(function ($sub) use ($q): void {
                $sub->where('action', 'like', $q)
                    ->orWhere('ip', 'like', $q)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $q)
                        ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $q)->orWhere('nip', 'like', $q)));
            });
        }

        ActivityLogger::log('export.activity_logs');
        $filename = 'smofbar-activity-logs-'.now()->format('Y-m-d').'.csv';

        return $this->streamCsv(
            $filename,
            ['ID', 'Waktu', 'Aksi', 'Pengguna', 'NIP', 'Email', 'IP', 'Subjek', 'User Agent'],
            function ($out) use ($query): void {
                foreach ($query->limit(5000)->lazy(200) as $log) {
                    fputcsv($out, [
                        $log->id,
                        $log->created_at?->toDateTimeString() ?? '',
                        $this->sanitizeCell($log->action),
                        $this->sanitizeCell($log->user?->employee?->name ?? 'Sistem'),
                        $this->sanitizeCell($log->user?->employee?->nip ?? ''),
                        $this->sanitizeCell($log->user?->email ?? ''),
                        $this->sanitizeCell($log->ip ?? ''),
                        $this->sanitizeCell($log->subject_type ? class_basename($log->subject_type).'#'.$log->subject_id : ''),
                        $this->sanitizeCell($log->user_agent ?? ''),
                    ]);
                }
            }
        );
    }

    public function users(): StreamedResponse
    {
        ActivityLogger::log('export.users');
        $filename = 'smofbar-users-'.now()->format('Y-m-d').'.csv';

        return $this->streamCsv(
            $filename,
            ['ID', 'NIP', 'Nama', 'Email', 'Jabatan', 'Status Pegawai', 'Super Admin', 'Aktif', 'Tim Kerja', 'Login Terakhir', 'IP Terakhir'],
            function ($out): void {
                $query = User::query()
                    ->with(['employee:id,nip,name,position,status', 'teams:id,code,name'])
                    ->orderBy('id');

                foreach ($query->lazy(200) as $user) {
                    $teamList = $user->teams
                        ->map(fn ($t) => $t->code.'('.$t->pivot->role.')')
                        ->implode('; ');

                    fputcsv($out, [
                        $user->id,
                        $this->sanitizeCell($user->employee?->nip ?? ''),
                        $this->sanitizeCell($user->employee?->name ?? ''),
                        $this->sanitizeCell($user->email),
                        $this->sanitizeCell($user->employee?->position ?? ''),
                        $this->sanitizeCell($user->employee?->status ?? ''),
                        $user->is_super_admin ? 'Ya' : 'Tidak',
                        $user->is_active ? 'Aktif' : 'Nonaktif',
                        $this->sanitizeCell($teamList),
                        $user->last_login_at?->toDateTimeString() ?? '',
                        $this->sanitizeCell($user->last_login_ip ?? ''),
                    ]);
                }
            }
        );
    }

    public function evaluations(Request $request): StreamedResponse
    {
        $query = EvaluationResponse::query()
            ->with(['period:id,name,year', 'user.employee:id,nip,name'])
            ->when($request->filled('evaluation_period_id'), fn ($q) => $q->where('evaluation_period_id', (int) $request->integer('evaluation_period_id')))
            ->orderByDesc('id');

        ActivityLogger::log('export.evaluations', null, [
            'evaluation_period_id' => $request->input('evaluation_period_id'),
        ]);
        $filename = 'smofbar-evaluations-'.now()->format('Y-m-d').'.csv';

        return $this->streamCsv(
            $filename,
            ['ID', 'Periode', 'Tahun', 'Responden', 'NIP', 'Akses', 'Tampilan', 'Kemudahan', 'Editing', 'Fitur', 'Komentar', 'Waktu Kirim'],
            function ($out) use ($query): void {
                foreach ($query->lazy(200) as $row) {
                    fputcsv($out, [
                        $row->id,
                        $this->sanitizeCell($row->period?->name ?? ''),
                        $row->period?->year ?? '',
                        $this->sanitizeCell($row->user?->employee?->name ?? $row->user?->email ?? ''),
                        $this->sanitizeCell($row->user?->employee?->nip ?? ''),
                        $row->access,
                        $row->display,
                        $row->ease,
                        $row->editing,
                        $row->features,
                        $this->sanitizeCell($row->comment ?? ''),
                        $row->created_at?->toDateTimeString() ?? '',
                    ]);
                }
            }
        );
    }
}
