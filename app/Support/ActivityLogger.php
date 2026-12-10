<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogger
{
    public static function resolveClientIp(?Request $request): ?string
    {
        if (! $request) {
            return null;
        }

        if ($request->isFromTrustedProxy()) {
            $cfIp = trim((string) $request->header('CF-Connecting-IP', ''));
            if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
                return $cfIp;
            }
        }

        return $request->ip();
    }

    public static function log(string $action, ?Model $subject = null, array $props = [], ?int $userId = null): void
    {
        $request = app()->bound('request') ? request() : null;

        ActivityLog::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'ip' => self::resolveClientIp($request),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'properties' => $props ?: null,
        ]);
    }
}
