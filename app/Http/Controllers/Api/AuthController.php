<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function login(Request $request): MeResource|JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($data['login']);

        $user = User::query()
            ->where('email', $login)
            ->orWhereHas('employee', fn ($q) => $q->where('nip', $login))
            ->first();

        if ($user?->isLocked()) {
            $minutes = max(1, (int) ceil(now()->diffInMinutes($user->locked_until, false)));

            return response()->json([
                'message' => "Akun terkunci sementara. Coba lagi dalam {$minutes} menit.",
            ], 423);
        }

        $valid = $user && $user->is_active && Hash::check($data['password'], $user->password);

        if (! $valid) {
            if ($user) {
                $user->increment('failed_attempts');
                $user->refresh();
                if ($user->failed_attempts >= config('smofbar.max_failed', 5)) {
                    $user->forceFill([
                        'failed_attempts' => 0,
                        'locked_until' => now()->addMinutes(config('smofbar.lock_minutes', 15)),
                    ])->save();
                }
            }

            ActivityLogger::log('login.failed', null, ['login' => $login], $user?->id);

            return response()->json(['message' => 'NIP/email atau password salah.'], 422);
        }

        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('login_at', now()->timestamp);
        }

        $user->forceFill([
            'failed_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => ActivityLogger::resolveClientIp($request),
        ])->save();

        ActivityLogger::log('login.success', $user);

        return new MeResource($user->load('employee', 'teams'));
    }

    public function me(Request $request): MeResource
    {
        return new MeResource($request->user()->load('employee', 'teams'));
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($user) {
            ActivityLogger::log('logout', $user, [], $user->id);
        }

        return response()->noContent();
    }

    public function changePassword(Request $request): Response
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'confirmed',
                'different:current_password',
                Password::min(10)->letters()->numbers(),
            ],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $data['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();

        // Akhiri sesi lain milik user ini
        if ($request->hasSession()) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        ActivityLogger::log('password.changed', $user);

        return response()->noContent();
    }

    public function updateProfile(Request $request): MeResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'nip_bps' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'grade' => ['nullable', 'string', 'max:20'],
            'rank' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20'],
            'personal_email' => ['nullable', 'email', 'max:150'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'official_vehicle' => ['nullable', 'string', 'max:120'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nik' => ['nullable', 'string', 'max:30'],
            'tmt_bps_babar' => ['nullable', 'date'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_avatar' => ['nullable', 'boolean'],
        ]);

        $cleanName = trim($data['name']);
        $user->loadMissing('employee');
        if ($user->employee) {
            $empUpdate = ['name' => $cleanName];
            $optionalFields = [
                'nip_bps', 'position', 'division', 'grade', 'rank', 'phone',
                'personal_email', 'bank_name', 'bank_account_number',
                'official_vehicle', 'vehicle_plate', 'npwp', 'nik', 'tmt_bps_babar',
            ];
            foreach ($optionalFields as $field) {
                if (array_key_exists($field, $data)) {
                    $val = $data[$field];
                    if (is_string($val)) {
                        $val = trim($val);
                        if ($field === 'personal_email' && $val !== '') {
                            $val = strtolower($val);
                        }
                        $val = $val === '' ? null : $val;
                    }
                    $empUpdate[$field] = $val;
                }
            }
            $user->employee->update($empUpdate);
        }

        $oldAvatar = $user->avatar_path;
        $nextAvatar = $oldAvatar;

        if ($request->hasFile('avatar')) {
            $nextAvatar = $this->storeOptimizedAvatar($request->file('avatar'));
        } elseif ($request->boolean('remove_avatar')) {
            $nextAvatar = null;
        }

        if ($nextAvatar !== $oldAvatar) {
            $user->forceFill(['avatar_path' => $nextAvatar])->save();
            $this->deleteLocalAvatar($oldAvatar);
        }

        ActivityLogger::log('profile.updated', $user, [
            'name' => $cleanName,
            'avatar_updated' => $nextAvatar !== $oldAvatar,
        ]);

        return new MeResource($user->fresh()->load('employee', 'teams'));
    }

    private function storeOptimizedAvatar(UploadedFile $file): string
    {
        $dir = 'avatars';
        $raw = @file_get_contents($file->getRealPath());

        if ($raw !== false && function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($raw);
            if ($src !== false) {
                $origW = imagesx($src);
                $origH = imagesy($src);
                $side = min($origW, $origH);
                $srcX = (int) floor(($origW - $side) / 2);
                $srcY = (int) floor(($origH - $side) / 2);
                $targetSize = min($side, 512);

                $canvas = imagecreatetruecolor($targetSize, $targetSize);
                imagealphablending($canvas, false);
                imagesavealpha($canvas, true);
                imagecopyresampled($canvas, $src, 0, 0, $srcX, $srcY, $targetSize, $targetSize, $side, $side);
                imagedestroy($src);

                $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
                $relativePath = $dir . '/' . Str::uuid()->toString() . '.' . $ext;
                Storage::disk('public')->makeDirectory($dir);
                $absPath = Storage::disk('public')->path($relativePath);

                $saved = $ext === 'webp'
                    ? @imagewebp($canvas, $absPath, 80)
                    : @imagejpeg($canvas, $absPath, 82);

                imagedestroy($canvas);

                if ($saved && is_file($absPath)) {
                    return $relativePath;
                }
            }
        }

        return $file->store($dir, 'public');
    }

    private function deleteLocalAvatar(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }
        $clean = ltrim($relativePath, '/');
        if (str_starts_with($clean, 'avatars/')) {
            Storage::disk('public')->delete($clean);
        }
    }
}
