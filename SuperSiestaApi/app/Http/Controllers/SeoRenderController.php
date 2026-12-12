<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Categorie;
use App\Models\Dimension;
use App\Models\Gamme;
use App\Models\HeroSlide;
use App\Models\Product;
use App\Models\Review;
use App\Models\SeoMeta;
use App\Models\Showroom;
use App\Models\Setting;
use App\Services\ShowroomStructuredData;
use App\Services\HomeSeoContent;
use App\Services\SeoRenderCache;
use App\Services\SeoRouteEntityResolver;
use App\Services\SlugRedirectService;
use App\Support\Slug;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SeoRenderController extends Controller
{
    public function __construct(private SeoRouteEntityResolver $routeEntities)
    {
    }

    public function render(Request $request, string $slug = null)
    {
        $routeName = $request->route()->getName();
        $canonicalPath = app(SlugRedirectService::class)->canonicalPathFor($request->getRequestUri());
        $queryCategory = $request->query('categorie');
        $isSingleCategoryQuery = $routeName === 'seo.boutique'
            && is_string($queryCategory)
            && trim($queryCategory) !== ''
            && !str_contains($queryCategory, ',')
            && count($request->query->all()) === 1;
        if ($canonicalPath !== null && $canonicalPath !== $request->getRequestUri()) {
            return redirect()->to($canonicalPath, 301);
        }

        $shell = $this->resolveViteShell();
        $cacheKey = 'seo_render:html:boot-hidden:v1:' . SeoRenderCache::version() . ':' . sha1(
            $request->getRequestUri() . '|' . $shell['fingerprint']
        );
        if (Cache::has($cacheKey)) {
            $cachedHtml = (string) Cache::get($cacheKey);
            return response($cachedHtml, 200)->header('Content-Type', 'text/html; charset=UTF-8');
        }

        // Reconstitue l'identifiant selon le type de route appelée
        $identifier = match ($routeName) {
            'seo.home'       => 'home',
            'seo.about'      => 'a-propos',
            'seo.contact'    => 'contact',
            'seo.blog_index' => 'blog',
            'seo.faq'        => 'faq',
            'seo.produit'    => 'product_' . $slug,
            'seo.categorie'  => 'categorie_' . $slug,
            'seo.blog'       => 'blog_' . $slug,
            'seo.gamme'      => 'gamme_' . $slug,
            'seo.showrooms'  => 'showrooms',
            'seo.boutique'   => 'boutique',
            default          => 'global',
        };

        $category = null;
        $categorySlug = null;
        $product = null;
        $blogPost = null;
        $gamme = null;

        if ($routeName === 'seo.produit') {
            $product = $this->routeEntities->product($slug);
            abort_unless($product, 404);
            if (
                !SeoMeta::where('page_identifier', $identifier)->exists()
                && (string) $product->slug !== $slug
            ) {
                $identifier = 'product_' . $product->slug;
            }
        } elseif ($routeName === 'seo.blog') {
            $blogPost = $this->routeEntities->blogPost($slug);
            abort_unless($blogPost, 404);
            if (
                !SeoMeta::where('page_identifier', $identifier)->exists()
                && (string) $blogPost->slug !== $slug
            ) {
                $identifier = 'blog_' . $blogPost->slug;
            }
        } elseif ($routeName === 'seo.categorie') {
            $category = $this->findCategory($slug);
            abort_unless($category, 404);
            $categorySlug = $this->categorySlug($category);
            $identifier = 'categorie_' . $categorySlug;
        } elseif ($routeName === 'seo.gamme') {
            $gamme = $this->routeEntities->gamme($slug);
            abort_unless($gamme, 404);
            if (
                !SeoMeta::where('page_identifier', $identifier)->exists()
                && (string) $gamme->slug !== $slug
            ) {
                $identifier = 'gamme_' . $gamme->slug;
            }
        }

        if ($routeName === 'seo.boutique') {
            if ($request->query->has('categorie')) {
                $requestedCategory = $request->query('categorie');
                abort_unless(is_string($requestedCategory) && trim($requestedCategory) !== '', 404);
                $requestedSlugs = explode(',', $requestedCategory);
                $matchedCategories = array_map(
                    fn (string $requestedSlug): ?Categorie =>
                        trim($requestedSlug) === '' ? null : $this->findCategory(trim($requestedSlug)),
                    $requestedSlugs
                );
                abort_if(in_array(null, $matchedCategories, true), 404);

                if (count($matchedCategories) === 1) {
                    $matchedCategory = $matchedCategories[0] ?? null;
                    abort_unless($matchedCategory instanceof Categorie, 404);
                    $category = $matchedCategory;
                    $categorySlug = $this->categorySlug($category);
                    $identifier = 'categorie_' . $categorySlug;
                }
            }
        }

        // Support deep-linking for specific showrooms via query parameters (e.g. ?showroom=showroom_oran or ?id=uuid)
        // Enables social crawlers and SEO debug tools to test/preview individual showroom metadata.
        if ($routeName === 'seo.showrooms' && ($request->has('showroom') || $request->has('id'))) {
            $param = $request->query('showroom') ?? $request->query('id');
            $targetId = str_starts_with($param, 'showroom_') ? $param : 'showroom_' . Slug::make($param);

            $specificSeo = SeoMeta::where('page_identifier', $targetId)
                ->orWhere('seoable_id', $param)
                ->first();

            if ($specificSeo) {
                $identifier = $specificSeo->page_identifier;
            }
        }

        // og:type par défaut selon le type de page (surchargé plus bas si l'entrée en base en définit un)
        $defaultOgType = match ($routeName) {
            'seo.produit' => 'product',
            'seo.blog'    => 'article',
            default       => 'website',
        };

        $productionSiteUrl = $this->productionFrontendUrl();
        $frontUrl = $productionSiteUrl;

        // Cache court (5 min) pour éviter une requête DB à chaque hit de bot
        $seo = Cache::remember("seo_render:{$identifier}", 300, function () use ($identifier) {
            return SeoMeta::where('page_identifier', $identifier)->first();
        });

        $fallbackTitle = $category
            ? $category->label . ' | Super Siesta'
            : match ($routeName) {
            'seo.produit' => $product->name . ' | Super Siesta',
            'seo.blog' => $blogPost->title . ' | Blog Super Siesta',
            'seo.gamme' => $gamme->name . ' | Super Siesta',
            'seo.boutique' => 'Boutique de literie | Super Siesta',
            'seo.showrooms' => 'Nos showrooms | Super Siesta',
            'seo.about' => 'À propos | Super Siesta',
            'seo.contact' => 'Contact | Super Siesta',
            'seo.blog_index' => 'Conseils literie et sommeil | Super Siesta',
            default => 'Super Siesta | Matelas et literie',
        };
        $fallbackDescription = $category
            ? ($this->seoPlainText($category->description)
                ?: "Découvrez notre sélection de {$category->label} chez Super Siesta.")
            : match ($routeName) {
            'seo.produit' => $this->seoPlainText($product->description)
                ?: "Découvrez {$product->name} et ses dimensions chez Super Siesta.",
            'seo.blog' => $this->seoPlainText($blogPost->excerpt)
                ?: $this->seoPlainText($blogPost->content),
            'seo.gamme' => $this->seoPlainText($gamme->description)
                ?: "Découvrez la gamme {$gamme->name} chez Super Siesta.",
            'seo.boutique' => 'Explorez les matelas, sommiers et accessoires de literie Super Siesta.',
            'seo.showrooms' => 'Retrouvez les showrooms Super Siesta, leurs adresses, horaires et coordonnées.',
            'seo.about' => 'Découvrez Super Siesta et son savoir-faire en literie.',
            'seo.contact' => 'Contactez Super Siesta pour toute question sur nos produits et showrooms.',
            'seo.blog_index' => 'Retrouvez les conseils Super Siesta sur la literie et le sommeil.',
            default => 'Découvrez notre sélection de matelas, sommiers et accessoires de literie.',
        };
        if ($routeName === 'seo.blog' && $fallbackDescription === '') {
            $fallbackDescription = "Lisez l'article {$blogPost->title} sur le blog Super Siesta.";
        }
        $fallbackDescription = mb_substr($fallbackDescription, 0, 160);
        $fallbackImage = match ($routeName) {
            'seo.home' => '/images/super-siesta-og.png',
            'seo.produit' => $product->image,
            'seo.blog' => $blogPost->image_url,
            'seo.categorie' => $category->image,
            'seo.gamme' => $gamme->cover_image,
            default => null,
        };

        $title       = $seo?->meta_title ?: $seo?->og_title ?: $seo?->page_label ?: $fallbackTitle;
        $description = $seo?->meta_description ?: $seo?->og_description ?: $fallbackDescription;
        $adminOgImage = is_string($seo?->og_image) ? trim($seo->og_image) : '';
        $image       = $adminOgImage !== '' ? $adminOgImage : ($fallbackImage ?: '/images/super-siesta-og.png');
        $ogType      = $seo?->og_type ?? $defaultOgType;
        $ogLocale    = 'fr_TN';
        $robots      = $seo?->meta_robots ?? 'index, follow';

        $url      = $frontUrl . $request->getPathInfo();
        $bodyContent = '';

        $homeSeoContent = null;
        if ($routeName === 'seo.home') {
            $homeSeoContent = app(HomeSeoContent::class)->resolve();
            $bodyContent = $this->buildHomeContent($frontUrl, $homeSeoContent);
            $title = $homeSeoContent['meta']['title'];
            $description = $homeSeoContent['meta']['description'];
        }

        if ($category) {
            $categorySlug = $this->categorySlug($category);
            $hasCategoryLandingCanonical = $routeName === 'seo.categorie'
                ? count($request->query->all()) === 0
                : $isSingleCategoryQuery;
            $url = $hasCategoryLandingCanonical
                ? $frontUrl . '/boutique/' . $categorySlug
                : $frontUrl . '/boutique';
            $bodyContent = $this->buildCategorySeoBody($category);
        } elseif ($product) {
            $canonicalProductSlug = Slug::normalizeExisting((string) $product->slug, (string) $product->name);
            $url = $frontUrl . '/produit/' . $canonicalProductSlug;
            $bodyContent = $this->buildProductSeoBody($product, $frontUrl);
        } elseif ($blogPost) {
            $canonicalBlogSlug = Slug::normalizeExisting((string) $blogPost->slug, (string) $blogPost->title);
            $url = $frontUrl . '/blog/' . $canonicalBlogSlug;
            $bodyContent = $this->buildBlogSeoBody($blogPost, $frontUrl);
        } elseif ($gamme) {
            $canonicalGammeSlug = Slug::normalizeExisting((string) $gamme->slug, (string) $gamme->name);
            $url = $frontUrl . '/gamme/' . $canonicalGammeSlug;
            $bodyContent = $this->buildGammeSeoBody($gamme, $frontUrl);
        } elseif ($routeName === 'seo.boutique') {
            $bodyContent = $this->buildBoutiqueSeoBody($frontUrl);
        } elseif ($routeName === 'seo.showrooms') {
            $bodyContent = $this->buildShowroomsSeoBody($frontUrl);
        } elseif ($routeName === 'seo.blog_index') {
            $bodyContent = $this->buildBlogIndexSeoBody();
        } elseif ($routeName !== 'seo.home') {
            $bodyContent = '<main><h1>' . e($fallbackTitle) . '</h1><p>' . e($fallbackDescription) . '</p></main>';
        }

        $title = $this->pageSeoTitle($routeName, $product, $category, $gamme, $blogPost);
        $description = $this->pageSeoDescription(
            $routeName,
            $description,
            $product,
            $category,
            $gamme,
            $blogPost
        );

        // Bug fix : og_image / twitter_image stockés en base sont souvent des chemins
        // relatifs ("/storage/seo/xxx.jpg") — Facebook/Twitter exigent une URL absolue.
        $image = $this->absoluteOgImageUrl($productionSiteUrl, $image) ?? $image;

        // Sécurité : échapper le contenu injecté dans le HTML
        $title       = e($title);
        $description = e($description);
        $image       = e($image);
        $ogType      = e($ogType);
        $ogLocale    = e($ogLocale);
        $robots      = e($robots);
        $url         = e($url);

        // ──────────────────────────────────────────────────────────────────
        // JSON-LD — special handling for /showrooms : ItemList of LocalBusiness
        // Google rich results recognise ItemList + LocalBusiness to index
        // multiple physical locations from a single page.
        // ──────────────────────────────────────────────────────────────────
        $jsonLdScript = '';
        $adminJsonLd = $this->normalizeJsonLdData($seo?->json_ld_data, $productionSiteUrl);
        $hasAdminJsonLd = is_array($adminJsonLd) && $adminJsonLd !== [];
        $pageJsonLd = null;

        if ($routeName === 'seo.home' && $hasAdminJsonLd) {
            $pageJsonLd = $adminJsonLd;
            $jsonLd = json_encode(
                $adminJsonLd,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            );
            $jsonLdScript = "<script type=\"application/ld+json\" data-seo-jsonld-source=\"seo-meta\">{$jsonLd}</script>";
        } elseif ($routeName === 'seo.home') {
            $homepageJsonLd = [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'Organization',
                        '@id' => $productionSiteUrl . '/#organization',
                        'name' => 'Super Siesta',
                        'url' => $productionSiteUrl . '/',
                        'email' => 'contact@siestaofficiel.com',
                        'logo' => [
                            '@type' => 'ImageObject',
                            'url' => $this->absoluteOgImageUrl($productionSiteUrl, '/images/logo.png'),
                        ],
                        'contactPoint' => [
                            '@type' => 'ContactPoint',
                            'contactType' => 'customer service',
                            'email' => 'contact@siestaofficiel.com',
                            'availableLanguage' => ['French', 'Arabic'],
                        ],
                    ],
                    [
                        '@type' => 'WebSite',
                        '@id' => $productionSiteUrl . '/#website',
                        'name' => 'Super Siesta',
                        'url' => $productionSiteUrl . '/',
                        'publisher' => ['@id' => $productionSiteUrl . '/#organization'],
                    ],
                ],
            ];
            $pageJsonLd = $homepageJsonLd;
            $homepageJson = json_encode(
                $homepageJsonLd,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            );
            if ($homepageJson === false) {
                throw new \RuntimeException('Unable to encode homepage Organization/WebSite structured data.');
            }
            $jsonLdScript = "<script type=\"application/ld+json\" data-seo-jsonld-source=\"homepage-fallback\">{$homepageJson}</script>";
        } elseif ($routeName === 'seo.showrooms') {
            $jsonLdScript = $this->buildShowroomsJsonLd($frontUrl);
        } elseif ($seo && $seo->json_ld_data && !$this->containsFaqPageSchema($seo->json_ld_data)) {
            $pageJsonLd = $adminJsonLd;
            $jsonLd = json_encode(
                $pageJsonLd,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            );
            $jsonLdScript = "<script type=\"application/ld+json\" data-seo-jsonld-source=\"seo-meta\">{$jsonLd}</script>";
        }

        if ($routeName === 'seo.home' && !$hasAdminJsonLd) {
            $faq = $homeSeoContent['faq'] ?? [];
            $faqSchema = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => array_map(
                    fn (array $item): array => [
                        '@type' => 'Question',
                        'name' => $item['question'],
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => $this->homePlainText($item['answer']),
                        ],
                    ],
                    $faq
                ),
            ];
            $faqJson = json_encode(
                $faqSchema,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            );
            if ($faqJson === false) {
                throw new \RuntimeException('Unable to encode homepage FAQ structured data.');
            }
            $jsonLdScript .= "<script type=\"application/ld+json\">{$faqJson}</script>";
        }

        $entityJsonLd = $this->pageEntityJsonLd(
            $identifier,
            $product,
            $category,
            $blogPost,
            $gamme
        );
        if ($entityJsonLd !== null && !$this->containsJsonLdType($pageJsonLd, (string) ($entityJsonLd['@type'] ?? ''))) {
            $entityJsonLd = $this->normalizeJsonLdData($entityJsonLd, $productionSiteUrl);
            $entityJson = json_encode(
                $entityJsonLd,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            );
            if ($entityJson === false) {
                throw new \RuntimeException('Unable to encode entity structured data.');
            }
            $jsonLdScript .= "<script type=\"application/ld+json\" data-seo-jsonld-source=\"entity\">{$entityJson}</script>";
            $pageJsonLd = $this->mergeJsonLdData($pageJsonLd, $entityJsonLd);
        }

        $jsonLdScript .= $this->buildCommonJsonLdScript(
            $productionSiteUrl,
            $routeName,
            $category,
            $product,
            $blogPost,
            $gamme,
            $title,
            $pageJsonLd
        );

        $heroPreloadLinks = $routeName === 'seo.home' ? $this->buildHeroPreloadLinks() : '';
        $heroBootstrapScript = $routeName === 'seo.home' ? $this->buildHeroBootstrapScript() : '';

        $headTags = <<<HTML
    <title>{$title}</title>
    <meta name="description" content="{$description}" />
    <meta name="robots" content="{$robots}" />
    <link rel="canonical" href="{$url}" />
    {$heroPreloadLinks}
    {$heroBootstrapScript}

    <meta property="og:title" content="{$title}" />
    <meta property="og:description" content="{$description}" />
    <meta property="og:image" content="{$image}" />
    <meta property="og:url" content="{$url}" />
    <meta property="og:type" content="{$ogType}" />
    <meta property="og:locale" content="{$ogLocale}" />
    <meta property="og:site_name" content="Super Siesta" />

    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{$title}" />
    <meta name="twitter:description" content="{$description}" />
    <meta name="twitter:image" content="{$image}" />
    {$jsonLdScript}
HTML;

        $semanticRootContent = $this->wrapSemanticShell($bodyContent);
        $html = $this->injectIntoViteShell($shell['html'], $headTags, $semanticRootContent, true);

        Cache::put($cacheKey, $html, 600);

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    public function renderPrivate(Request $request)
    {
        $shell = $this->resolveViteShell();
        $headTags = <<<HTML
    <title>Super Siesta</title>
    <meta name="robots" content="noindex,nofollow" />
HTML;
        $html = $this->injectIntoViteShell($shell['html'], $headTags, '');

        return response($html, 200)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * @return array{html: string, fingerprint: string}
     */
    private function resolveViteShell(): array
    {
        $candidates = array_values(array_filter([
            config('seo.vite_index_path'),
            env('SEO_VITE_INDEX_PATH'),
            storage_path('app/front-shell/index.html'),
            base_path('../SuperSiestaFront/dist/index.html'),
        ]));

        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path) && is_readable($path)) {
                $content = file_get_contents($path);
                if (is_string($content) && str_contains($content, '</head>') && str_contains($content, 'id="root"')) {
                    return [
                        'html' => $content,
                        'fingerprint' => (string) (@filemtime($path) ?: sha1($content)),
                    ];
                }
            }
        }

        $fallback = <<<'HTML'
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="facebook-domain-verification" content="jfk6m2ea23p1idt9zny0pqmps6a5wg" />
    <title>Super Siesta</title>
</head>
<body>
    <div id="root"></div>
</body>
</html>
HTML;

        return [
            'html' => $fallback,
            'fingerprint' => 'fallback',
        ];
    }

    private function injectIntoViteShell(
        string $shellHtml,
        string $headTags,
        string $rootContent,
        bool $withBootOverlay = false
    ): string
    {
        // Remove any default placeholder tags so there are no duplicate title/robots/canonical/meta tags
        $cleaned = preg_replace(
            '/<title>.*?<\/title>|<meta\s+name=["\'](?:description|robots)["\'][^>]*\/?>|<link\s+rel=["\']canonical["\'][^>]*\/?>|<meta\s+property=["\'](?:og:(?:title|description|url|type|image|site_name|locale))["\'][^>]*\/?>|<meta\s+name=["\']twitter:[^"\']+["\'][^>]*\/?>/is',
            '',
            $shellHtml
        ) ?? $shellHtml;

        $withHead = str_replace('</head>', $headTags . "\n</head>", $cleaned);

        if ($withBootOverlay) {
            $bootStyles = <<<'HTML'
<style id="seo-boot-critical">
    #boot-overlay {
        position: fixed;
        inset: 0;
        z-index: 2147483647;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #ffffff;
        opacity: 1;
        transition: opacity 180ms ease;
        pointer-events: none;
    }
    .seo-prerender {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        clip-path: inset(50%);
        white-space: nowrap;
        margin: -1px;
        padding: 0;
        border: 0;
    }
</style>
<noscript><style>#boot-overlay{display:none!important}</style></noscript>
HTML;
            $withHead = preg_replace_callback(
                '/<head\b[^>]*>/i',
                static fn (array $matches): string => $matches[0] . "\n" . $bootStyles,
                $withHead,
                1
            ) ?? $withHead;

            $withHead = preg_replace_callback(
                '/<link\s+rel=["\']stylesheet["\'][^>]*href=["\'](\/assets\/[^"\']+\.css)["\'][^>]*\/?>/i',
                static function (array $matches): string {
                    $tag = $matches[0];
                    if (stripos($tag, 'media=') !== false || stripos($tag, 'onload=') !== false) {
                        return $tag;
                    }
                    $asyncTag = preg_replace(
                        '/\s*\/?>$/',
                        ' media="print" onload="this.media=\'all\'" />',
                        $tag
                    ) ?? $tag;
                    return $asyncTag . '<noscript>' . $tag . '</noscript>';
                },
                $withHead
            ) ?? $withHead;
        }

        $overlayHtml = $withBootOverlay
            ? '<div id="boot-overlay" aria-hidden="true">'
                . '<img src="/images/logo.webp" alt="" width="160" height="97" style="display:block;width:160px;height:97px;object-fit:contain;" />'
                . '</div>'
                . '<script>window.setTimeout(function(){var overlay=document.getElementById(\'boot-overlay\');if(overlay&&overlay.parentNode){overlay.parentNode.removeChild(overlay);}},4000);</script>'
            : '';

        $withBodyOverlay = $withBootOverlay
            ? preg_replace_callback(
                '/<body\b[^>]*>/i',
                static fn (array $matches): string => $matches[0] . $overlayHtml,
                $withHead,
                1
            ) ?? $withHead
            : $withHead;
        $rootContentHtml = $withBootOverlay
            ? '<div class="seo-prerender">' . $rootContent . '</div>'
            : $rootContent;

        return preg_replace(
            '/<div\s+id=["\']root["\']\s*><\/div>/i',
            '<div id="root">' . $rootContentHtml . '</div>',
            $withBodyOverlay,
            1
        ) ?? $withBodyOverlay;
    }

    private function buildHeroBootstrapScript(): string
    {
        if (!Schema::hasTable('hero_slides') || !Schema::hasColumn('hero_slides', 'image_url')) {
            return '';
        }

        $firstSlide = HeroSlide::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->first(['id', 'title', 'subtitle', 'cta_text', 'cta_link', 'image_url', 'mobile_image_url', 'sort_order', 'active']);

        if (!$firstSlide || empty($firstSlide->image_url)) {
            return '';
        }

        $payload = [
            'id' => (string) $firstSlide->id,
            'title' => $firstSlide->title,
            'subtitle' => $firstSlide->subtitle,
            'cta_text' => $firstSlide->cta_text,
            'cta_link' => $firstSlide->cta_link,
            'image_url' => (string) $firstSlide->image_url,
            'mobile_image_url' => $firstSlide->mobile_image_url,
            'sort_order' => (int) ($firstSlide->sort_order ?? 0),
            'active' => (bool) $firstSlide->active,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        if ($json === false) {
            return '';
        }

        return "<script>window.__HERO__={$json};</script>";
    }

    private function seoBodyImageUrl(mixed $path, int $width = 768): ?string
    {
        if (!is_string($path) || trim($path) === '') {
            return null;
        }

        $mediaUrl = $this->responsiveMediaUrl($path, $width);

        return $mediaUrl !== '' ? $mediaUrl : null;
    }

    private function buildHeroPreloadLinks(): string
    {
        if (!Schema::hasTable('hero_slides') || !Schema::hasColumn('hero_slides', 'image_url')) {
            return '';
        }

        $firstSlide = HeroSlide::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->first(['image_url', 'mobile_image_url']);

        if (!$firstSlide || empty($firstSlide->image_url)) {
            return '';
        }

        $links = '';
        $hasMobile = !empty($firstSlide->mobile_image_url);

        if ($hasMobile) {
            $mobileHref = $this->responsiveMediaUrl((string) $firstSlide->mobile_image_url, 768);
            $mobileSrcSet = $this->responsiveMediaSrcSet((string) $firstSlide->mobile_image_url, [384, 768, 1200]);
            if ($mobileHref !== '') {
                $links .= '<link rel="preload" as="image" data-hero-preload="1" href="' . e($mobileHref) . '"';
                if ($mobileSrcSet !== '') {
                    $links .= ' imagesrcset="' . e($mobileSrcSet) . '"';
                }
                $links .= ' imagesizes="100vw" media="(max-width: 767px)" fetchpriority="high" />' . "\n    ";
            }
        }

        $desktopHref = $this->responsiveMediaUrl((string) $firstSlide->image_url, 1200);
        $desktopSrcSet = $this->responsiveMediaSrcSet((string) $firstSlide->image_url, [768, 1200, 1600]);
        if ($desktopHref !== '') {
            $links .= '<link rel="preload" as="image" data-hero-preload="1" href="' . e($desktopHref) . '"';
            if ($desktopSrcSet !== '') {
                $links .= ' imagesrcset="' . e($desktopSrcSet) . '"';
            }
            $links .= ' imagesizes="100vw"';
            if ($hasMobile) {
                $links .= ' media="(min-width: 768px)"';
            }
            $links .= ' fetchpriority="high" />';
        }

        return trim($links);
    }

    private function responsiveMediaUrl(?string $imagePath, int $width): string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return '';
        }

        $path = trim($imagePath);
        $path = preg_replace('#^https?://[^/]+:8000#', '', $path) ?? $path;
        $path = preg_replace('#^http://135\.125\.202\.39:8000#', '', $path) ?? $path;

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $parsedPath = parse_url($path, PHP_URL_PATH);
            if (is_string($parsedPath) && (
                str_starts_with($parsedPath, '/storage/')
                || str_starts_with($parsedPath, '/uploads/')
                || str_starts_with($parsedPath, '/videos/')
                || str_starts_with($parsedPath, '/images/')
            )) {
                $path = $parsedPath;
            } else {
                return $path;
            }
        }

        $publicPath = ltrim($path, '/');
        if (str_starts_with($publicPath, 'images/')) {
            return '/' . $publicPath;
        }

        if (str_starts_with($path, '/uploads/') || str_starts_with($path, '/videos/')) {
            return $path;
        }

        $relative = str_starts_with($path, '/storage/')
            ? substr($path, strlen('/storage/'))
            : $publicPath;

        $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($relative, '/'))));

        return '/api/media/' . $encoded . '?width=' . $width;
    }

    /**
     * @param int[] $widths
     */
    private function responsiveMediaSrcSet(?string $imagePath, array $widths): string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return '';
        }

        $entries = [];
        foreach ($widths as $width) {
            $url = $this->responsiveMediaUrl($imagePath, $width);
            if ($url !== '') {
                $entries[] = $url . ' ' . $width . 'w';
            }
        }

        return implode(', ', $entries);
    }

    private function wrapSemanticShell(string $bodyContent): string
    {
        $nav = '<header><nav aria-label="Navigation principale">'
            . '<a href="/">Super Siesta</a> · '
            . '<a href="/boutique">Boutique</a> · '
            . '<a href="/showrooms">Showrooms</a> · '
            . '<a href="/blog">Blog</a> · '
            . '<a href="/a-propos">À propos</a> · '
            . '<a href="/contact">Contact</a>'
            . '</nav></header>';

        $footer = '<footer><nav aria-label="Pied de page">'
            . '<a href="/boutique">Boutique</a> · '
            . '<a href="/showrooms">Nos Showrooms</a> · '
            . '<a href="/blog">Conseils &amp; Blog</a> · '
            . '<a href="/a-propos">À propos</a> · '
            . '<a href="/contact">Contact</a> · '
            . '<a href="/mentions-legales">Mentions légales</a>'
            . '</nav></footer>';

        return $nav . $bodyContent . $footer;
    }

    private function buildProductSeoBody(Product $product, string $frontUrl): string
    {
        $html = '<main><h1>' . e($product->name) . '</h1>';
        $description = $this->homeRichText($product->description);
        if ($description !== '') {
            $html .= '<section aria-label="Description du produit">' . $description . '</section>';
        }

        $imagePaths = array_values(array_filter(array_merge(
            [$product->image],
            is_array($product->images) ? $product->images : []
        )));
        foreach ($imagePaths as $imagePath) {
            $imageUrl = $this->seoBodyImageUrl($imagePath, 768);
            if ($imageUrl !== null) {
                $html .= '<img src="' . e($imageUrl) . '" alt="' . e($product->name) . '" width="768" height="768" loading="lazy" decoding="async" />';
            }
        }

        if ($product->sizes->isNotEmpty()) {
            $html .= '<section><h2>Dimensions et prix</h2><table><thead><tr><th>Dimension</th><th>Prix</th></tr></thead><tbody>';
            foreach ($product->sizes as $size) {
                $price = number_format((float) $size->price, 3, ',', ' ');
                $html .= '<tr><td>' . e($size->label) . '</td><td>' . $price . ' DT</td></tr>';
            }
            $html .= '</tbody></table></section>';
        }

        return $html . '</main>';
    }

    private function buildBlogSeoBody(BlogPost $post, string $frontUrl): string
    {
        $html = '<main><article><h1>' . e($post->title) . '</h1>';
        $date = $post->published_at ?? $post->created_at;
        if ($date) {
            $dateValue = $date->toDateString();
            $html .= '<p><time datetime="' . e($dateValue) . '">' . e($date->format('d/m/Y')) . '</time>'
                . ' · Auteur : Super Siesta</p>';
        } else {
            $html .= '<p>Auteur : Super Siesta</p>';
        }

        if ($post->image_url) {
            $imageUrl = $this->seoBodyImageUrl($post->image_url, 768);
            if ($imageUrl !== null) {
                $html .= '<img src="' . e($imageUrl) . '" alt="' . e($post->title) . '" width="768" height="768" loading="lazy" decoding="async" />';
            }
        }

        $content = trim((string) $post->content);
        if ($content === '') {
            $content = trim((string) $post->excerpt);
        }
        foreach (preg_split('/\R{2,}/u', $content, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $paragraph) {
            $html .= '<p>' . nl2br(e(trim($paragraph))) . '</p>';
        }

        return $html . '</article></main>';
    }

    private function buildCategorySeoBody(Categorie $category): string
    {
        $description = $this->homeRichText($category->description);
        $html = '<main><h1>' . e($category->label) . '</h1>';
        if ($description !== '') {
            $html .= '<section>' . $description . '</section>';
        }

        $products = Product::query()
            ->where('categorie', $category->label)
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->with('sizes')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get(['id', 'name', 'slug', 'description']);
        if ($products->isNotEmpty()) {
            $html .= '<section><h2>Produits</h2><ul>';
            foreach ($products as $product) {
                $productSlug = Slug::normalizeExisting((string) $product->slug, (string) $product->name);
                $html .= '<li><a href="/produit/' . e($productSlug) . '">' . e($product->name) . '</a>';
                $productDescription = $this->homeRichText($product->description);
                if ($productDescription !== '') {
                    $html .= '<div>' . $productDescription . '</div>';
                }

                $pricedSizes = $product->sizes->filter(
                    static fn ($size): bool => (float) $size->price > 0
                );
                if ($pricedSizes->isNotEmpty()) {
                    $html .= '<ul>';
                    foreach ($pricedSizes as $size) {
                        $price = number_format((float) $size->price, 3, ',', ' ');
                        $html .= '<li>' . e($size->label) . ' : ' . $price . ' DT</li>';
                    }
                    $html .= '</ul>';
                }
                $html .= '</li>';
            }
            $html .= '</ul></section>';
        }

        return $html . '</main>';
    }

    private function buildBoutiqueSeoBody(string $frontUrl): string
    {
        $html = '<main><h1>Boutique de literie Super Siesta</h1>'
            . '<p>Explorez les matelas, sommiers et accessoires de literie disponibles.</p>';
        $categoryColumns = ['id', 'label', 'updated_at'];
        if (Schema::hasColumn('categories', 'slug')) {
            $categoryColumns[] = 'slug';
        }
        $categories = Categorie::query()->orderBy('sort_order')->get($categoryColumns);
        if ($categories->isNotEmpty()) {
            $html .= '<section><h2>Catégories</h2><ul>';
            foreach ($categories as $category) {
                $categorySlug = $this->categorySlug($category);
                $href = '/boutique/' . $categorySlug;
                $html .= '<li><a href="' . e($href) . '">' . e($category->label) . '</a></li>';
            }
            $html .= '</ul></section>';
        }

        $products = Product::query()
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get(['name', 'slug']);
        $html .= '<section><h2>Produits</h2>' . $this->renderProductLinks($products) . '</section>';

        return $html . '</main>';
    }

    private function renderProductLinks(iterable $products): string
    {
        $items = '';
        foreach ($products as $product) {
            $href = '/produit/' . Slug::normalizeExisting((string) $product->slug, (string) $product->name);
            $items .= '<li><a href="' . e($href) . '">' . e($product->name) . '</a></li>';
        }

        return $items === '' ? '<p>Aucun produit disponible pour le moment.</p>' : '<ul>' . $items . '</ul>';
    }

    private function findCategory(string $requestedSlug): ?Categorie
    {
        $normalizedSlug = Slug::make($requestedSlug);

        return Categorie::query()->get(['id', 'label', 'slug', 'description'])->first(
            function (Categorie $candidate) use ($requestedSlug, $normalizedSlug): bool {
                $candidateSlug = $this->categorySlug($candidate);

                return mb_strtolower($candidateSlug, 'UTF-8') === mb_strtolower($requestedSlug, 'UTF-8')
                    || mb_strtolower($candidateSlug, 'UTF-8') === mb_strtolower($normalizedSlug, 'UTF-8')
                    || mb_strtolower((string) $candidate->label, 'UTF-8') === mb_strtolower($requestedSlug, 'UTF-8');
            }
        );
    }

    private function categorySlug(Categorie $category): string
    {
        $storedSlug = trim((string) $category->slug);
        if ($storedSlug === '') {
            $storedSlug = Slug::make((string) ($category->label ?: $category->id));
        }

        return Slug::normalizeExisting(
            $storedSlug,
            (string) ($category->label ?: $category->id)
        );
    }

    private function buildGammeSeoBody(Gamme $gamme, string $frontUrl): string
    {
        $html = '<main><article><h1>' . e($gamme->name) . '</h1>';
        $description = $this->homeRichText($gamme->description);
        if ($description !== '') {
            $html .= '<section>' . $description . '</section>';
        }
        if ($gamme->cover_image) {
            $imageUrl = $this->seoBodyImageUrl($gamme->cover_image, 768);
            if ($imageUrl !== null) {
                $html .= '<img src="' . e($imageUrl) . '" alt="' . e($gamme->name) . '" width="768" height="768" loading="lazy" decoding="async" />';
            }
        }

        $products = Product::query()
            ->where('gamme', $gamme->name)
            ->whereNotNull('slug')
            ->where('slug', '!=', '')
            ->orderBy('sort_order')
            ->get(['name', 'slug']);
        if ($products->isNotEmpty()) {
            $html .= '<section><h2>Produits de la gamme</h2>' . $this->renderProductLinks($products) . '</section>';
        }

        return $html . '</article></main>';
    }

    private function buildShowroomsSeoBody(string $frontUrl): string
    {
        $showrooms = Showroom::query()->orderBy('sort_order')->get();
        $html = '<main><h1>Nos showrooms Super Siesta</h1>';

        foreach ($showrooms as $showroom) {
            $html .= '<section><h2>' . e($showroom->name) . '</h2>';
            $address = trim(implode(', ', array_filter([$showroom->address, $showroom->city])));
            if ($address !== '') {
                $html .= '<p><strong>Adresse :</strong> ' . e($address) . '</p>';
            }
            if (is_string($showroom->phone) && trim($showroom->phone) !== '') {
                $phone = trim($showroom->phone);
                $html .= '<p><strong>Téléphone :</strong> <a href="tel:' . e($phone) . '">' . e($phone) . '</a></p>';
            }

            $hours = trim((string) ($showroom->opening_hours ?? ''));
            if ($hours === '') {
                $days = $showroom->opening_days;
                if (is_string($days)) {
                    $days = json_decode($days, true);
                }
                if (is_array($days)) {
                    $dayNames = array_is_list($days)
                        ? $days
                        : array_keys(array_filter($days));
                    $timeRange = trim(
                        (string) ($showroom->opening_hours_from ?? '')
                        . ' – '
                        . (string) ($showroom->opening_hours_until ?? ''),
                        ' –'
                    );
                    $hours = implode(', ', array_map('strval', $dayNames));
                    if ($timeRange !== '') {
                        $hours = trim($hours . ' : ' . $timeRange, ' :');
                    }
                }
            }
            if ($hours !== '') {
                $html .= '<p><strong>Horaires :</strong> ' . e($hours) . '</p>';
            }

            if ($showroom->image_url) {
                $imageUrl = $this->seoBodyImageUrl($showroom->image_url, 768);
                if ($imageUrl !== null) {
                    $html .= '<img src="' . e($imageUrl) . '" alt="' . e($showroom->name) . '" width="768" height="768" loading="lazy" decoding="async" />';
                }
            }
            $html .= '</section>';
        }

        if ($showrooms->isEmpty()) {
            $html .= '<p>Les informations des showrooms seront bientôt disponibles.</p>';
        }

        return $html . '</main>';
    }

    private function buildBlogIndexSeoBody(): string
    {
        $posts = BlogPost::published()
            ->orderBy('published_at', 'desc')
            ->get(['title', 'slug', 'excerpt', 'published_at']);
        $html = '<main><h1>Conseils literie et sommeil</h1><ul>';
        foreach ($posts as $post) {
            $href = '/blog/' . Slug::normalizeExisting((string) $post->slug, (string) $post->title);
            $html .= '<li><article><h2><a href="' . e($href) . '">' . e($post->title) . '</a></h2>';
            $excerpt = $this->seoPlainText($post->excerpt);
            if ($excerpt !== '') {
                $html .= '<p>' . e($excerpt) . '</p>';
            }
            $html .= '</article></li>';
        }
        $html .= '</ul></main>';

        return $html;
    }

    private function seoPlainText(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function absoluteSeoImageUrl(string $frontUrl, mixed $path): ?string
    {
        if (!is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        return rtrim($frontUrl, '/') . '/' . ltrim($path, '/');
    }

    private function absoluteOgImageUrl(string $frontUrl, mixed $path): ?string
    {
        if (!is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);
        if (preg_match('#^https?://#i', $path) === 1) {
            $parts = parse_url($path);
            $path = ($parts['path'] ?? '/')
                . (isset($parts['query']) ? '?' . $parts['query'] : '');
        }

        return rtrim($frontUrl, '/') . '/' . ltrim($path, '/');
    }

    private function productionFrontendUrl(): string
    {
        $configuredUrl = trim((string) config('app.frontend_url', ''));
        $parts = parse_url($configuredUrl);
        $host = strtolower($parts['host'] ?? '');

        if (
            ($parts['scheme'] ?? '') === 'https'
            && in_array($host, ['siestaofficiel.com', 'www.siestaofficiel.com'], true)
        ) {
            return 'https://siestaofficiel.com';
        }

        return 'https://siestaofficiel.com';
    }

    private function pageSeoTitle(
        string $routeName,
        ?Product $product,
        ?Categorie $category,
        ?Gamme $gamme,
        ?BlogPost $blogPost
    ): string {
        $brandSuffix = ' | Super Siesta';
        $core = match ($routeName) {
            'seo.home' => 'Matelas et literie en Tunisie : modèles',
            'seo.boutique' => $category
                ? $category->label . ' en Tunisie : modèles et prix'
                : 'Boutique de matelas et literie en Tunisie',
            'seo.categorie' => $category
                ? $category->label . ' en Tunisie : modèles et prix'
                : 'Matelas et literie en Tunisie',
            'seo.produit' => $this->productTitleCore($product),
            'seo.gamme' => 'Gamme ' . ($gamme?->name ?? 'matelas') . ' en Tunisie',
            'seo.blog' => $blogPost?->title ?? 'Conseils sur la literie',
            'seo.blog_index' => 'Conseils literie et sommeil en Tunisie',
            'seo.showrooms' => 'Showrooms Super Siesta en Tunisie : adresses',
            'seo.about' => 'Notre histoire et savoir-faire en literie',
            'seo.contact' => 'Contact et conseils literie en Tunisie',
            default => 'Informations sur la literie en Tunisie',
        };

        return $this->fitSeoTitle($core, $brandSuffix);
    }

    private function productTitleCore(?Product $product): string
    {
        if (!$product) {
            return 'Matelas en Tunisie';
        }

        $name = trim((string) $product->name);
        $category = trim((string) $product->categorie);
        $category = preg_replace('/^matelas(?:\s+|$)/iu', '', $category) ?? $category;

        if ($category !== '') {
            $name = preg_replace('/^matelas\s+/iu', '', $name) ?? $name;
            $name = preg_replace('/[\s,|–-]*' . preg_quote($category, '/') . '$/iu', '', $name) ?? $name;
        }

        $name = trim($name, " \t\n\r\0\x0B-|–");
        $type = $category !== '' ? "Matelas {$category} en Tunisie" : 'Matelas en Tunisie';

        $core = $name === '' ? $type : "{$name} | {$type}";
        if (mb_strlen($core, 'UTF-8') < 35) {
            $core .= ' : caractéristiques et dimensions';
        }

        return $core;
    }

    private function fitSeoTitle(string $core, string $suffix): string
    {
        $core = trim(preg_replace('/\s+/u', ' ', $core) ?? $core);
        $maxCoreLength = 60 - mb_strlen($suffix, 'UTF-8');

        if (mb_strlen($core, 'UTF-8') < 35) {
            $core .= ' : matelas et literie en Tunisie';
        }

        if (mb_strlen($core, 'UTF-8') > $maxCoreLength) {
            $core = $this->truncateSeoText($core, $maxCoreLength);
            if (mb_strlen($core, 'UTF-8') < 35) {
                $core = mb_substr($core, 0, 35, 'UTF-8');
            }
        }

        return $core . $suffix;
    }

    private function pageSeoDescription(
        string $routeName,
        string $description,
        ?Product $product,
        ?Categorie $category,
        ?Gamme $gamme,
        ?BlogPost $blogPost
    ): string {
        $source = $this->homePlainText($description);
        $subject = match ($routeName) {
            'seo.produit' => (string) ($product?->name ?? 'Matelas'),
            'seo.categorie', 'seo.boutique' => (string) ($category?->label ?? 'Boutique de literie'),
            'seo.gamme' => (string) ($gamme?->name ?? 'Matelas'),
            'seo.blog' => (string) ($blogPost?->title ?? 'Article de literie'),
            'seo.blog_index' => 'Conseils literie et sommeil',
            'seo.showrooms' => 'Showrooms Super Siesta',
            'seo.about' => 'À propos de Super Siesta',
            'seo.contact' => 'Contact Super Siesta',
            'seo.home' => 'Super Siesta',
            default => 'Literie Super Siesta',
        };

        if ($source === '') {
            $source = "Découvrez {$subject} chez Super Siesta.";
        } elseif (mb_stripos($source, $subject, 0, 'UTF-8') !== 0) {
            $source = $subject . ' : ' . $source;
        }

        if (mb_strlen($source, 'UTF-8') < 120) {
            $source .= match ($routeName) {
                'seo.produit' => ' Consultez les caractéristiques et dimensions indiquées sur cette fiche produit.',
                'seo.categorie', 'seo.boutique' => ' Parcourez les modèles associés et consultez les informations de chaque fiche.',
                'seo.gamme' => ' Consultez les produits associés et les caractéristiques indiquées pour cette gamme.',
                'seo.blog' => ' Retrouvez dans cet article les informations et conseils présentés sur la literie.',
                'seo.blog_index' => ' Parcourez les articles publiés et les informations qu’ils présentent sur la literie.',
                'seo.showrooms' => ' Consultez les coordonnées et informations affichées pour chaque showroom.',
                'seo.about' => ' Retrouvez sur cette page les informations présentées sur l’entreprise et ses activités.',
                'seo.contact' => ' Retrouvez sur cette page les coordonnées et moyens de contact disponibles.',
                default => ' Découvrez les informations et les produits présentés sur cette page.',
            };
        }

        if (mb_strlen($source, 'UTF-8') < 120) {
            $source .= ' Les détails disponibles sont présentés dans le contenu de cette page.';
        }

        if (mb_strlen($source, 'UTF-8') > 155) {
            $source = $this->truncateSeoText($source, 155);
        }

        return $source;
    }

    private function truncateSeoText(string $value, int $maxLength): string
    {
        $truncated = mb_substr($value, 0, $maxLength, 'UTF-8');
        $lastSpace = mb_strrpos($truncated, ' ', 0, 'UTF-8');

        if ($lastSpace !== false && $lastSpace >= (int) floor($maxLength * 0.7)) {
            $truncated = mb_substr($truncated, 0, $lastSpace, 'UTF-8');
        }

        return rtrim($truncated, " \t\n\r\0\x0B,;:-");
    }

    private function buildCommonJsonLdScript(
        string $siteUrl,
        string $routeName,
        ?Categorie $category,
        ?Product $product,
        ?BlogPost $blogPost,
        ?Gamme $gamme,
        string $pageTitle,
        mixed $existingJsonLd
    ): string {
        $schemas = [];
        if (!$this->containsJsonLdType($existingJsonLd, 'Organization')) {
            $schemas[] = [
                '@type' => 'Organization',
                '@id' => $siteUrl . '/#organization',
                'name' => 'Super Siesta',
                'url' => $siteUrl . '/',
                'email' => 'contact@siestaofficiel.com',
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $siteUrl . '/images/logo.png',
                ],
                'contactPoint' => [
                    '@type' => 'ContactPoint',
                    'contactType' => 'customer service',
                    'email' => 'contact@siestaofficiel.com',
                    'availableLanguage' => ['French', 'Arabic'],
                ],
            ];
        }

        if (!$this->containsJsonLdType($existingJsonLd, 'WebSite')) {
            $schemas[] = [
                '@type' => 'WebSite',
                '@id' => $siteUrl . '/#website',
                'name' => 'Super Siesta',
                'url' => $siteUrl . '/',
                'publisher' => ['@id' => $siteUrl . '/#organization'],
            ];
        }

        $breadcrumbs = $this->buildBreadcrumbSchema(
            $siteUrl,
            $routeName,
            $category,
            $product,
            $blogPost,
            $gamme,
            $pageTitle
        );
        if ($breadcrumbs !== null && !$this->containsJsonLdType($existingJsonLd, 'BreadcrumbList')) {
            $schemas[] = $breadcrumbs;
        }

        if ($schemas === []) {
            return '';
        }

        $json = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $schemas],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );
        if ($json === false) {
            throw new \RuntimeException('Unable to encode common SEO structured data.');
        }

        return "<script type=\"application/ld+json\" data-seo-jsonld-source=\"common\">{$json}</script>";
    }

    private function pageEntityJsonLd(
        string $identifier,
        ?Product $product,
        ?Categorie $category,
        ?BlogPost $blogPost,
        ?Gamme $gamme
    ): ?array {
        $generator = app(\App\Services\SeoJsonLdGenerator::class);

        if ($product) {
            return $generator->generateJsonLd($product, 'Product', $identifier);
        }
        if ($category) {
            return $generator->generateJsonLd($category, 'CollectionPage', $identifier);
        }
        if ($blogPost) {
            return $generator->generateJsonLd($blogPost, 'Article', $identifier);
        }
        if ($gamme) {
            return $generator->generateJsonLd($gamme, 'CollectionPage', $identifier);
        }

        return null;
    }

    private function mergeJsonLdData(mixed $existing, array $newSchema): array
    {
        if (!is_array($existing) || $existing === []) {
            return $newSchema;
        }

        if (isset($existing['@graph']) && is_array($existing['@graph'])) {
            $existing['@graph'][] = $newSchema;
            return $existing;
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [$existing, $newSchema],
        ];
    }

    private function buildBreadcrumbSchema(
        string $siteUrl,
        string $routeName,
        ?Categorie $category,
        ?Product $product,
        ?BlogPost $blogPost,
        ?Gamme $gamme,
        string $pageTitle
    ): ?array {
        if ($routeName === 'seo.home') {
            return null;
        }

        $items = [['name' => 'Accueil', 'url' => $siteUrl . '/']];
        if ($routeName === 'seo.produit') {
            $items[] = ['name' => 'Boutique', 'url' => $siteUrl . '/boutique'];
            $items[] = ['name' => $product?->name ?? 'Produit', 'url' => $siteUrl . '/produit/' . Slug::normalizeExisting((string) $product?->slug, (string) $product?->name)];
        } elseif ($category) {
            $items[] = ['name' => 'Boutique', 'url' => $siteUrl . '/boutique'];
            $items[] = ['name' => $category->label, 'url' => $siteUrl . '/boutique/' . $this->categorySlug($category)];
        } elseif ($routeName === 'seo.blog') {
            $items[] = ['name' => 'Blog', 'url' => $siteUrl . '/blog'];
            $blogSlug = Slug::normalizeExisting(
                (string) $blogPost?->slug,
                (string) $blogPost?->title
            );
            $items[] = ['name' => $blogPost?->title ?? $pageTitle, 'url' => $siteUrl . '/blog/' . $blogSlug];
        } elseif ($routeName === 'seo.gamme') {
            $items[] = ['name' => $gamme?->name ?? $pageTitle, 'url' => $siteUrl . '/gamme/' . Slug::normalizeExisting((string) $gamme?->slug, (string) $gamme?->name)];
        } else {
            $label = match ($routeName) {
                'seo.boutique' => 'Boutique',
                'seo.blog_index' => 'Blog',
                'seo.showrooms' => 'Showrooms',
                'seo.about' => 'À propos',
                'seo.contact' => 'Contact',
                default => $pageTitle,
            };
            $path = match ($routeName) {
                'seo.boutique' => '/boutique',
                'seo.blog_index' => '/blog',
                'seo.showrooms' => '/showrooms',
                'seo.about' => '/a-propos',
                'seo.contact' => '/contact',
                default => '/',
            };
            $items[] = ['name' => $label, 'url' => $siteUrl . $path];
        }

        $listItems = [];
        foreach ($items as $index => $item) {
            $listItems[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $listItems,
        ];
    }

    private function containsJsonLdType(mixed $data, string $type): bool
    {
        if (!is_array($data)) {
            return false;
        }

        $types = $data['@type'] ?? [];
        if (is_string($types) && $types === $type) {
            return true;
        }
        if (is_array($types) && in_array($type, $types, true)) {
            return true;
        }

        foreach ($data as $value) {
            if ($this->containsJsonLdType($value, $type)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeJsonLdData(mixed $data, ?string $siteUrl = null): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        $types = $data['@type'] ?? [];
        $types = is_string($types) ? [$types] : (is_array($types) ? $types : []);
        if (array_intersect($types, ['Organization', 'Brand', 'WebSite'])) {
            $data['name'] = 'Super Siesta';
        }
        if (array_intersect($types, ['Organization', 'ContactPoint'])) {
            $data['email'] = 'contact@siestaofficiel.com';
        }
        if (in_array('Product', $types, true)) {
            unset($data['aggregateRating'], $data['review']);
        }
        if (in_array('Offer', $types, true)) {
            unset($data['availability'], $data['priceValidUntil']);
            if (!isset($data['price']) || !is_numeric($data['price']) || (float) $data['price'] <= 0) {
                return null;
            }
            $data['priceCurrency'] = 'TND';
            $data['seller'] ??= [
                '@type' => 'Organization',
                'name' => 'Super Siesta',
                'url' => 'https://siestaofficiel.com/',
            ];
        }

        foreach ($data as $key => $value) {
            if (in_array($key, ['image', 'logo'], true) && is_string($value)) {
                $value = $this->absoluteOgImageUrl($siteUrl ?? 'https://siestaofficiel.com', $value);
            } elseif (
                in_array($key, ['url', '@id'], true)
                && is_string($value)
                && $this->isCanonicalSiteUrl($value)
            ) {
                $parts = parse_url($value);
                $value = ($siteUrl ?? 'https://siestaofficiel.com')
                    . ($parts['path'] ?? '/')
                    . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
            }

            $normalized = $this->normalizeJsonLdData($value, $siteUrl);
            if ($normalized === null) {
                unset($data[$key]);
            } else {
                $data[$key] = $normalized;
            }
        }

        return $data;
    }

    private function isCanonicalSiteUrl(string $value): bool
    {
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        return $host === 'siestaofficiel.com'
            || $host === 'www.siestaofficiel.com'
            || str_ends_with($host, '.siestaofficiel.com');
    }

    private function containsFaqPageSchema(mixed $data): bool
    {
        if (!is_array($data)) {
            return false;
        }

        $type = $data['@type'] ?? null;
        if ($type === 'FAQPage' || (is_array($type) && in_array('FAQPage', $type, true))) {
            return true;
        }

        foreach ($data as $value) {
            if ($this->containsFaqPageSchema($value)) {
                return true;
            }
        }

        return false;
    }

    private function buildHomeContent(string $frontUrl, array $seoContent): string
    {
        $apiProducts = Product::query()
            ->with('sizes')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->limit(15)
            ->get(['id', 'name', 'slug', 'categorie', 'fermete', 'gamme', 'badge', 'image']);
        $products = $apiProducts
            ->filter(fn (Product $product): bool => $product->sizes->isNotEmpty())
            ->values();
        $heroSlide = HeroSlide::active()->orderBy('sort_order')->first();
        $favoritePosts = BlogPost::published()
            ->where('is_favorite', true)
            ->orderBy('sort_order')
            ->orderBy('published_at', 'desc')
            ->limit(3)
            ->get(['title', 'slug', 'category']);
        $blogPosts = BlogPost::published()
            ->orderBy('sort_order')
            ->orderBy('published_at', 'desc')
            ->limit(6)
            ->get(['title', 'slug', 'excerpt', 'category']);
        $categories = Categorie::query()->orderBy('sort_order', 'asc')->get(['label', 'description']);
        $gammes = collect($seoContent['ranges'] ?? [])->take(20);
        $dimensions = Dimension::query()
            ->orderBy('sort_order', 'asc')
            ->orderBy('label', 'asc')
            ->get(['label', 'is_standard']);
        $settings = Setting::query()
            ->whereIn('key', ['trust_badges', 'promo_cards'])
            ->pluck('value', 'key');

        $trustBadges = json_decode((string) ($settings['trust_badges'] ?? ''), true);
        if (!is_array($trustBadges) || !array_is_list($trustBadges) || $trustBadges === []) {
            $trustBadges = [];
        }
        $trustBadges = array_values(array_filter($trustBadges, 'is_array'));

        $promoCards = json_decode((string) ($settings['promo_cards'] ?? ''), true);
        $promo = is_array($promoCards) && array_is_list($promoCards) && isset($promoCards[0]) && is_array($promoCards[0])
            ? $promoCards[0]
            : [
                'badge' => 'OFFRE LIMITÉE',
                'title' => "Jusqu'à -20% sur les top modèles",
                'description' => 'Profitez de nos offres du moment sur les matelas disponibles.',
                'link_text' => "Profiter de l'offre",
                'link_url' => '/boutique',
            ];
        $promoBadgeValue = is_scalar($promo['badge'] ?? null) ? (string) $promo['badge'] : 'OFFRE LIMITÉE';
        if ($promoBadgeValue === '' || in_array($promoBadgeValue, ['OFFRE LIMITÉE', 'OFFRE'], true)) {
            $promoBadgeValue = 'OFFRE LIMITÉE';
        }
        $promoBadge = $this->homeText($promoBadgeValue);
        $promoTitle = $this->homeText($promo['title'] ?? '');
        $promoDescriptionValue = is_scalar($promo['description'] ?? null) ? (string) $promo['description'] : '';
        $promoDescription = $this->homeText($promoDescriptionValue);
        $promoLinkTextValue = is_scalar($promo['link_text'] ?? null) ? (string) $promo['link_text'] : '';
        if ($promoLinkTextValue === '') {
            $promoLinkTextValue = "Profiter de l'offre";
        }
        $promoLinkText = $promoLinkTextValue;

        $renderSeoBlock = function (array $block, string $heading = 'h2') use ($frontUrl): string {
            $title = $this->homeText($block['title'] ?? '');
            $body = $this->homeRichText($block['body'] ?? '');
            $cta = $this->homeAnchor(
                $this->homeHref($frontUrl, $block['cta_url'] ?? '/boutique'),
                $block['cta_label'] ?? ''
            );
            $markup = '';
            if ($title !== '') {
                $markup .= '<' . $heading . '>' . $title . '</' . $heading . '>';
            }
            if ($body !== '') {
                $markup .= $body;
            }
            if ($cta !== '') {
                $markup .= '<p>' . $cta . '</p>';
            }
            return $markup;
        };
        $renderSeoSection = static fn (array $block, string $heading = 'h2'): string =>
            '<section>' . $renderSeoBlock($block, $heading) . '</section>';

        $html = '<main>';
        if ($heroSlide) {
            $heroContent = '';
            $heroTitle = $this->homeText($heroSlide->title);
            $heroSubtitle = $this->homeText($heroSlide->subtitle);
            if ($heroTitle !== '') {
                $heroContent .= '<h2>' . $heroTitle . '</h2>';
            }
            if ($heroSubtitle !== '') {
                $heroContent .= '<p>' . $heroSubtitle . '</p>';
            }
            $heroCta = $heroSlide->cta_text && $heroSlide->cta_link
                ? $this->homeAnchor(
                    $this->normalizeHomeHref($frontUrl, $heroSlide->cta_link),
                    $heroSlide->cta_text
                )
                : '';
            if ($heroCta !== '') {
                $heroContent .= '<p>' . $heroCta . '</p>';
            }
            if ($heroContent !== '') {
                $html .= '<section>' . $heroContent . '</section>';
            }
        }

        $html .= $renderSeoSection($seoContent['blocks']['presentation'], 'h1');

        if ($favoritePosts->isNotEmpty()) {
            $favoriteItems = '';
            foreach ($favoritePosts as $post) {
                $postHref = $post->slug
                    ? $this->homeHref($frontUrl, '/blog/' . Slug::normalizeExisting((string) $post->slug, (string) $post->title))
                    : null;
                $categoryText = $this->homeText($post->category ?: 'Article');
                $postLink = $this->homeAnchor($postHref, $post->title);
                $favoriteItems .= '<li>';
                if ($categoryText !== '') {
                    $favoriteItems .= '<span>' . $categoryText . '</span>';
                }
                if ($postLink !== '') {
                    $favoriteItems .= ' ' . $postLink;
                }
                $favoriteItems .= '</li>';
            }
            $html .= '<section><h2>Nos conseils</h2><ul>' . $favoriteItems . '</ul><p>' . $this->homeAnchor(
                $this->homeHref($frontUrl, '/blog'),
                'Voir tous les articles →'
            ) . '</p></section>';
        }

        $renderProducts = function ($items) use ($frontUrl, $seoContent): string {
            if ($items->isEmpty()) {
                return '';
            }

            $markup = '<ul>';
            foreach ($items as $product) {
                $productHref = $product->slug
                    ? $this->homeHref($frontUrl, '/produit/' . $product->slug)
                    : null;
                $categoryText = $this->homeText($product->categorie);
                $productLink = $this->homeAnchor($productHref, $product->name);
                $markup .= '<li>';
                if ($categoryText !== '') {
                    $markup .= '<span>' . $categoryText . '</span> ';
                }
                $markup .= $productLink;
                $displayGamme = $seoContent['range_names'][$product->gamme] ?? $product->gamme;
                foreach ([$product->badge, $product->fermete, $displayGamme] as $productLabel) {
                    $labelText = $this->homeText($productLabel);
                    if ($labelText !== '') {
                        $markup .= ' <span>' . $labelText . '</span>';
                    }
                }
                $markup .= '</li>';
            }

            return $markup . '</ul>';
        };

        $html .= '<section><span>Nos Gammes</span><h2>Choisissez votre matelas</h2>'
            . '<p>Sélectionnez le format souhaité et commandez en quelques clics</p>'
            . $renderProducts($products)
            . '</section>';

        if ($gammes->isNotEmpty()) {
            $gammeItems = '';
            foreach ($gammes->take(5) as $gamme) {
                $sourceName = (string) ($gamme['source_name'] ?? '');
                $displayName = (string) ($gamme['display_name'] ?? '');
                if ($this->homeText($displayName) === '') {
                    continue;
                }
                $matchingProducts = $apiProducts->filter(
                    fn (Product $product): bool => ($product->gamme ?: '') === $sourceName
                );
                $matchedProduct = $matchingProducts->count() === 1 ? $matchingProducts->first() : null;
                $gammeHref = $matchedProduct && $matchedProduct->slug
                    ? $this->homeHref($frontUrl, '/produit/' . $matchedProduct->slug)
                    : $this->homeHref($frontUrl, '/boutique', ['gamme' => $sourceName]);
                $gammeItems .= '<li>' . $this->homeAnchor($gammeHref, $displayName) . '</li>';
            }
            if ($gammeItems !== '') {
                $html .= '<section><ul>' . $gammeItems . '</ul></section>';
            }
        }

        $trustBadgeItems = '';
        foreach ($trustBadges as $badge) {
            $title = $this->homeText($badge['title'] ?? '');
            $subtitle = $this->homeText($badge['sub'] ?? '');
            if ($title === '' && $subtitle === '') {
                continue;
            }
            $trustBadgeItems .= '<li>';
            if ($title !== '') {
                $trustBadgeItems .= '<strong>' . $title . '</strong>';
            }
            if ($subtitle !== '') {
                $trustBadgeItems .= '<p>' . $subtitle . '</p>';
            }
            $trustBadgeItems .= '</li>';
        }
        if ($trustBadgeItems !== '') {
            $html .= '<section><ul>' . $trustBadgeItems . '</ul></section>';
        }

        $html .= $renderSeoSection($seoContent['blocks']['brand']);

        $standardDimensions = $dimensions->where('is_standard', true)->pluck('label')->all();
        $allDimensionLabels = $dimensions->pluck('label')->all();
        $visibleDimensions = $standardDimensions ?: array_slice($allDimensionLabels, 0, 3);
        $availableDimensions = $apiProducts
            ->flatMap(fn (Product $product) => $product->sizes->pluck('label'))
            ->unique()
            ->all();
        $dimensionItems = '';
        foreach ($visibleDimensions as $label) {
            $labelText = $this->homeText($label);
            if ($labelText === '') {
                continue;
            }
            $isStandard = in_array($label, $standardDimensions, true);
            $isAvailable = in_array($label, $availableDimensions, true);
            $modelsCount = $isAvailable
                ? $apiProducts->filter(fn (Product $product): bool => $product->sizes->contains('label', $label))->count()
                : 0;
            $dimensionItems .= '<li>' . $labelText;
            if ($isAvailable) {
                $dimensionItems .= ' <span>' . ($isStandard ? 'Standard' : 'Spéciale') . '</span>'
                    . ' <span>' . $modelsCount . ' modèles</span>';
            }
            $dimensionItems .= '</li>';
        }
        $html .= '<section><span>Guide rapide</span><h2>Choisissez votre dimension</h2>'
            . '<p>Sélectionnez la taille de votre matelas pour voir les modèles disponibles</p>'
            . ($dimensionItems !== '' ? '<ul>' . $dimensionItems . '</ul>' : '')
            . '</section>';

        $threeDFeatures = '';
        foreach ($trustBadges as $badge) {
            $featureTitle = $this->homeText($badge['title'] ?? '');
            if ($featureTitle !== '') {
                $threeDFeatures .= '<li>' . $featureTitle . '</li>';
            }
        }
        $html .= '<section><h2>Expérience 3D Interactive</h2>'
            . ($threeDFeatures !== '' ? '<ul>' . $threeDFeatures . '</ul>' : '')
            . '</section>';

        $categoryItems = '';
        foreach ($categories as $category) {
            $categoryLabel = $this->homeText($category->label);
            if ($categoryLabel === '') {
                continue;
            }
            $categoryHref = $this->homeHref($frontUrl, '/boutique', ['categorie' => $category->label]);
            $categoryItems .= '<li><h3>' . $this->homeAnchor($categoryHref, $category->label) . '</h3>';
            $categoryDescription = $this->homeText($category->description);
            if ($categoryDescription !== '') {
                $categoryItems .= '<p>' . $categoryDescription . '</p>';
            }
            $categoryItems .= '</li>';
        }
        $html .= '<section><span>Collections</span><h2>Nos Collections</h2>';
        if ($categoryItems !== '') {
            $html .= '<ul>' . $categoryItems . '</ul>';
        } elseif ($categories->isEmpty()) {
            $html .= '<p>Aucune collection disponible</p>';
        }
        $html .= '</section>';

        $html .= $renderSeoSection($seoContent['blocks']['guide']);

        $html .= '<section><span>Populaires</span><h2>Best Sellers</h2>'
            . '<p>' . $this->homeAnchor($this->homeHref($frontUrl, '/boutique'), 'Voir tout') . '</p>'
            . $renderProducts($products->take(6))
            . '</section>';

        $html .= $renderSeoSection($seoContent['blocks']['prices']);

        $medicoBlock = $seoContent['blocks']['medico'] ?? null;
        $medicoFacts = $seoContent['facts']['medico'] ?? null;
        if (is_array($medicoBlock) && is_array($medicoFacts)) {
            $medicoProduct = $apiProducts->firstWhere('slug', $medicoFacts['slug'] ?? null);
            $medicoImage = $medicoProduct?->image;
            if (is_string($medicoImage) && $medicoImage !== '' && !str_starts_with($medicoImage, 'http')) {
                $medicoImage = $frontUrl . '/' . ltrim($medicoImage, '/');
            }
            $medicoContent = $renderSeoBlock($medicoBlock);
            $medicoMediaUrl = $this->seoBodyImageUrl($medicoImage, 768);
            $medicoImageMarkup = $medicoMediaUrl !== null
                ? '<img src="' . e($medicoMediaUrl) . '" alt="' . e($medicoFacts['image_alt'] ?? '') . '" width="768" height="768" loading="lazy" decoding="async" />'
                : '';
            $html .= '<section><div>' . $medicoImageMarkup . '<div>'
                . $medicoContent . '</div></div></section>';
        }

        $promoContent = $promoBadge !== '' ? '<span>' . $promoBadge . '</span>' : '';
        if ($promoTitle !== '') {
            $promoContent .= '<h2>' . $promoTitle . '</h2>';
        }
        if ($promoDescription !== '') {
            $promoContent .= '<p>' . $promoDescription . '</p>';
        }
        $promoHref = $this->normalizeHomeHref($frontUrl, $promo['link_url'] ?? '/boutique');
        $promoLink = $this->homeAnchor($promoHref, $promoLinkText);
        if ($promoLink !== '') {
            $promoContent .= '<p>' . $promoLink . '</p>';
        }
        if ($promoContent !== '') {
            $html .= '<section>' . $promoContent . '</section>';
        }

        $reviewAverage = Review::query()->where('is_published', true)->avg('rating');
        $reviewRatingText = $reviewAverage === null
            ? null
            : rtrim(rtrim(number_format(round((float) $reviewAverage, 1), 1, '.', ''), '0'), '.');
        $reviews = Review::query()
            ->where('is_published', true)
            ->latest()
            ->take(10)
            ->get(['name', 'city', 'message', 'rating'])
            ->take(3);
        $reviewItems = '';
        foreach ($reviews as $review) {
            $reviewMessage = $this->homeText($review->message);
            $reviewName = $this->homeText($review->name);
            $reviewCity = $this->homeText($review->city);
            $reviewItems .= '<li>';
            if ($reviewMessage !== '') {
                $reviewItems .= '<p>"' . $reviewMessage . '"</p>';
            }
            if ($reviewName !== '') {
                $reviewItems .= '<p>' . $reviewName . '</p>';
            }
            if ($reviewCity !== '') {
                $reviewItems .= '<p>' . $reviewCity . '</p>';
            }
            $reviewItems .= '</li>';
        }
        $html .= '<section><span>Témoignages</span><h2>Ce que disent nos clients</h2>';
        if ($reviewRatingText !== null) {
            $html .= '<p>' . $reviewRatingText . '/5</p>';
        }
        if ($reviewItems !== '') {
            $html .= '<ul>' . $reviewItems . '</ul>';
        } else {
            $html .= '<p>Aucun avis pour le moment.</p>';
        }
        $html .= '</section>';

        if ($blogPosts->isNotEmpty()) {
            $blogItems = '';
            foreach ($blogPosts as $post) {
                $postHref = $post->slug
                    ? $this->homeHref($frontUrl, '/blog/' . Slug::normalizeExisting((string) $post->slug, (string) $post->title))
                    : null;
                $categoryText = $this->homeText($post->category);
                $postTitle = $this->homeAnchor($postHref, $post->title);
                $excerpt = $this->homeText($post->excerpt);
                $articleLink = $this->homeAnchor($postHref, "Lire l'article");
                if ($categoryText === '' && $postTitle === '' && $excerpt === '' && $articleLink === '') {
                    continue;
                }
                $blogItems .= '<li>';
                if ($categoryText !== '') {
                    $blogItems .= '<span>' . $categoryText . '</span>';
                }
                if ($postTitle !== '') {
                    $blogItems .= '<h3>' . $postTitle . '</h3>';
                }
                if ($excerpt !== '') {
                    $blogItems .= '<p>' . $excerpt . '</p>';
                }
                if ($articleLink !== '') {
                    $blogItems .= '<p>' . $articleLink . '</p>';
                }
                $blogItems .= '</li>';
            }
            if ($blogItems !== '') {
                $html .= '<section><span>Conseils &amp; Sommeil</span><h2>Derniers Conseils &amp; Actualités</h2>'
                    . '<p>' . $this->homeAnchor($this->homeHref($frontUrl, '/blog'), 'Tous les articles') . '</p>'
                    . '<ul>' . $blogItems . '</ul></section>';
            }
        }

        $html .= '<section><h2>Restez informé de nos offres</h2>'
            . '<p>Inscrivez-vous à notre newsletter et recevez nos meilleures promotions.</p></section>';

        $html .= $renderSeoSection($seoContent['blocks']['showrooms']);
        $faqItems = '';
        foreach ($seoContent['faq'] as $item) {
            $question = $this->homeText($item['question'] ?? '');
            $answer = $this->homeRichText($item['answer'] ?? '');
            if ($question === '' || $answer === '') {
                continue;
            }
            $faqItems .= '<details><summary><h3>' . $question . '</h3></summary>' . $answer . '</details>';
        }
        $faqTitle = $this->homeText($seoContent['blocks']['faq_title'] ?? '');
        if ($faqTitle !== '' && $faqItems !== '') {
            $html .= '<section><h2>' . $faqTitle . '</h2>' . $faqItems . '</section>';
        }

        return $html . '</main>';
    }

    private function homeText(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = (string) $value;
        return trim($text) === '' ? '' : e($text);
    }

    private function homeRichText(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $text = (string) $value;
        if (trim($text) === '') {
            return '';
        }
        if (!preg_match('/<\/?[a-z][^>]*>/i', $text)) {
            return '<p>' . e($text) . '</p>';
        }

        return app(\App\Services\HomeSeoContentValidator::class)->sanitizeForDisplay($text);
    }

    private function homePlainText(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function homeAnchor(?string $href, mixed $text): string
    {
        $escapedText = $this->homeText($text);
        if ($escapedText === '') {
            return '';
        }

        return $href === null
            ? $escapedText
            : '<a href="' . e($href) . '">' . $escapedText . '</a>';
    }

    private function homeHref(string $frontUrl, string $path, array $query = []): string
    {
        $segments = explode('/', trim($path, '/'));
        $encodedSegments = array_map(
            static fn (string $segment): string => rawurlencode(rawurldecode($segment)),
            $segments
        );
        $href = rtrim($frontUrl, '/') . '/' . implode('/', $encodedSegments);
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $queryString === '' ? $href : $href . '?' . $queryString;
    }

    private function normalizeHomeHref(string $frontUrl, mixed $target): ?string
    {
        if (!is_string($target) || trim($target) === '') {
            return null;
        }

        $parts = parse_url(trim($target));
        if ($parts === false) {
            return null;
        }

        $hasAuthority = isset($parts['scheme']) || isset($parts['host']);
        if ($hasAuthority) {
            if (
                !isset($parts['host'])
                || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || isset($parts['user'])
                || isset($parts['pass'])
            ) {
                return null;
            }

            $frontHost = parse_url($frontUrl, PHP_URL_HOST);
            if (is_string($frontHost) && strtolower($frontHost) === strtolower($parts['host'])) {
                $origin = rtrim($frontUrl, '/');
            } else {
                $origin = strtolower($parts['scheme']) . '://' . $parts['host'];
                if (isset($parts['port'])) {
                    $origin .= ':' . $parts['port'];
                }
            }
        } else {
            $origin = rtrim($frontUrl, '/');
        }

        $path = $parts['path'] ?? '/';
        $segments = explode('/', trim($path, '/'));
        if (in_array('.', $segments, true) || in_array('..', $segments, true)) {
            return null;
        }
        $encodedSegments = array_map(
            static fn (string $segment): string => rawurlencode(rawurldecode($segment)),
            $segments
        );
        $href = $origin . '/' . implode('/', $encodedSegments);

        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
        }
        $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($queryString !== '') {
            $href .= '?' . $queryString;
        }
        if (isset($parts['fragment'])) {
            $href .= '#' . rawurlencode(rawurldecode($parts['fragment']));
        }

        return preg_match('/[^\x21-\x7E]/', $href) ? null : $href;
    }

    /**
     * Build a JSON-LD ItemList containing every showroom as a FurnitureStore.
     * Cached for 10 minutes to avoid querying the showroom table on every bot hit.
     */
    protected function buildShowroomsJsonLd(string $frontUrl): string
    {
        $showrooms = Cache::remember('seo_render:showrooms_list', 600, function () {
            return \App\Models\Showroom::orderBy('sort_order')->get();
        });

        if ($showrooms->isEmpty()) {
            return '';
        }

        $storageUrl = rtrim(config('app.url'), '/') . '/storage';

        $items = [];
        $position = 0;

        foreach ($showrooms as $sr) {
            $position++;

            $imageUrl = null;
            if (!empty($sr->image_url)) {
                $imageUrl = $sr->image_url;
                if (!str_starts_with($imageUrl, 'http')) {
                    $imageUrl = $storageUrl . '/' . ltrim($imageUrl, '/');
                }
            }

            $business = ShowroomStructuredData::build(
                $sr,
                "{$frontUrl}/showrooms",
                $imageUrl
            );

            $items[] = [
                '@type'    => 'ListItem',
                'position' => $position,
                'item'     => $business,
            ];
        }

        $itemList = [
            '@context'        => 'https://schema.org',
            '@type'           => 'ItemList',
            'name'            => 'Nos Showrooms — Super Siesta',
            'numberOfItems'   => count($items),
            'itemListElement' => $items,
        ];

        $json = json_encode(
            $itemList,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        );

        return "<script type=\"application/ld+json\">{$json}</script>";
    }
} 