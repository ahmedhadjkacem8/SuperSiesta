<?php

namespace App\Observers;

use App\Models\SeoMeta;
use App\Services\SeoRenderCache;

class SeoMetaObserver
{
    public function updating(SeoMeta $seoMeta): void
    {
        if ($seoMeta->isDirty('page_identifier')) {
            SeoRenderCache::forget((string) $seoMeta->getOriginal('page_identifier'));
        }
    }

    public function saved(SeoMeta $seoMeta): void
    {
        SeoRenderCache::forget((string) $seoMeta->page_identifier);
    }

    public function deleted(SeoMeta $seoMeta): void
    {
        SeoRenderCache::forget((string) $seoMeta->page_identifier);
    }
}
