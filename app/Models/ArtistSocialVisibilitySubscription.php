<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArtistSocialVisibilitySubscription extends Model
{
    protected $fillable = [
        'artist_profile_id',
        'reference',
        'amount_kobo',
        'duration_months',
        'status',
        'provider_transaction_id',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_kobo' => 'integer',
            'duration_months' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function artistProfile(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class);
    }
}
