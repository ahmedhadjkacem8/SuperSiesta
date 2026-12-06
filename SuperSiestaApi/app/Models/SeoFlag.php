<?php

namespace App\Models;

use App\Services\HomeSeoContent;
use Illuminate\Database\Eloquent\Model;

class SeoFlag extends Model
{
    public $timestamps = false;

    protected $fillable = ['page_key', 'key', 'value', 'updated_by', 'updated_at'];

    protected $casts = [
        'value' => 'boolean',
        'updated_at' => 'datetime',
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
