<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\SeoRenderCache;
use App\Services\SeoJsonLdGenerator;
use App\Services\SlugRedirectService;
use App\Support\Slug;

/**
 * ProductObserver
 *
 * Fires on every CRUD event for App\Models\Product and keeps the associated
 * SeoMeta record (JSON-LD + meta fields) perfectly in sync.
 *
 * Schema.org type used: Product
 * page_identifier pattern: "product_{slug}"
 */
class ProductObserver
{
    public function __construct(
        protected SeoJsonLdGenerator $generator,
        protected SlugRedirectService $slugRedirects
    ) {}

    // ── Write events ──────────────────────────────────────────────────────

    public function created(Product $product): void
    {
        $this->invalidateCache($product);
        $this->sync($product);
    }

    public function updated(Product $product): void
    {
        $oldSlug = (string) $product->getRawOriginal('slug');
        if ($oldSlug !== '' && $oldSlug !== (string) $product->slug) {
            $this->slugRedirects->renameSeoMetaIdentifier('product', $oldSlug, (string) $product->slug);
            $this->slugRedirects->remember('product', (string) $product->id, $oldSlug, (string) $product->slug);
            SeoRenderCache::forget(
                'product_' . $oldSlug,
                'product_' . Slug::normalizeExisting($oldSlug, (string) $product->name)
            );
        }

        // Reload sizes in case they changed
        $product->load('sizes');
        $this->invalidateCache($product);
        $this->sync($product);
    }

    // ── Delete event ──────────────────────────────────────────────────────

    public function deleted(Product $product): void
    {
        $this->invalidateCache($product);
        $this->generator->delete($this->pageId($product));
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    protected function sync(Product $product): void
    {
        // Ensure sizes are available for price extraction
        if (!$product->relationLoaded('sizes')) {
            $product->load('sizes');
        }

        $this->generator->sync(
            entity:    $product,
            schemaType: 'Product',
            pageId:    $this->pageId($product),
            pageLabel: "Produit : {$product->name}",
        );
    }

    protected function pageId(Product $product): string
    {
        return 'product_' . ($product->slug ?: $product->id);
    }

    protected function invalidateCache(Product $product): void
    {
        $storedSlug = (string) $product->slug;
        $normalizedSlug = Slug::normalizeExisting($storedSlug, (string) $product->name);
        SeoRenderCache::forget(
            $this->pageId($product),
            'product_' . $normalizedSlug
        );
    }
}
