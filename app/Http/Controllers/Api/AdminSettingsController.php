<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminSettingsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'message' => 'Admin settings retrieved successfully.',
            'user' => $this->userData($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        // Normalize the email address before validation.
        $request->merge([
            'email' => mb_strtolower(trim($request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],

            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
        ]);

        $emailChanged = $user->email !== $validated['email'];

        $user->name = $validated['name'];
        $user->email = $validated['email'];

        if ($emailChanged) {
            // A changed email address must be verified again.
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->SendEmailVerificationNotification();
        }

        return response()->json([
            'message' => $emailChanged
            ? 'Profile updated. Please verify your new email address.'
            : 'Profile updated successfully.',

            'email_verification_required' => $emailChanged,

            'user' => $this->userData($user),
        ]);

    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => [
                'required',
                'current_password:sanctum',
            ],

            'password' => [
                'required',
                'confirmed',
                Password::min(12)
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    ->uncompromised(),
            ],
        ]);

        $user->password = Hash::make($validated['password']);
        $user->save();

        // Keep the current device logged in.
        $currentToken = $user->currentAccessToken();

        if ($currentToken && method_exists($currentToken, 'getKey')) {
            $user->tokens()
                ->where('id', '!=', $currentToken->getKey())
                ->delete();
        }

        return response()->json([
            'message' => 'Password changed successfully. Other active sessions have been logged out.',
        ]);
    }

    private function userData($user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'email_verified_at' => $user->email_verified_at,
            'created_at' => $user->created_at,
        ];
    }
}
