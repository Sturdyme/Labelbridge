<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ArtistProfile;
use App\Models\LabelProfile;
use Illuminate\Http\Request;

class PublicProfileController extends Controller
{
    /**
     * View an artist's public profile.
     *
     * Artists can view other artists.
     * Approved labels can view artists.
     * Social handles are visible to the owner and to
     * subscribed artists and approved labels.
     */
    public function showArtist(Request $request, ArtistProfile $artistProfile)
    {
        $user = $request->user();

        // Only artists and labels can view artist profiles.
        if (!in_array($user->role, ['artist', 'label'], true)) {
            return response()->json([
                'message' => 'Only artists and approved labels can browse artist profiles.',
            ], 403);
        }

        // Labels must be approved.
        if (
            $user->role === 'label' &&
            $user->label_status !== 'approved'
        ) {
            return response()->json([
                'message' => 'Your label must be approved to browse artist profiles.',
            ], 403);
        }

        // Confirm the artist profile belongs to an artist account.
        if (!$artistProfile->user || $artistProfile->user->role !== 'artist') {
            return response()->json([
                'message' => 'Artist profile not found.',
            ], 404);
        }

        $isOwner = (int) $user->id === (int) $artistProfile->user_id;

        // Check whether the artist's annual social visibility subscription
        // is still active.
        $socialVisibilityActive =
            $artistProfile->social_visibility_expires_at !== null &&
            $artistProfile->social_visibility_expires_at->isFuture();

        // The owner can always see their own handles.
        // Other artists and approved labels need an active subscription.
        $canViewSocialHandles = $isOwner || (
            $socialVisibilityActive &&
            in_array($user->role, ['artist', 'label'], true) &&
            (
                $user->role !== 'label' ||
                $user->label_status === 'approved'
            )
        );

        // Only published music is visible on public profiles.
        // Do not expose private audio storage paths.
        $tracks = $artistProfile->tracks()
            ->where('status', 'published')
            ->withCount(['likes', 'plays'])
            ->withExists([
                'likes as is_liked_by_me' => function ($query) use ($user) {
                    $query->where('user_id', $user->id);
                },
            ])
            ->latest('published_at')
            ->get([
                'id',
                'artist_profile_id',
                'title',
                'description',
                'genre',
                'cover_art_path',
                'status',
                'published_at',
            ]);

        return response()->json([
            'profile' => [
                'id' => $artistProfile->id,
                'stage_name' => $artistProfile->stage_name,
                'bio' => $artistProfile->bio,
                'state' => $artistProfile->state,
                'profile_photo' => $artistProfile->profile_photo,
                'creative_roles' => $artistProfile->creative_roles,

                'social_handles' => $canViewSocialHandles
                    ? $artistProfile->social_handles
                    : null,

                'social_visibility_active' => $socialVisibilityActive,
            ],

            'tracks' => $tracks,

            'is_owner' => $isOwner,
        ]);
    }

    /**
     * View a label's public profile.
     *
     * Only artists can browse label profiles.
     * Private office information is never returned.
     */
    public function showLabel(Request $request, LabelProfile $labelProfile)
    {
        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artist accounts can browse label profiles.',
            ], 403);
        }

        $labelUser = $labelProfile->user;

        // Do not expose rejected, pending, or suspended labels.
        if (
            !$labelUser ||
            $labelUser->role !== 'label' ||
            $labelUser->label_status !== 'approved' ||
            $labelUser->account_status === 'suspended'
        ) {
            return response()->json([
                'message' => 'Label profile not found.',
            ], 404);
        }

        $isCertified =
            $labelProfile->certification_status === 'active' &&
            $labelProfile->certification_expires_at !== null &&
            $labelProfile->certification_expires_at->isFuture();

        return response()->json([
            'profile' => [
                'id' => $labelProfile->id,
                'label_name' => $labelProfile->label_name,
                'bio' => $labelProfile->bio,
                'logo' => $labelProfile->logo,
                'preferred_genres' => $labelProfile->preferred_genres,
                'artist_requirements' => $labelProfile->artist_requirements,
                'is_certified' => $isCertified,
            ],
        ]);
    }
}
