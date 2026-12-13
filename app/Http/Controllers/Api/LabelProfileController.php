<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LabelProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'Only label accounts can access this profile.',
            ], 403);
        }

        $profile = $user->labelProfile;

        if (! $profile) {
            return response()->json([
                'message' => 'Label profile not found.',
            ], 404);
        }

        return response()->json([
            'profile' => $profile,
        ]);
    }

    public function save(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'label') {
            return response()->json([
                'message' => 'Only label accounts can create or update a label profile.',
            ], 403);
        }

        $profile = $user->labelProfile;

        $validated = $request->validate([
            'label_name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('label_profiles', 'label_name')
                    ->ignore($profile?->id),
            ],

            'bio' => ['nullable', 'string', 'max:5000'],

            'logo' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],

            'preferred_genres' => ['nullable', 'array', 'max:20'],
            'preferred_genres.*' => ['string', 'max:100'],

            'artist_requirements' => ['nullable', 'string', 'max:5000'],

            'office_address' => ['required', 'string', 'max:225'],
            'office_city' => ['required', 'string', 'max:100'],
            'office_state' => ['required', 'string', 'max:100'],
            'office_country' => ['required', 'string', 'max:100'],

            'remove_logo' => ['nullable', 'boolean'],
        ]);

        // Remove control fields from the data that will be saved.
        unset($validated['remove_logo']);

        // Create the profile first if this is the label's first save.
        if (! $profile) {
            $profile = $user->labelProfile()->create([
                'label_name' => $validated['label_name'],
                'bio' => $validated['bio'] ?? null,
                'preferred_genres' => $validated['preferred_genres'] ?? [],
                'artist_requirements' => $validated['artist_requirements'] ?? null,
                'office_address' => $validated['office_address'],
                'office_city' => $validated['office_city'],
                'office_state' => $validated['office_state'],
                'office_country' => $validated['office_country'],
            ]);
        }

        // If a new logo was uploaded, store it and save its path.
        if ($request->hasFile('logo')) {
            $oldLogo = $profile->logo;

            $logoPath = $request->file('logo')
                ->store('label-logos', 'public');

            $validated['logo'] = $logoPath;

            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
        } elseif ($request->boolean('remove_logo')) {
            // Remove the existing logo only when explicitly requested.
            if ($profile->logo) {
                Storage::disk('public')->delete($profile->logo);
            }

            $validated['logo'] = null;
        }

        // Save the updated profile, including the new logo path.
        $profile->fill($validated);
        $profile->save();

        return response()->json([
            'message' => 'Label profile saved successfully.',
            'profile' => $profile->fresh(),
        ]);
    }
}
