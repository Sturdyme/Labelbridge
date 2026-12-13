<?php

namespace Tests\Feature;

use App\Models\ArtistProfile;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArtistSocialVisibilityControllerTest extends TestCase
{
    public function test_artist_can_load_social_visibility_status(): void
    {
        $user = new User(['role' => 'artist']);
        $user->email_verified_at = now();
        $user->setRelation('artistProfile', new ArtistProfile([
            'social_handles' => ['instagram' => '@testartist'],
            'social_visibility_expires_at' => null,
        ]));

        Sanctum::actingAs($user);

        $this->getJson('/api/artist/social-visibility/status')
            ->assertOk()
            ->assertJsonPath('subscription.is_active', false)
            ->assertJsonPath('subscription.status', 'not_subscribed');
    }
}
