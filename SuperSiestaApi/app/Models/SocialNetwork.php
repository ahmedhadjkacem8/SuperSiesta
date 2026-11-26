<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialNetwork extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'url',
        'icon_id',
        'is_active',
        'show_in_header',
        'footer_block_title',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'show_in_header' => 'boolean',
    ];

    public function icon(): BelongsTo
    {
        return $this->belongsTo(Icon::class);
    }
}
