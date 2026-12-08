<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class SeoRenderCache
{
    public static function forget(string ...$identifiers): void
    {
        foreach (array_unique($identifiers) as $identifier) {
            if ($identifier !== '') {
                Cache::forget('seo_render:' . $identifier);
            }
        }
    }

    public static function forgetHome(): void
    {
        Cache::forget('seo_render:home');
        HomeSeoContent::invalidateCache();
    }
}
