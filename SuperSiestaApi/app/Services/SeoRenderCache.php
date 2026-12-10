<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class SeoRenderCache
{
    public static function version(): int
    {
        return (int) Cache::get('seo_render:version', 1);
    }

    public static function bump(): void
    {
        Cache::forever('seo_render:version', self::version() + 1);
    }

    public static function forget(string ...$identifiers): void
    {
        foreach (array_unique($identifiers) as $identifier) {
            if ($identifier !== '') {
                Cache::forget('seo_render:' . $identifier);
            }
        }

        self::bump();
    }

    public static function forgetHome(): void
    {
        Cache::forget('seo_render:home');
        HomeSeoContent::invalidateCache();
        self::bump();
    }
}
