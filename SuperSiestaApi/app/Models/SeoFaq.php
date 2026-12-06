<?php

namespace App\Models;

use App\Services\HomeSeoContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SeoFaq extends Model
{
    protected $fillable = [
        'page_key',
        'faq_key',
        'position',
        'question',
        'answer',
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
        static::creating(static function (SeoFaq $faq): void {
            if (!$faq->faq_key) {
                $faq->faq_key = 'custom-' . Str::uuid();
            }
        });
        static::saved(static function (): void {
            HomeSeoContent::invalidateCache();
        });
        static::deleted(static function (): void {
            HomeSeoContent::invalidateCache();
        });
    }
}
