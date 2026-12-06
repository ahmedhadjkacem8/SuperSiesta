<?php

namespace App\Observers;

use App\Models\Gamme;
use App\Services\SlugRedirectService;

class GammeObserver
{
    public function __construct(protected SlugRedirectService $slugRedirects) {}

    public function updated(Gamme $gamme): void
    {
        $oldSlug = (string) $gamme->getRawOriginal('slug');
        if ($oldSlug !== '' && $oldSlug !== (string) $gamme->slug) {
            $this->slugRedirects->renameSeoMetaIdentifier('gamme', $oldSlug, (string) $gamme->slug);
            $this->slugRedirects->remember('gamme', (string) $gamme->id, $oldSlug, (string) $gamme->slug);
        }
    }
}
