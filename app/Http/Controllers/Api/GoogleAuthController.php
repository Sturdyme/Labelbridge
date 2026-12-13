<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Str;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the user to Google.
     *
     * For new registrations, the frontend supplies
     * role=artist or role=label.
     */
public function redirect(Request $request): RedirectResponse
{
    $role = $request->query('role');
    $mode = $request->query('mode', 'register');

    if (! in_array($mode, ['login', 'register'], true)) {
        abort(422, 'Invalid Google authentication mode.');
    }

    if ($role !== null && ! in_array($role, ['artist', 'label'], true)) {
        abort(422, 'Invalid registration role.');
    }

    if ($mode === 'login') {
        $role = null;
    }

    $request->session()->put('google_auth_mode', $mode);
    $request->session()->put('google_registration_role', $role);

    return Socialite::driver('google')
        ->scopes(['openid', 'email', 'profile'])
        ->redirect();
}

    /**
     * Handle Google's callback.
     */
    public function callback(Request $request): RedirectResponse
    {
        $frontendUrl = rtrim(config('app.frontend_url'), '/');

       $mode = $request->session()->pull('google_auth_mode', 'register');

$registrationRole = $request->session()->pull(
    'google_registration_role'
);

        try {
            $googleUser = Socialite::driver('google')->user();

            $googleId = $googleUser->getId();
            $email = mb_strtolower(trim($googleUser->getEmail() ?? ''));

            // Google may expose this field under either name,
            // depending on the user-info response.
            $googleEmailVerified =
                $googleUser->user['email_verified']
                ?? $googleUser->user['verified_email']
                ?? false;

            if (
                ! $googleId ||
                ! filter_var($email, FILTER_VALIDATE_EMAIL) ||
               ! filter_var($googleEmailVerified, FILTER_VALIDATE_BOOLEAN)
            ) {
                return redirect(
                    $frontendUrl . '/login?error=google_email_not_verified'
                );
            }

            // First, look for an account already linked to this Google ID.
            $user = User::where('google_id', $googleId)->first();

            if ($user && mb_strtolower($user->email) !== $email) {
    return redirect(
        $frontendUrl . '/login?error=google_email_mismatch'
    );
}

            if (! $user) {
                // Check whether this verified Google email belongs
                // to an existing Labelbridge account.
                $user = User::where('email', $email)->first();

                if ($user) {
                    // Only link an existing account if its email
                    // was already verified in Labelbridge.
                    if (! $user->email_verified_at) {
                        return redirect(
                            $frontendUrl . '/login?error=account_link_required'
                        );
                    }

                    if ($user->google_id && $user->google_id !== $googleId) {
                        return redirect(
                            $frontendUrl . '/login?error=google_account_conflict'
                        );
                    }

                    // Preserve the existing user's role and account status.
                    $user->forceFill([
                        'google_id' => $googleId,
                    ])->save();
                } else {
    // Login must never create a new Labelbridge account.
    if ($mode === 'login') {
        $request->session()->forget('google_registration_role');

        return redirect(
            $frontendUrl . '/login?error=google_account_not_found'
        );
    }

    // This is a new registration.
    $role = $registrationRole;

    if (! in_array($role, ['artist', 'label'], true)) {
        return redirect(
            $frontendUrl . '/register?error=role_required'
        );
    }

  $user = new User();

$user->name = $googleUser->getName()
    ?: 'Labelbridge User';

$user->email = $email;
$user->password = Str::random(64);
$user->google_id = $googleId;
$user->role = $role;

$user->label_status = $role === 'label'
    ? 'pending'
    : null;

$user->email_verified_at = now();

$user->save();
}
            }

            // A previously linked Google account must still have
            // a verified email from Google's current response.
            if (! $user->email_verified_at) {
                $user->forceFill([
                    'email_verified_at' => now(),
                ])->save();
            }

            // Create a short-lived, single-use authorization code.
            $code = Str::random(64);

            Cache::put(
                'google_auth_code:' . $code,
                ['user_id' => $user->id],
                now()->addMinutes(2)
            );

            $request->session()->forget('google_registration_role');

            return redirect(
                $frontendUrl . '/auth/google/callback#code=' .
                urlencode($code)
            );

        } catch (Throwable $exception) {
            report($exception);

            $request->session()->forget('google_registration_role');

            return redirect(
                $frontendUrl . '/login?error=google_auth_failed'
            );
        }
    }

    /**
     * Exchange the one-time authorization code for a Sanctum token.
     */
    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:64'],
        ]);

        // Pull retrieves and removes the code, making it single-use.
        $storedCode = Cache::pull(
            'google_auth_code:' . $validated['code']
        );

        if (! $storedCode) {
            return response()->json([
                'message' => 'This Google authentication code is invalid or has expired. Please try again.',
            ], 422);
        }

        $user = User::find($storedCode['user_id']);

        if (! $user) {
            return response()->json([
                'message' => 'The associated Labelbridge account could not be found.',
            ], 404);
        }

        $token = $user->createToken('labelbridge-google')->plainTextToken;

        $isSuspendedLabel =
            $user->role === 'label' &&
            $user->account_status === 'suspended';

        return response()->json([
            'message' => $isSuspendedLabel
                ? 'Google login successful. Your label account is suspended. Please submit an appeal.'
                : 'Google authentication successful.',

            'token' => $token,
            'token_type' => 'Bearer',

            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'label_status' => $user->label_status,
                'email_verified_at' => $user->email_verified_at,
                'account_status' => $user->account_status,

                'suspended_at' => $user->role === 'label'
                    ? $user->suspended_at
                    : null,

                'suspension_reason' => $user->role === 'label'
                    ? $user->suspension_reason
                    : null,
            ],
        ]);
    }
}
