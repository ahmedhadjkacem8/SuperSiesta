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
    private const BRAND_NAME = 'Super Siesta';
    private const CONTACT_EMAIL = 'contact@siestaofficiel.com';

    /** The canonical public base URL used for page and entity URLs. */
    protected string $frontUrl;

    /**
     * The API / storage base URL used to resolve asset paths.
     */
    protected string $storageUrl;

    public function __construct()
    {
        $this->frontUrl = 'https://siestaofficiel.com';
        $this->storageUrl = $this->frontUrl . '/storage';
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
        $canonicalSlug = Slug::normalizeExisting((string) $p->slug, (string) ($p->name ?? ''));
        $url       = "{$this->frontUrl}/produit/{$canonicalSlug}";
        $imageUrl  = $this->resolveImageUrl($p->image ?? null);
        $sizes     = $p->relationLoaded('sizes') ? $p->sizes : (method_exists($p, 'sizes') ? $p->sizes()->get() : collect());
        $sizes = $sizes->filter(static fn ($size): bool => is_numeric($size->price ?? null) && (float) $size->price > 0);

        $offers = $sizes->map(function ($size) use ($url) {
            $offer = [
                '@type'         => 'Offer',
                'url'           => $url,
                'priceCurrency' => 'TND',
                'price'         => (string) ($size->price ?? '0'),
                'name'          => $size->label ?? null,
                'seller'        => [
                    '@type' => 'Organization',
                    'name' => self::BRAND_NAME,
                    'url' => $this->frontUrl,
                ],
            ];
            return array_filter($offer, static fn ($value): bool => $value !== null);
        })->values()->toArray();

        $ld = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Product',
            'name'        => $p->name ?? '',
            'description' => $p->description ?? '',
            'url'         => $url,
            'sku'         => (string) $p->id,
        ];
        if (!empty($p->categorie)) {
            $ld['category'] = $p->categorie;
        }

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

        $ld['brand'] = [
            '@type' => 'Brand',
            'name'  => self::BRAND_NAME,
        ];

        return $ld;
    }

    protected function metaProduct(object $p): array
    {
        $sizes       = $p->relationLoaded('sizes') ? $p->sizes : (method_exists($p, 'sizes') ? $p->sizes()->get() : collect());
        $name = trim((string) ($p->name ?? 'Matelas'));
        $category = trim((string) ($p->categorie ?? ''));
        $category = preg_replace('/^matelas(?:\s+|$)/iu', '', $category) ?? $category;
        $shortName = $name;
        if ($category !== '') {
            $shortName = preg_replace('/^matelas\s+/iu', '', $shortName) ?? $shortName;
            $shortName = preg_replace('/[\s,|–-]*' . preg_quote($category, '/') . '$/iu', '', $shortName) ?? $shortName;
        }
        $titleCore = trim($shortName) . ($category !== '' ? " | Matelas {$category} en Tunisie" : ' | Matelas en Tunisie');
        if (mb_strlen($titleCore, 'UTF-8') < 35) {
            $titleCore .= ' : caractéristiques et dimensions';
        }
        $title = $this->formatSeoTitle($titleCore);
        $descriptionFallback = $sizes->isNotEmpty()
            ? "Découvrez {$name} chez Super Siesta et consultez les caractéristiques et dimensions proposées sur sa fiche produit."
            : "Découvrez {$name} chez Super Siesta et consultez les caractéristiques indiquées sur sa fiche produit.";
        $description = $this->formatSeoDescription(strip_tags((string) ($p->description ?? '')), $descriptionFallback);
        $keywords    = implode(', ', array_filter([
            $name,
            $category,
            $p->gamme ?? '',
            $p->fermete ?? '',
            'matelas',
            self::BRAND_NAME,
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
        $storedSlug = trim((string) ($cat->slug ?? ''));
        $slug = Slug::normalizeExisting($storedSlug !== '' ? $storedSlug : Slug::make($name), $name);
        $url = $isGamme
            ? "{$this->frontUrl}/gamme/{$slug}"
            : "{$this->frontUrl}/boutique/{$slug}";

        return [
            '@context'    => 'https://schema.org',
            '@type'       => 'CollectionPage',
            'name'        => $name . ' | ' . self::BRAND_NAME,
            'description' => $cat->description ?? "Découvrez notre collection {$name}",
            'url'         => $url,
        ];
    }

    protected function metaCollectionPage(object $cat): array
    {
        $isGamme = $cat instanceof Gamme;
        $name = $isGamme ? ($cat->name ?? '') : ($cat->label ?? '');
        $imagePath = $isGamme ? ($cat->cover_image ?? null) : ($cat->image ?? null);
        $titleCore = $isGamme ? "Gamme {$name} en Tunisie" : "{$name} en Tunisie : modèles et prix";
        $title = $this->formatSeoTitle($titleCore);
        $description = $this->formatSeoDescription(
            strip_tags((string) ($cat->description ?? '')),
            "Découvrez {$name} chez Super Siesta et consultez les modèles et caractéristiques présentés sur cette page."
        );
        $keywords    = implode(', ', array_filter([$name, 'matelas', 'literie', self::BRAND_NAME, 'Tunisie']));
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
        $name        = $sr->name ?? self::BRAND_NAME;
        $city        = $sr->city ?? '';
        $title       = $this->formatSeoTitle("Showroom {$name}" . ($city ? " à {$city}" : '') . ' en Tunisie');
        $description = $this->formatSeoDescription(
            '',
            "Consultez les informations disponibles sur le showroom {$name}" . ($city ? " à {$city}" : '') . " et sa localisation en Tunisie."
        );
        $keywords    = implode(', ', array_filter([$name, $city, 'showroom', 'matelas', 'literie', self::BRAND_NAME]));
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
        $postSlug  = Slug::normalizeExisting((string) $post->slug, (string) $post->title);
        $url       = "{$this->frontUrl}/blog/{$postSlug}";
        $imageUrl  = $this->resolveImageUrl($post->image_url ?? null);
        $published = $post->published_at?->toIso8601String();

        $ld = [
            '@context'         => 'https://schema.org',
            '@type'            => 'Article',
            'headline'         => $post->title ?? '',
            'description'      => $post->excerpt ?? mb_substr(strip_tags($post->content ?? ''), 0, 160),
            'url'              => $url,
            'author'           => [
                '@type' => 'Organization',
                'name'  => self::BRAND_NAME,
            ],
            'publisher'        => [
                '@type' => 'Organization',
                'name'  => self::BRAND_NAME,
                'logo'  => [
                    '@type' => 'ImageObject',
                    'url'   => "{$this->frontUrl}/images/logo.png",
                ],
            ],
        ];

        if ($published !== null) {
            $ld['datePublished'] = $published;
        }
        if ($post->updated_at !== null) {
            $ld['dateModified'] = $post->updated_at->toIso8601String();
        }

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
        $title = $this->formatSeoTitle((string) ($post->title ?? 'Conseils sur la literie'));
        $description = $this->formatSeoDescription(
            strip_tags((string) ($post->excerpt ?? $post->content ?? '')),
            'Retrouvez les informations et conseils présentés dans cet article de Super Siesta sur la literie et le sommeil.'
        );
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
            'name'       => self::BRAND_NAME,
            'url'        => $this->frontUrl,
            'logo'       => "{$this->frontUrl}/images/logo.png",
            'email'      => self::CONTACT_EMAIL,
            'contactPoint' => [
                '@type'             => 'ContactPoint',
                'contactType'       => 'customer service',
                'email'             => self::CONTACT_EMAIL,
                'availableLanguage' => ['French', 'Arabic'],
            ],
        ];
    }

    protected function metaOrganization(object $entity): array
    {
        return [
            'meta_title'       => $this->formatSeoTitle('Matelas et literie en Tunisie : modèles'),
            'meta_description' => $this->formatSeoDescription(
                '',
                'Super Siesta présente ses matelas, sommiers et accessoires de literie. Consultez les informations disponibles sur les produits et les services du site.'
            ),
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
            'meta_title'       => $this->formatSeoTitle($name),
            'meta_description' => $this->formatSeoDescription(
                '',
                "Découvrez {$name} sur Super Siesta. Consultez les informations présentées sur cette page et les éléments disponibles sur la literie en Tunisie."
            ),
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

        // Keep generated image URLs on the canonical public host.
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            $parts = parse_url($path);
            $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }

        // Strip leading slash
        $clean = ltrim($path, '/');
        $clean = preg_replace('#^storage/#', '', $clean) ?? $clean;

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

    private function formatSeoTitle(string $core): string
    {
        $suffix = ' | ' . self::BRAND_NAME;
        $core = trim(preg_replace('/\s+/u', ' ', $core) ?? $core);
        if (mb_strlen($core, 'UTF-8') < 35) {
            $core .= ' : matelas et literie en Tunisie';
        }

        $maxCoreLength = 60 - mb_strlen($suffix, 'UTF-8');
        if (mb_strlen($core, 'UTF-8') > $maxCoreLength) {
            $core = mb_substr($core, 0, $maxCoreLength, 'UTF-8');
            $lastSpace = mb_strrpos($core, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace >= 30) {
                $core = mb_substr($core, 0, $lastSpace, 'UTF-8');
            }
        }

        return rtrim($core) . $suffix;
    }

    private function formatSeoDescription(string $source, string $fallback): string
    {
        $description = trim(
            preg_replace(
                '/\s+/u',
                ' ',
                html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            ) ?? $source
        );
        if (mb_strlen($description, 'UTF-8') < 120) {
            $description = trim($description . ' ' . $fallback);
        }
        if (mb_strlen($description, 'UTF-8') < 120) {
            $description .= ' Consultez les informations détaillées sur cette page.';
        }
        if (mb_strlen($description, 'UTF-8') > 155) {
            $description = mb_substr($description, 0, 155, 'UTF-8');
            $lastSpace = mb_strrpos($description, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace >= 105) {
                $description = mb_substr($description, 0, $lastSpace, 'UTF-8');
            }
        }

        return rtrim($description, " \t\n\r\0\x0B,;:-");
    }
}
