<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SuspensionAppeal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminSuspensionAppealController extends Controller
{
    /**
     * Display all suspension appeals.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    'pending',
                    'reviewing',
                    'more_information_required',
                    'approved',
                    'rejected',
                ]),
            ],
        ]);

        $appeals = SuspensionAppeal::with([
            'label:id,name,email,role,label_status,account_status,suspended_at,suspension_reason',
            'label.labelProfile',
            'reviewer:id,name,email',
        ])
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status'])
            )
            ->latest()
            ->paginate(20);

        return response()->json([
            'message' => 'Suspension appeals retrieved successfully.',
            'appeals' => $appeals,
        ]);
    }

    /**
     * Display a specific suspension appeal.
     */
    public function show(SuspensionAppeal $appeal): JsonResponse
    {
        $appeal->load([
            'label:id,name,email,role,label_status,account_status,suspended_at,suspension_reason',
            'label.labelProfile',
            'reviewer:id,name,email',
        ]);

        return response()->json([
            'message' => 'Suspension appeal retrieved successfully.',
            'appeal' => $appeal,
        ]);
    }

    /**
     * Update the status of a suspension appeal.
     */
    public function update(
        Request $request,
        SuspensionAppeal $appeal
    ): JsonResponse {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in([
                    'reviewing',
                    'more_information_required',
                    'approved',
                    'rejected',
                ]),
            ],

            'admin_notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        return DB::transaction(function () use ($request, $appeal, $validated) {

            $appeal = SuspensionAppeal::whereKey($appeal->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Approved and rejected appeals are final.
            if (in_array($appeal->status, ['approved', 'rejected'])) {
                return response()->json([
                    'message' => 'This appeal has already been finalized and cannot be updated.',
                ], 422);
            }

            $appeal->update([
                'status' => $validated['status'],
                'admin_notes' => $validated['admin_notes']
                    ?? $appeal->admin_notes,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $appeal->load([
                'label:id,name,email,role,account_status',
                'reviewer:id,name,email',
            ]);

            return response()->json([
                'message' => 'Suspension appeal updated successfully.',
                'appeal' => $appeal,
            ]);
        });
    }
}
