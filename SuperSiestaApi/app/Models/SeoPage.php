<?php

namespace App\Models;

use App\Services\HomeSeoContent;
use Illuminate\Database\Eloquent\Model;

class SeoPage extends Model
{
    protected $fillable = [
        'page_key',
        'meta_title',
        'meta_description',
        'faq_title',
        'medico_product_slug',
        'draft',
        'version',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'draft' => 'array',
        'version' => 'integer',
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
