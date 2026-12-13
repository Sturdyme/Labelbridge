<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Track;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TrackDiscoveryController extends Controller
{
    public function previews(): JsonResponse
    {
       $tracks = Track::query()
    ->where('status', 'published')
    ->whereHas('artistProfile', function ($query) {
        $query->whereHas('user', function ($userQuery) {
            $userQuery->where('account_status', '!=', 'suspended');
        });
    })
    ->with('artistProfile')
    ->withCount(['likes', 'plays'])
    ->orderByDesc('published_at')
    ->limit(6)
    ->get()
            ->map(fn ($track): array => [
                'id' => $track->id,
                'title' => $track->title,
                'genre' => $track->genre,
                'likes_count' => $track->likes_count,
                'plays_count' => $track->plays_count,
                'cover_art_url' => $track->cover_art_path
                    ? Storage::disk('public')->url($track->cover_art_path)
                    : null,
                'artist' => [
                    'name' => $track->artistProfile->stage_name,
                ],
            ]);

        return response()->json([
            'tracks' => $tracks,
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'label' && $user->label_status !== 'approved') {
            return response()->json([
                'message' => 'Your label must be approved to discover music.',
            ], 403);
        }

        if (! in_array($user->role, ['artist', 'label'], true)) {
            return response()->json([
                'message' => 'Only artists and approved labels can discover music.',
            ], 403);
        }

        // Return published songs belonging to other artists only.
        $tracks = Track::query()
    ->where('status', 'published')
    ->whereHas('artistProfile', function ($query) use ($user) {
        $query->where('user_id', '!=', $user->id)
            ->whereHas('user', function ($userQuery) {
    $userQuery->where('account_status', '!=', 'suspended');
            });
    })
    ->with('artistProfile')
    ->orderByDesc('published_at')
    ->withCount(['likes', 'plays'])
->withExists([
    'likes as is_liked_by_me' => function ($query) use ($user) {
        $query->where('user_id', $user->id);
    },
])
    ->paginate(15);

        // Explicitly select public fields so private storage paths
        // and unrelated database fields are never exposed

        $tracks->getCollection()->transform(function ($track) use ($user) {
            $artist = $track->artistProfile;
            /** @var FilesystemAdapter $publicStorage */
            $publicStorage = Storage::disk('public');

            $result = [
                'id' => $track->id,
                'title' => $track->title,
                'description' => $track->description,
                'genre' => $track->genre,
                'likes_count' => $track->likes_count,
                'plays_count' => $track->plays_count,
                'is_liked_by_me' => (bool) $track->is_liked_by_me,
                'audio_format' => $track->audio_format,
                'cover_art_path' => $track->cover_art_path ? $publicStorage->url($track->cover_art_path) : null,
                'published_at' => $track->published_at,
                'stream_endpoint' => "/api/tracks/{$track->id}/stream",
                'artist' => [
                    'id' => $artist->id,
                    'stage_name' => $artist->stage_name,
                    'bio' => $artist->bio,
                    'state' => $artist->state,
                    'profile_photo' => $artist->profile_photo,
                    'creative_roles' => $artist->creative_roles,
                ],
            ];

            // Reveal social handles only to artist viewers when the
            // artist's paid visibolity subscription is active.

            $socialVisibilityActive =
    $user->role === 'artist'
    && $artist->user_id !== $user->id
    && $artist->social_visibility_expires_at !== null
    && $artist->social_visibility_expires_at->isFuture();

            if ($socialVisibilityActive) {
                $result['artist']['social_handles'] = $artist->social_handles;
            }

            return $result;
        });

        return response()->json([
            'message' => 'Music discovery loaded successfully.',
            'tracks' => $tracks,
        ]);
    }
}
