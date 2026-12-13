<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabelProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;


class AdminLabelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'sometimes',
                'required',
                Rule::in(['pending', 'approved', 'rejected']),
            ],
        ]);

        $labels = User::query()
            ->where('users.role', 'label')
            ->leftJoin(
                'label_profiles',
                'label_profiles.user_id',
                '=',
                'users.id'
            )
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where(
                    'users.label_status',
                    $validated['status']
                )
            )
            ->orderBy('users.created_at')
            ->get([
                'users.id',
                'users.name',
                'users.email',
                'users.label_status',
                'users.email_verified_at',
                'users.created_at',
                'label_profiles.label_name',
                'label_profiles.certification_status',
                'label_profiles.certified_at',
                'label_profiles.certification_expires_at',
                'users.account_status',
                'users.suspended_at',
                'users.suspension_reason',
            ]);

        return response()->json([
            'labels' => $labels,
        ]);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in(['approved', 'rejected']),
            ],
        ]);

        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'This account is not a label.',
            ], 422);
        }

        $user->label_status = $validated['status'];
        $user->save();

        return response()->json([
            'message' => $validated['status'] === 'approved'
            ? 'Label approved successfully.' : 'Label rejected successfully.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'label_status' => $user->label_status,

            ],

        ]);
    }

    public function revokeCertification(User $user): JsonResponse
    {
        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'This account is not a label.',
            ], 422);
        }

        $labelProfile = LabelProfile::where(
            'user_id',
            $user->id
        )->first();

        if (! $labelProfile) {
            return response()->json([
                'message' => 'Label profile not found.',
            ], 404);
        }

       $labelProfile->certification_status = 'revoked';
       $labelProfile->save();

        return response()->json([
            'message' => 'Label certification revoked successfully.',
            'certification_status' => 'revoked',
            'label_name' => $labelProfile->label_name,
        ]);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'This account is not a label.',
            ], 422);
        }

        if ($user->account_status === 'suspended') {
            return response()->json([
                'message' => 'This label account is already suspended.',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

       $user->account_status = 'suspended';
       $user->suspended_at = now();
       $user->suspension_reason = $validated['reason'];
       $user->save();
       
       $user->tokens()->delete();

    
        return response()->json([
            'message' => 'Label account suspended successfully.',
            'account_status' => 'suspended',
        ]);

    }

    // Restore a suspended label account

    public function restore(User $user): JsonResponse
    {
        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'This account is not a label.',
            ], 422);
        }

        if ($user->account_status !== 'suspended') {
            return response()->json([
                'message' => 'This label account is not suspended.',
            ], 422);
        }

      $user->account_status = 'active';
      $user->suspended_at = null;
      $user->suspension_reason = null;
      $user->save(); 

        return response()->json([
            'message' => 'Label account restored successfully.',
            'account_status' => 'active',
        ]);
    }
}
