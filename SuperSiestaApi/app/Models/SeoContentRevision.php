<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeoContentRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'page_key',
        'subject_type',
        'subject_id',
        'action',
        'batch_id',
        'old_value',
        'new_value',
        'user_id',
        'created_at',
    ];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
