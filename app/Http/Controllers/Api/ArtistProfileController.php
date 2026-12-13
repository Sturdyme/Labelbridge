<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ArtistProfileController extends Controller
{
    /**
     * Return the authenticated artist's private profile.
     *
     * This endpoint is for the profile owner only.
     * It is separate from the public artist profile endpoint.
     */
    public function show(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artist accounts can access this profile.',
            ], 403);
        }

        $profile = $user->artistProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Artist profile not found.',
            ], 404);
        }

        return response()->json([
            'profile' => $profile,
        ]);
    }

    /**
     * Create or update the authenticated artist's profile.
     */
    public function save(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'artist') {
            return response()->json([
                'message' => 'Only artist accounts can create or update artist profiles.',
            ], 403);
        }

        /*
         * FormData sends arrays as strings when JSON.stringify()
         * is used on the frontend. Decode them before validation.
         */
        foreach (['creative_roles', 'social_handles'] as $field) {
            if (is_string($request->input($field))) {
                $decoded = json_decode($request->input($field), true);

                if (json_last_error() === JSON_ERROR_NONE) {
                    $request->merge([
                        $field => $decoded,
                    ]);
                }
            }
        }

        $validated = $request->validate([
            'stage_name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('artist_profiles', 'stage_name')
                    ->ignore($user->artistProfile?->id),
            ],

            'bio' => ['nullable', 'string', 'max:5000'],

            'state' => ['nullable', 'string', 'max:100'],

            'profile_photo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'creative_roles' => ['nullable', 'array', 'max:10'],
            'creative_roles.*' => ['string', 'max:100'],

            'social_handles' => ['nullable', 'array'],

            'social_handles.instagram' => ['nullable', 'string', 'max:255'],
            'social_handles.tiktok' => ['nullable', 'string', 'max:255'],
            'social_handles.x' => ['nullable', 'string', 'max:255'],
            'social_handles.facebook' => ['nullable', 'string', 'max:255'],
            'social_handles.youtube' => ['nullable', 'string', 'max:255'],
            'social_handles.spotify' => ['nullable', 'string', 'max:255'],
        ]);

        $profile = $user->artistProfile;

        /*
         * Store a newly uploaded profile photo.
         * Keep the existing photo if no new file was uploaded.
         */
        if ($request->hasFile('profile_photo')) {
            $newPhotoPath = $request->file('profile_photo')
                ->store('artist-profiles', 'public');

            if (
                $profile &&
                $profile->profile_photo &&
                ! filter_var($profile->profile_photo, FILTER_VALIDATE_URL)
            ) {
                Storage::disk('public')->delete($profile->profile_photo);
            }

            $validated['profile_photo'] = $newPhotoPath;
        } else {
            unset($validated['profile_photo']);
        }

        /*
         * Preserve existing social handles if the field
         * was not submitted at all.
         */
        if (! $request->exists('social_handles')) {
            unset($validated['social_handles']);
        }

        $profile = $user->artistProfile()->updateOrCreate(
            ['user_id' => $user->id],
            $validated
        );

        return response()->json([
            'message' => 'Artist profile saved successfully.',
            'profile' => $profile->fresh(),
        ]);
    }
}
