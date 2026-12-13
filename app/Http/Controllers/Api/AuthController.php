<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {

    $request->merge([
    'email' => mb_strtolower(trim((string) $request->input('email'))),
]); 

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                'unique:users,email',
            ],
            'password' => [
                'required',
                'confirmed',
                PasswordRule::min(12)
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    ->uncompromised(),
            ],
            'role' => [
                'required',
                Rule::in(['artist', 'label']),
            ],
        ]);

      $user = new User();

        $user->name = $validated['name'];
        $user->email = mb_strtolower($validated['email']);
        $user->password = Hash::make($validated['password']);
        $user->role = $validated['role'];
        $user->label_status = $validated['role'] === 'label'
    ? 'pending'
    : null;

       $user->save();

        $user->sendEmailVerificationNotification();

        return response()->json([
            'account_status' => $user->account_status,
            'message' => $user->role === 'label'
            ? 'Registration successful. Verify your email and wait label approval.'
            : 'Registration successful. Please verify your email.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'label_status' => $user->label_status,
                'email_verified_at' => $user->email_verified_at,
                'account_status' => $user->account_status,
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {

    $request->merge([
    'email' => mb_strtolower(trim((string) $request->input('email'))),
]);

        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $email = mb_strtolower($validated['email']);

        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check(
            $validated['password'],
            $user->password
        )) {
            return response()->json([
                'message' => 'The provided credentials are incorrect.',
            ], 401);
        }

        $token = $user->createToken('labelbridge-api')->plainTextToken;

      $isSuspended = $user->account_status === 'suspended';

return response()->json([
    'message' => $isSuspended
        ? 'Login successful. Your account is suspended. Please contact support for assistance.'
        : 'Login successful.',

    'token' => $token,
    'token_type' => 'Bearer',
    'user' => $this->userData($user),
]);
    }

    public function forgotPassword(Request $request)
    {
        $request->merge([
    'email' => mb_strtolower(trim((string) $request->input('email'))),
]);

        $request->validate([
            'email' => ['required', 'email', 'max:255']
        ]);

        Password::sendResetLink(
            $request->only('email')
        );

        return response()->json([
            'message' => 'If an account exists with that email, a password reset link has been sent.'
        ]);
    }

   
public function resetPassword(Request $request)
{
    $request->merge([
        'email' => mb_strtolower(trim((string) $request->input('email'))),
    ]);

    $request->validate([
        'token' => ['required'],
        'email' => ['required', 'email', 'max:255'],
        'password' => [
            'required',
            'confirmed',
            PasswordRule::min(12)
                ->mixedCase()
                ->numbers()
                ->symbols()
                ->uncompromised(),
        ],
    ]);

    $status = Password::reset(
        $request->only(
            'email',
            'password',
            'password_confirmation',
            'token'
        ),
        function ($user, $password) {
            DB::transaction(function () use ($user, $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Invalidate all existing login tokens.
                $user->tokens()->delete();
            });

            event(new PasswordReset($user));
        }
    );

    if ($status !== Password::PASSWORD_RESET) {
        return response()->json([
            'message' => 'This password reset link is invalid or has expired. Please request a new password reset link.'
        ], 400);
    }

    return response()->json([
        'message' => 'Your password has been reset successfully. You can now log in with your new password.'
    ]);
}

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }

    // Return the authemticated user.

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userData($request->user()),
        ]);
    }

    // Limit which user fields are returned by the API.
    private function userData(User $user): array
    {
        return [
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
        ];
    }
}
