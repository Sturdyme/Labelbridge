<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Track extends Model
{
    protected $fillable = [
        'artist_profile_id',
        'title',
        'description',
        'genre',
        'audio_path',
        'audio_format',
        'cover_art_path',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime'
        ];
            
        
    }

    public function artistProfile(): BelongsTo
    {
        return $this->belongsTo(ArtistProfile::class);
    }

    public function likes(): HasMany
    {
        return $this->hasMany(TrackLike::class);
    }

    public function plays(): HasMany
    {
        return $this->hasMany(TrackPlay::class);
    }
}
