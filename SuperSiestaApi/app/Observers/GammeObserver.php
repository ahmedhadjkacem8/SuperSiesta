<?php

namespace App\Observers;

use App\Models\Gamme;
use App\Services\SeoRenderCache;
use App\Services\SlugRedirectService;
use App\Support\Slug;

class GammeObserver
{
    public function __construct(protected SlugRedirectService $slugRedirects) {}

    public function updated(Gamme $gamme): void
    {
        $oldSlug = (string) $gamme->getRawOriginal('slug');
        SeoRenderCache::forget(
            'gamme_' . Slug::normalizeExisting($oldSlug, (string) $gamme->name),
            'gamme_' . Slug::normalizeExisting((string) $gamme->slug, (string) $gamme->name)
        );
        if ($oldSlug !== '' && $oldSlug !== (string) $gamme->slug) {
            $this->slugRedirects->renameSeoMetaIdentifier('gamme', $oldSlug, (string) $gamme->slug);
            $this->slugRedirects->remember('gamme', (string) $gamme->id, $oldSlug, (string) $gamme->slug);
        }
    }
}
