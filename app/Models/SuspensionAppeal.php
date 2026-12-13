<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuspensionAppeal extends Model
{
    protected $fillable = [
        'label_user_id',
        'suspension_reason',
        'appeal_message',
        'evidence_url',
        'status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * The label that submitted this appeal.
     */
    public function label(): BelongsTo
    {
        return $this->belongsTo(User::class, 'label_user_id');
    }

    /**
     * The administrator who reviewed this appeal.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
