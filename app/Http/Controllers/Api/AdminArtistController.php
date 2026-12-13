<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminArtistController extends Controller
{
    /**
     * Display a paginated list of artists.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $search = trim($validated['search'] ?? '');

        $artists = User::query()
            ->where('role', 'artist')
            ->with([
                'artistProfile:id,user_id,stage_name,state,profile_photo,creative_roles',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('artistProfile', function ($profileQuery) use ($search) {
                            $profileQuery->where(
                                'stage_name',
                                'like',
                                "%{$search}%"
                            );
                        });
                });
            })
            ->latest()
            ->paginate($validated['per_page'] ?? 15);

        return response()->json($artists);
    }

    /**
     * Display the full details of a specific artist for administrators.
     */
    public function show(User $user): JsonResponse
    {
        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'This account is not an artist.',
            ], 404);
        }

        $user->load([
            'artistProfile',
            'artistProfile.tracks',
            'artistProfile.applications',
            'artistProfile.pointTransactions',
        ]);

        return response()->json([
            'artist' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'created_at' => $user->created_at,
                'profile' => $user->artistProfile,
            ],
        ]);
    }
}
