<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'email',
    'password',
   
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_at' => 'datetime',
        ];
    }

    public function artistProfile(): HasOne
    {
        return $this->hasOne(ArtistProfile::class);
    }

    public function labelProfile(): HasOne
    {
        return $this->hasOne(LabelProfile::class);
    }

    public function submittedLabelReports(): HasMany
    {
        return $this->hasMany(LabelReport::class, 'reporter_id');

    }

    // Report submitted against  this label
    public function receivedLabelReports(): HasMany
    {
        return $this->hasMany(LabelReport::class, 'label_user_id');
    }

    public function suspensionAppeals(): HasMany
    {
        return $this->hasMany(SuspensionAppeal::class, 'label_user_id');
    }

    // suspension appeals reviews by this administrator
    public function reviewedSuspensionAppeals(): HasMany
    {
        return $this->hasMany(SuspensionAppeal::class, 'reviewed_by');
    }

    public function trackLikes(): HasMany
    {
        return $this->hasMany(TrackLike::class);
    }

    public function trackPlays(): HasMany
    {
        return $this->hasMany(TrackPlay::class);
    }


}
