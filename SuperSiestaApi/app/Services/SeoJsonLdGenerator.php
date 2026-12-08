<?php

namespace App\Services;

use App\Models\Gamme;
use App\Models\SeoMeta;
use App\Support\Slug;
use Illuminate\Support\Facades\Storage;

/**
 * SeoJsonLdGenerator
 *
 * Central service that builds both the JSON-LD structured data block AND the
 * basic SEO meta fields (title, description, keywords, og_image) for a given
 * Schema.org type + entity.
 *
 * Called automatically by Laravel Observers. It fills missing SEO values while
 * preserving existing values that may have been edited manually.
 */
class SeoJsonLdGenerator
{
    /**
     * The public front-end base URL (used to build canonical / entity URLs).
     * Reads FRONTEND_URL env key, falls back to APP_URL.
     */
    protected string $frontUrl;

    /**
     * The API / storage base URL used to resolve asset paths.
     */
    protected string $storageUrl;

    public function __construct()
    {
        $this->frontUrl   = rtrim(env('FRONTEND_URL', config('app.url')), '/');
        $this->storageUrl = rtrim(config('app.url'), '/') . '/storage';
    }

    // ──────────────────────────────────────────────────────────────────────
    // Public entry points
    // ──────────────────────────────────────────────────────────────────────

    /**
     * Create or fill missing SeoMeta values for an entity and recalculate its score.
     *
     * @param  object  $entity       The Eloquent model instance.
     * @param  string  $schemaType   One of: Product, CollectionPage, LocalBusiness, Article, Organization, WebPage
     * @param  string  $pageId       Unique page_identifier for this SeoMeta row.
     * @param  string  $pageLabel    Human-readable label for the admin list.
     * @param  bool    $force        Retained for compatibility; existing values are never overwritten.
     */
    public function sync(object $entity, string $schemaType, string $pageId, string $pageLabel, bool $force = false): void
    {
        $meta = $this->generateMetaFields($entity, $schemaType);
        $ld   = $this->generateJsonLd($entity, $schemaType, $pageId);

        /** @var SeoMeta $seoMeta */
        $seoMeta = SeoMeta::firstOrNew(['page_identifier' => $pageId]);

        $isNew = !$seoMeta->exists;

        $seoMeta->page_identifier = $pageId;
        $seoMeta->page_label      = $pageLabel;
        $seoMeta->seoable_type    = get_class($entity);
        $seoMeta->seoable_id      = $entity->id;
        if ($isNew) {
            $seoMeta->is_active = true;
        }

        if ($seoMeta->json_ld_type === null) {
            $seoMeta->json_ld_type = $schemaType;
        }
        if ($seoMeta->json_ld_data === null) {
            $seoMeta->json_ld_data = $ld;
        }

        // Existing non-null values may have been edited manually; only fill missing fields.
        if ($seoMeta->meta_title === null) {
            $seoMeta->meta_title = $meta['meta_title'];
        }
        if ($seoMeta->meta_description === null) {
            $seoMeta->meta_description = $meta['meta_description'];
        }
        if ($seoMeta->meta_keywords === null) {
            $seoMeta->meta_keywords = $meta['meta_keywords'];
        }
        if ($seoMeta->og_image === null) {
            $seoMeta->og_image = $meta['og_image'];
        }
        if ($seoMeta->og_title === null) {
            $seoMeta->og_title = $seoMeta->meta_title;
        }
        if ($seoMeta->og_description === null) {
            $seoMeta->og_description = $seoMeta->meta_description;
        }
        if ($seoMeta->twitter_image === null) {
            $seoMeta->twitter_image = $seoMeta->og_image;
        }
        if ($seoMeta->twitter_title === null) {
            $seoMeta->twitter_title = $seoMeta->og_title;
        }
        if ($seoMeta->twitter_description === null) {
            $seoMeta->twitter_description = $seoMeta->og_description;
        }

        $seoMeta->save();

        // Recalculate score (also persists history + recommendations)
        $seoMeta->calculateScore();
    }

    /**
     * Delete the SeoMeta entry for a given page_identifier when the entity
     * is hard-deleted.  Soft-deletion is NOT performed — the row is removed
     * so that orphan records don't accumulate.
     */
    public function delete(string $pageId): void
    {
        SeoRenderCache::forget($pageId);
        SeoMeta::where('page_identifier', $pageId)->delete();
    }

    // ──────────────────────────────────────────────────────────────────────
    // JSON-LD builders
    // ──────────────────────────────────────────────────────────────────────

    /**
     * Dispatch to the correct builder based on schema type.
     */
    public function generateJsonLd(object $entity, string $schemaType, string $pageId): array
    {
        return match ($schemaType) {
            'Product'        => $this->buildProduct($entity, $pageId),
            'CollectionPage' => $this->buildCollectionPage($entity, $pageId),
            'LocalBusiness'  => $this->buildLocalBusiness($entity, $pageId),
            'Article'        => $this->buildArticle($entity, $pageId),
            'Organization'   => $this->buildOrganization($entity, $pageId),
            'WebPage'        => $this->buildWebPage($entity, $pageId),
            'FAQPage'        => $this->buildFaqPage($entity, $pageId),
            'ContactPage'    => $this->buildContactPage($entity, $pageId),
            default          => $this->buildWebPage($entity, $pageId),
        };
    }

    // ──────────────────────────────────────────────────────────────────────
    // Meta field generators (title, description, keywords, og_image)
    // ──────────────────────────────────────────────────────────────────────

    public function generateMetaFields(object $entity, string $schemaType): array
    {
        return match ($schemaType) {
            'Product'        => $this->metaProduct($entity),
            'CollectionPage' => $this->metaCollectionPage($entity),
            'LocalBusiness'  => $this->metaLocalBusiness($entity),
            'Article'        => $this->metaArticle($entity),
            'Organization'   => $this->metaOrganization($entity),
            'WebPage'        => $this->metaWebPage($entity),
            'FAQPage'        => $this->metaWebPage($entity),
            'ContactPage'    => $this->metaWebPage($entity),
            default          => $this->metaWebPage($entity),
        };
    }

    // ──────────────────────────────────────────────────────────────────────
    // Product (App\Models\Product)
    // ──────────────────────────────────────────────────────────────────────

    protected function buildProduct(object $p, string $pageId): array
    {
        $url       = "{$this->frontUrl}/produit/{$p->slug}";
        $imageUrl  = $this->resolveImageUrl($p->image ?? null);
        $sizes     = $p->relationLoaded('sizes') ? $p->sizes : (method_exists($p, 'sizes') ? $p->sizes()->get() : collect());

        $offers = $sizes->map(function ($size) use ($url) {
            $offer = [
                '@type'         => 'Offer',
                'url'           => $url,
                'priceCurrency' => 'TND',
                'price'         => (string) ($size->price ?? '0'),
                'availability'  => 'https://schema.org/InStock',
                'name'          => $size->label ?? null,
            ];
            if (!empty($size->original_price) && $size->original_price > $size->price) {
                $offer['priceValidUntil'] = now()->addYear()->toDateString();
            }
            return array_filter($offer);
        })->values()->toArray();

        $ld = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $p->name ?? '',
            'description' => $p->description ?? '',
            'url'         => $url,
            'sku'         => (string) $p->id,
        ];

        if ($imageUrl) {
            $ld['image'] = $imageUrl;
        }

        if (!empty($p->badge)) {
            $ld['award'] = $p->badge;
        }

        if (!empty($offers)) {
            $ld['offers'] = count($offers) === 1 ? $offers[0] : $offers;
        }

        if (!empty($p->grammage)) {
            $ld['weight'] = [
                '@type'    => 'QuantitativeValue',
                'value'    => $p->grammage,
                'unitCode' => 'GRM',
            ];
        }

        // Brand defaults to app name
        $ld['brand'] = [
            '@type' => 'Brand',
            'name'  => config('app.name', 'Super Siesta'),
        ];

        return $ld;
    }

    protected function metaProduct(object $p): array
    {
        $sizes       = $p->relationLoaded('sizes') ? $p->sizes : (method_exists($p, 'sizes') ? $p->sizes()->get() : collect());
        $lowestPrice = $sizes->min('price');
        $priceHint   = $lowestPrice ? " - À partir de " . number_format($lowestPrice, 0, ',', ' ') . " TND" : '';

        $title       = mb_substr(($p->name ?? '') . $priceHint . ' | Super Siesta', 0, 65);
        $description = mb_substr(($p->description ?? "Découvrez {$p->name} chez Super Siesta. Qualité premium, livraison rapide en Tunisie."), 0, 155);
        $keywords    = implode(', ', array_filter([
            $p->name ?? '',
            $p->categorie ?? '',
            $p->gamme ?? '',
            $p->fermete ?? '',
            'matelas',
            'Super Siesta',
            'Tunisie',
        ]));
        $image = $this->resolveImageUrl($p->image ?? null);

        return compact('title', 'description', 'keywords', 'image') + [
            'meta_title'       => $title,
            'meta_description' => $description,
            'meta_keywords'    => $keywords,
            'og_image'         => $image,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // CollectionPage for categories and gammes
    // ──────────────────────────────────────────────────────────────────────

    protected function buildCollectionPage(object $cat, string $pageId): array
    {
        $isGamme = $cat instanceof Gamme;
        $name = $isGamme ? ($cat->name ?? '') : ($cat->label ?? '');
        $slug = $cat->slug ?? Slug::make($name);
        $url = $isGamme
            ? "{$this->frontUrl}/gamme/{$slug}"
            : "{$this->frontUrl}/boutique?categorie={$slug}";

        return [
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            'name'        => $name . ' | Super Siesta',
            'description' => $cat->description ?? "Découvrez notre collection {$name}",
            'url'         => $url,
        ];
    }

    protected function metaCollectionPage(object $cat): array
    {
        $isGamme = $cat instanceof Gamme;
        $name = $isGamme ? ($cat->name ?? '') : ($cat->label ?? '');
        $imagePath = $isGamme ? ($cat->cover_image ?? null) : ($cat->image ?? null);
        $title       = mb_substr($name . ' — Collection Super Siesta', 0, 65);
        $description = mb_substr($cat->description ?? "Parcourez notre sélection de produits dans la catégorie {$name}. Qualité et confort garantis.", 0, 155);
        $keywords    = implode(', ', array_filter([$name, 'matelas', 'literie', 'Super Siesta', 'Tunisie']));
        $image       = $this->resolveImageUrl($imagePath);

        return [
            'meta_title'       => $title,
            'meta_description' => $description,
            'meta_keywords'    => $keywords,
            'og_image'         => $image,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // LocalBusiness (App\Models\Showroom)
    // ──────────────────────────────────────────────────────────────────────

    protected function buildLocalBusiness(object $sr, string $pageId): array
    {
        $imageUrl = $this->resolveImageUrl($sr->image_url ?? null);

        return ['@context' => 'https://schema.org'] + ShowroomStructuredData::build(
            $sr,
            "{$this->frontUrl}/showrooms",
            $imageUrl
        );
    }

    protected function metaLocalBusiness(object $sr): array
    {
        $name        = $sr->name ?? 'Super Siesta';
        $city        = $sr->city ?? '';
        $title       = mb_substr("Showroom {$name}" . ($city ? " — {$city}" : '') . ' | Super Siesta', 0, 65);
        $description = mb_substr("Visitez notre showroom {$name}" . ($city ? " à {$city}" : '') . '. Retrouvez nos matelas, sommiers et literie en exposition. Conseil personnalisé sur place.', 0, 155);
        $keywords    = implode(', ', array_filter([$name, $city, 'showroom', 'matelas', 'literie', 'Super Siesta']));
        $image       = $this->resolveImageUrl($sr->image_url ?? null);

        return [
            'meta_title'       => $title,
            'meta_description' => $description,
            'meta_keywords'    => $keywords,
            'og_image'         => $image,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Article (App\Models\BlogPost)
    // ──────────────────────────────────────────────────────────────────────

    protected function buildArticle(object $post, string $pageId): array
    {
        $url       = "{$this->frontUrl}/blog/{$post->slug}";
        $imageUrl  = $this->resolveImageUrl($post->image_url ?? null);
        $published = $post->published_at?->toIso8601String() ?? now()->toIso8601String();

        $ld = [
            '@context'         => 'https://schema.org',
            '@type'            => 'Article',
            'headline'         => $post->title ?? '',
            'description'      => $post->excerpt ?? mb_substr(strip_tags($post->content ?? ''), 0, 160),
            'url'              => $url,
            'datePublished'    => $published,
            'dateModified'     => $post->updated_at?->toIso8601String() ?? $published,
            'author'           => [
                '@type' => 'Organization',
                'name'  => 'Super Siesta',
            ],
            'publisher'        => [
                '@type' => 'Organization',
                'name'  => config('app.name', 'Super Siesta'),
                'logo'  => [
                    '@type' => 'ImageObject',
                    'url'   => "{$this->frontUrl}/logo.png",
                ],
            ],
        ];

        if ($imageUrl) {
            $ld['image'] = [
                '@type' => 'ImageObject',
                'url'   => $imageUrl,
            ];
        }

        if (!empty($post->tags) && is_array($post->tags)) {
            $ld['keywords'] = implode(', ', $post->tags);
        }

        return $ld;
    }

    protected function metaArticle(object $post): array
    {
        $title       = mb_substr(($post->title ?? '') . ' | Blog Super Siesta', 0, 65);
        $description = mb_substr($post->excerpt ?? mb_substr(strip_tags($post->content ?? ''), 0, 155), 0, 155);
        $keywords    = is_array($post->tags) ? implode(', ', $post->tags) : ($post->tags ?? '');
        $image       = $this->resolveImageUrl($post->image_url ?? null);

        return [
            'meta_title'       => $title,
            'meta_description' => $description,
            'meta_keywords'    => $keywords,
            'og_image'         => $image,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Organization (generic / global fallback)
    // ──────────────────────────────────────────────────────────────────────

    protected function buildOrganization(object $entity, string $pageId): array
    {
        return [
            '@context'   => 'https://schema.org',
            '@type'      => 'Organization',
            'name'       => config('app.name', 'Super Siesta'),
            'url'        => $this->frontUrl,
            'logo'       => "{$this->frontUrl}/logo.png",
            'sameAs'     => [],
            'contactPoint' => [
                '@type'             => 'ContactPoint',
                'contactType'       => 'customer service',
                'availableLanguage' => ['French', 'Arabic'],
            ],
        ];
    }

    protected function metaOrganization(object $entity): array
    {
        return [
            'meta_title'       => 'Super Siesta — Literie & Matelas Premium en Tunisie',
            'meta_description' => 'Super Siesta, spécialiste de la literie haut de gamme en Tunisie. Matelas, sommiers et accessoires de sommeil livrés partout en Tunisie.',
            'meta_keywords'    => 'Super Siesta, matelas Tunisie, literie, sommier, matelas orthopédique, confort de sommeil',
            'og_image'         => null,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // WebPage (generic static pages)
    // ──────────────────────────────────────────────────────────────────────

    protected function buildWebPage(object $entity, string $pageId): array
    {
        $name = property_exists($entity, 'name') ? $entity->name
              : (property_exists($entity, 'title') ? $entity->title : ucfirst($pageId));

        return [
            '@context' => 'https://schema.org',
            '@type'    => 'WebPage',
            'name'     => $name,
            'url'      => "{$this->frontUrl}/{$pageId}",
        ];
    }

    protected function metaWebPage(object $entity): array
    {
        $name = property_exists($entity, 'name') ? $entity->name
              : (property_exists($entity, 'title') ? $entity->title : 'Super Siesta');
        return [
            'meta_title'       => mb_substr("{$name} | Super Siesta", 0, 65),
            'meta_description' => "Découvrez {$name} sur Super Siesta, votre spécialiste de la literie en Tunisie.",
            'meta_keywords'    => implode(', ', array_filter([$name, 'Super Siesta', 'Tunisie'])),
            'og_image'         => null,
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // FAQPage is suppressed until visible Q&A content is available; ContactPage remains generic.
    // ──────────────────────────────────────────────────────────────────────

    protected function buildFaqPage(object $entity, string $pageId): array
    {
        // No visible FAQ content source exists, so an empty FAQPage would be misleading.
        return [];
    }

    protected function buildContactPage(object $entity, string $pageId): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type'    => 'ContactPage',
            'name'     => 'Contactez-nous | Super Siesta',
            'url'      => "{$this->frontUrl}/contact",
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────

    /**
     * Resolve a raw stored path (relative storage path or full URL) to an
     * absolute public URL suitable for JSON-LD / OG meta.
     */
    protected function resolveImageUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        // Already a full URL
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        // Strip leading slash
        $clean = ltrim($path, '/');

        // Paths stored as "products/xxx.jpg" → served from /storage/products/xxx.jpg
        if (Storage::disk('public')->exists($clean)) {
            return "{$this->storageUrl}/{$clean}";
        }

        // Some paths may be stored without the "storage/" prefix already stripped
        $withoutStorage = preg_replace('#^storage/#', '', $clean);
        if (Storage::disk('public')->exists($withoutStorage)) {
            return "{$this->storageUrl}/{$withoutStorage}";
        }

        // Fallback: return as-is prefixed by storage URL
        return "{$this->storageUrl}/{$clean}";
    }
}
