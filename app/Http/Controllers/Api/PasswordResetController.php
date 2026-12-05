<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class PasswordResetController extends Controller
{
    public function sendLink(Request $request): JsonResponse
    {
        abort_unless(config('smofbar.onboarding') === 'email', 404);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        Password::sendResetLink(['email' => strtolower($data['email'])]);

        // Selalu kembalikan respons netral agar tidak membocorkan keberadaan email
        return response()->json([
            'message' => 'Jika email terdaftar, tautan reset password telah dikirim.',
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        abort_unless(config('smofbar.onboarding') === 'email', 404);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
        ]);

        $status = Password::reset(
            [
                'email' => strtolower($data['email']),
                'password' => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $data['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                    'password_changed_at' => now(),
                    'failed_attempts' => 0,
                    'locked_until' => null,
                ])->save();

                DB::table('sessions')->where('user_id', $user->id)->delete();
                ActivityLogger::log('password.reset', $user, [], $user->id);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => 'Password berhasil diatur ulang. Silakan login kembali.']);
    }
}
