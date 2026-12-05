<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        // Batas sesi mutlak (mis. 8 jam), terlepas dari aktivitas (khusus sesi cookie web)
        if ($request->hasSession()) {
            $loginAt = $request->session()->get('login_at');
            $maxSeconds = config('smofbar.absolute_hours', 8) * 3600;

            if (! $loginAt || (now()->timestamp - $loginAt) > $maxSeconds) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return response()->json(['message' => 'Sesi berakhir. Silakan login kembali.'], 401);
            }
        }

        if (! $user->is_active) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'Akun dinonaktifkan.'], 403);
        }

        if ($user->must_change_password && ! $request->routeIs('me', 'password.change', 'logout')) {
            return response()->json([
                'code' => 'password_change_required',
                'message' => 'Silakan ganti password terlebih dahulu.',
            ], 423);
        }

        return $next($request);
    }
}
