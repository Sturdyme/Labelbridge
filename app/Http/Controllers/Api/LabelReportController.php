<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LabelProfile;
use App\Models\LabelReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LabelReportController extends Controller
{
    public function store(Request $request, LabelProfile $labelProfile): JsonResponse
    {
        $artist = $request->user();

        // Only artists cab report labels.
        if ($artist->role !== 'artist') {
            return response()->json([
                'message' => 'Only artist accounts can report labels.',
            ], 403);
        }

        $label = $labelProfile->user;

        if (! $label || $label->role !== 'label') {
            return response()->json([
                'message' => 'The requested label could not be found.',
            ], 404);
        }

        // Artist cannot report their own label account.
        if ($artist->id === $label->id) {
            return response()->json([
                'message' => 'You cannot report your own account.',
            ], 422);
        }

        // Do not allow reports against accounts already suspended.
        if ($label->account_status === 'suspended') {
            return response()->json([
                'message' => 'This label account is already suspended.',
            ], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'in:impersonation,false_identity,fraudulent_representation,misleading_information,other'],
            'description' => ['required', 'string', 'min:20', 'max:3000'],
            'evidence_url' => ['nullable', 'url', 'max:2048'],
        ]);

        // Prevent suplicate active reports from the same artist.
        $existingReport = LabelReport::where('reporter_id', $artist->id)->where('label_user_id', $label->id)
            ->whereIn('status', ['pending', 'reviewing'])
            ->exists();

        if ($existingReport) {
            return response()->json([
                'message' => 'You already have an active report against this label.',
            ], 409);
        }

        $report = LabelReport::create([
            'reporter_id' => $artist->id,
            'label_user_id' => $label->id,
            'reason' => $validated['reason'],
            'description' => $validated['description'],
            'evidence_url' => $validated['evidence_url'] ?? null,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Your report has been submitted successfully. Our team will review it and take appropriate action.',
            'report' => [
                'id' => $report->id,
                'reason' => $report->reason,
                'description' => $report->description,
                'evidence_url' => $report->evidence_url,
                'status' => $report->status,
                'created_at' => $report->created_at,
            ],
        ], 201);
    }

    public function myReports(Request $request): JsonResponse
    {
        if ($request->user()->role !== 'artist') {
            return response()->json([
                'message' => 'Only artists can access this resource.',
            ], 403);
        }

        $reports = LabelReport::with([
            'label.labelProfile:id,user_id,label_name,logo',
        ])
            ->where('reporter_id', $request->user()->id)
            ->latest()
            ->paginate(15);

        return response()->json([
            'reports' => $reports,
        ]);
    }
}
