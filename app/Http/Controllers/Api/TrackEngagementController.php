<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Track;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrackEngagementController extends Controller
{
    public function toggleLike(Request $request, Track $track): JsonResponse
    {
        $user = $request->user();

        //Only artists and labels can like tracks.
        if (!in_array($user->role, ['artist', 'label'], true)) {
            return response()->json([
                'message' => 'Only artists and labels can like tracks.',
            ], 403);
        }

        // Label must be approved.
        if (
            $user->role === 'label' &&
            $user->label_status !== 'approved'
        ) {
            return response()->json([
                'message' => 'Your label must be approved to like tracks.'
            ], 403);
        }

        // Only published tracks can be liked.
        if ($track->status !== 'published') {
            return response()->json([
                'message' => 'Track not found.',
            ], 404);
        }

        $result = DB::transaction(function () use ($track, $user) {
            $lockedTrack = Track::query()
            ->lockForUpdate()
            ->findOrFail($track->id);

            if ($lockedTrack->status !== 'published') {
    abort(404, 'Track not found.');
}

            $existingLike = $lockedTrack->likes()
            ->where('user_id', $user->id)
            ->first();

            if($existingLike) {
                $lockedTrack->likes()
                    ->where('user_id', $user->id)
                    ->delete();

                $isliked = false;
            } else {
                $lockedTrack->likes()->create([
                    'user_id' => $user->id,
                ]);

                $isliked = true;
            }
            
            return [
                'is_liked_by_me' => $isliked,
                'likes_count' => $lockedTrack->likes()->count(),
            ];
        });

        return response()->json([
            'message' => $result['is_liked_by_me']
            ? 'Track liked successfully.'
            : 'Track unliked successfully.',
            'is_liked_by_me' => $result['is_liked_by_me'],
            'likes_count' => $result['likes_count'],
        ]);
    }

    //Record a qualifying play

    public function recordPlay(Request $request, Track $track): JsonResponse
    {
        $user = $request->user();

        //Onlt artists and labels can genrated plays
        if(!in_array($user->role, ['artist', 'label'], true)) {
            return response()->json([
                'message' => 'Only artists and labels can listen to tracks.',
            ], 403);
        }

        //Labels must be approved
        if (
            $user->role === 'label' && 
            $user->label_status !== 'approved'
        ) {
            return response()->json([
                'message' => 'Your label must be approved to listen to tracks.',
            ], 403);
        }

        $validated = $request->validate([
            'listened_seconds' => [
                'required',
                'numeric',
                'min:0',
                'max:86400'
            ],
            'duration_seconds' => [
                'required',
                'numeric',
                'gt:0',
                'max:86400',
            ],
        ]);

        $duration = (float) $validated['duration_seconds'];
        $listened = (float) $validated['listened_seconds'];

        //Tracks shorter than 30 seconds require 50% listening time.
        //Longer tracks require at least 30 seconds.
        $requiredListeningTime = $duration < 30
        ? $duration * 0.5
        : 30;

        if ($listened < $requiredListeningTime) {
            return response()->json([
                'message' => 'The minimum listening time has not been reached.',
                'required_listening_seconds' => $requiredListeningTime,
            ], 422);
        }

        $result = DB::transaction(function () use ($track, $user) {
            //Lock the track row so simultaneous requests for the same track cannot bypass the 12-hour restriction.
            $lockedTrack = Track::query()
            ->with('artistProfile')
            ->lockForUpdate()
            ->FindOrFail($track->id);

            //Only published tracks can generate plays.
            if ($lockedTrack->status !== 'published') {
                return [
                    'status' => 'unavailable',
                ];
        
            }

            // Never count an artist listening to their own music
            $isOwner = (int) $lockedTrack->artistProfile->user_id === (int) $user->id;

            if ($isOwner) {
                return [
                    'status' => 'owner',
                ];
            }

            // Check whether this user already generated a play for this track within the previous 12 hours.
            $cutoff = now()->subHours(12);

            $alreadyPlayed = $lockedTrack->plays()
            ->where('user_id', $user->id)
            ->where('played_at', '>=', $cutoff)
            ->exists();

            if ($alreadyPlayed) {
                return [
                    'status' => 'duplicate',
                ];
            }

            // Always use the server's timestamp.
            $lockedTrack->plays()->create([
                'user_id' => $user->id,
                'played_at' => now(),
            ]);

            return [
                'status' => 'counted',
            ];
        });
        
        if ($result['status'] === 'unavailable') {
            return response()->json([
                'message' => 'Track not found.',
            ], 404);
        }

        if ($result['status'] === 'owner') {
            return response()->json([
                'message' => 'Plays by the track owner are not counted.',
                'counted' => false,
            ]);
        }

        if ($result['status'] === 'duplicate') {
            return response()->json([
                'message' => 'You have already generated a play for this track within the last 12 hours.',
                'counted' => false
            ]);
        }

        return response()->json([
            'message' => 'Track play recorded successfully.',
            'counted' => true,
        ]);
    }
}
