<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabelReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminLabelReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'sometimes',
                'required',
                Rule::in(['pending', 'reviewing', 'resolved', 'dismissed']),
            ],
        ]);

        $reports = LabelReport::with([
            'reporter:id,name,email',
            'label:id,name,email,account_status,label_status',
            'label.labelProfile:id,user_id,label_name,logo,certification_status,certified_at,certification_expires_at',
            'reviewer:id,name',
        ])
            ->when(
                isset($validated['status']),
                fn ($query) => $query->where('status', $validated['status'])
            )
            ->latest()
            ->paginate(20);

        return response()->json([
            'reports' => $reports,
        ]);
    }

    // view one report

    public function show(LabelReport $report): JsonResponse
    {
        $report->load([
            'reporter:id,name,email',
            'label:id,name,email,role,label_status,account_status,suspended_at,suspension_reason',
            'label.labelProfile',
            'reviewer:id,name',
        ]);

        return response()->json([
            'report' => $report,
        ]);
    }

    public function update(Request $request, LabelReport $report): JsonResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                'in:reviewing,resolved,dismissed',
            ],
            'admin_notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);

        // Prevent updating a report that has already been resolved or dismissed.
        if (in_array($report->status, ['resolved', 'dismissed'])) {
            return response()->json([
                'message' => 'This report has already been closed.',
            ], 422);
        }

        $report->update([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $report->admin_notes,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Report status updated successfully.',
            'report' => [
                'id' => $report->id,
                'status' => $report->status,
                'admin_notes' => $report->admin_notes,
                'reviewed_by' => $report->reviewed_by,
                'reviewed_at' => $report->reviewed_at,
            ],
        ]);
    }
}
