<?php

namespace App\Models;

use App\Services\HomeSeoContent;
use Illuminate\Database\Eloquent\Model;

class SeoBlock extends Model
{
    protected $fillable = [
        'page_key',
        'block_key',
        'position',
        'title',
        'body',
        'cta_label',
        'cta_url',
        'enabled',
        'requires_variables',
        'draft',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'requires_variables' => 'array',
        'draft' => 'array',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            HomeSeoContent::invalidateCache();
        });
        static::deleted(static function (): void {
            HomeSeoContent::invalidateCache();
        });
    }
}
