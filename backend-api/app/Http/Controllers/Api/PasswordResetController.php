<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverPasswordReset;
use App\Models\User;
use App\Services\CustomerCommunications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;

class PasswordResetController extends Controller
{
    public function requestLink(Request $request, CustomerCommunications $communications)
    {
        $fields = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $frontend = config('communications.frontend_url');
        if ($communications->emailEnabled() && $frontend && (app()->environment(['local', 'testing']) || str_starts_with($frontend, 'https://'))) {
            try {
                Password::broker()->sendResetLink($fields + ['status' => true], function (User $user, string $token) {
                    DeliverPasswordReset::dispatch($user->ID, $token);
                });
            } catch (Throwable $error) {
                Log::warning('Password recovery link could not be queued.', ['error_type' => $error::class]);
            }
        }
        return response()->json(['message' => 'If an active account matches, a reset link will arrive shortly.']);
    }

    public function reset(Request $request)
    {
        $fields = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed', new \App\Rules\InstallationPassword],
        ]);
        $status = Password::broker()->reset($fields + ['status' => true], function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password)])->save();
            $user->tokens()->delete();
        });
        if ($status !== Password::PasswordReset) return response()->json(['message' => 'The password reset link is invalid or has expired.'], 422);
        return response()->json(['message' => 'Your password has been reset. Sign in with your new password.']);
    }
}
