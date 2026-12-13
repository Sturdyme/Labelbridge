<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SuspensionAppeal;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SuspensionAppealController extends Controller
{
    /**
     * Submit a suspension appeal.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        // Only label accounts can submit suspension appeals.
        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'Only label accounts can submit suspension appeals.',
            ], 403);
        }

        // Only suspended labels can submit an appeal.
        if ($user->account_status !== 'suspended') {
            return response()->json([
                'message' => 'Your label account is not suspended.',
            ], 403);
        }

        $validated = $request->validate([
            'appeal_message' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],

            'evidence_url' => [
                'nullable',
                'url',
                'max:2048',
            ],
        ]);

        return DB::transaction(function () use ($user, $validated) {

            // Lock the user's record to prevent simultaneous duplicate submissions.
            $label = User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Recheck suspension status inside the transaction.
            if (
                $label->role !== 'label' ||
                $label->account_status !== 'suspended'
            ) {
                return response()->json([
                    'message' => 'Your label account is not currently suspended.',
                ], 403);
            }

            // Prevent multiple unresolved appeals.
            $existingAppeal = SuspensionAppeal::where(
                'label_user_id',
                $label->id
            )
                ->whereIn('status', [
                    'pending',
                    'reviewing',
                    'more_information_required',
                ])
                ->exists();

            if ($existingAppeal) {
                return response()->json([
                    'message' => 'You already have an unresolved suspension appeal. Please wait for the administrator to review it.',
                ], 409);
            }

            $appeal = SuspensionAppeal::create([
                'label_user_id' => $label->id,
                'suspension_reason' => $label->suspension_reason,
                'appeal_message' => $validated['appeal_message'],
                'evidence_url' => $validated['evidence_url'] ?? null,
                'status' => 'pending',
            ]);

            return response()->json([
                'message' => 'Your suspension appeal has been submitted successfully. Please wait for the administrator to review it.',
                'appeal' => $appeal,
            ], 201);
        });
    }

    /**
     * Get the authenticated label's suspension appeal history.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'Only label accounts can view suspension appeals.',
            ], 403);
        }

        $appeals = SuspensionAppeal::where(
            'label_user_id',
            $user->id
        )
            ->latest()
            ->paginate(15);

        return response()->json([
            'message' => 'Suspension appeals retrieved successfully.',
            'appeals' => $appeals,
        ]);
    }
}
