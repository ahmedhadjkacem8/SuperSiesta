<?php

namespace App\Observers;

use App\Models\Categorie;
use App\Services\SlugRedirectService;
use App\Services\SeoJsonLdGenerator;
use App\Services\SeoRenderCache;
use App\Support\Slug;

/**
 * CategorieObserver
 *
 * Fires on every CRUD event for App\Models\Categorie and keeps the associated
 * SeoMeta record (JSON-LD + meta fields) perfectly in sync.
 *
 * Schema.org type used: CollectionPage
 * page_identifier pattern: "categorie_{slug-of-label}"
 */
class CategorieObserver
{
    public function __construct(
        protected SeoJsonLdGenerator $generator,
        protected SlugRedirectService $slugRedirects
    ) {}

    public function created(Categorie $categorie): void
    {
        $this->invalidateCache($categorie);
        $this->sync($categorie);
    }

    public function updated(Categorie $categorie): void
    {
        $oldSlug = (string) ($categorie->getRawOriginal('slug')
            ?: Slug::legacy((string) $categorie->getRawOriginal('label')));
        $newSlug = (string) ($categorie->slug ?: Slug::make((string) $categorie->label));
        if ($oldSlug !== '' && $oldSlug !== $newSlug) {
            $this->slugRedirects->renameSeoMetaIdentifier('category', $oldSlug, $newSlug);
            $this->slugRedirects->remember('category', (string) $categorie->id, $oldSlug, $newSlug);
            SeoRenderCache::forget(
                'categorie_' . $oldSlug,
                'categorie_' . Slug::normalizeExisting(
                    $oldSlug,
                    (string) $categorie->getRawOriginal('label')
                )
            );
        }

        $this->invalidateCache($categorie);
        $this->sync($categorie);
    }

    public function deleted(Categorie $categorie): void
    {
        $this->invalidateCache($categorie);
        $this->generator->delete($this->pageId($categorie));
    }

    protected function sync(Categorie $categorie): void
    {
        $this->generator->sync(
            entity:    $categorie,
            schemaType: 'CollectionPage',
            pageId:    $this->pageId($categorie),
            pageLabel: "Catégorie : {$categorie->label}",
        );
    }

    protected function pageId(Categorie $categorie): string
    {
        // Build a stable slug from the label
        $slug = $categorie->slug ?: Slug::make($categorie->label ?? (string) $categorie->id);
        return "categorie_{$slug}";
    }

    protected function invalidateCache(Categorie $categorie): void
    {
        $slug = Slug::normalizeExisting(
            (string) ($categorie->slug ?: Slug::make($categorie->label ?? (string) $categorie->id)),
            (string) ($categorie->label ?: $categorie->id)
        );
        SeoRenderCache::forget($this->pageId($categorie), 'categorie_' . $slug);
    }
}
