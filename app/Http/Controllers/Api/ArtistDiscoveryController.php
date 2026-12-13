<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use Illuminate\Http\Request;

class ArtistDiscoveryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        // Only artists and approved labels can discover artists.
        if (!in_array($user->role, ['artist', 'label'], true)) {
            return response()->json([
                'message' => 'Only artists and approved labels can discover artists.',
            ], 403);
        }

        if (
            $user->role === 'label' &&
            $user->label_status !== 'approved'
        ) {
            return response()->json([
                'message' => 'Your label must be approved to discover artists.',
            ], 403);
        }

        $artists = ArtistProfile::query()
            ->whereHas('user', function ($query) {
                $query->where('role', 'artist');
            })
            ->with('user:id,role')
            ->latest()
            ->get()
            ->map(function ($artist) {
                return [
                    'id' => $artist->id,
                    'stage_name' => $artist->stage_name,
                    'bio' => $artist->bio,
                    'state' => $artist->state,
                    'profile_photo' => $artist->profile_photo,
                    'creative_roles' => $artist->creative_roles,

                    // Social handles are deliberately excluded.
                    'social_visibility_active' =>
                        $artist->social_visibility_expires_at !== null &&
                        $artist->social_visibility_expires_at->isFuture(),
                ];
            })
            ->values();

        return response()->json([
            'message' => 'Artists retrieved successfully.',
            'artists' => $artists,
        ]);
    }
}
