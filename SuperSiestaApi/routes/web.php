<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use App\Models\BlogPost;
use App\Models\Categorie;
use App\Models\Gamme;
use App\Models\Product;
use App\Models\SeoMeta;
use App\Http\Controllers\SeoRenderController;
use App\Http\Controllers\Api\SeoRouteCheckController;
use App\Support\Slug;

Route::get('/_internal/seo-route-check', SeoRouteCheckController::class)
    ->name('seo.route-check');

Route::get('/', [SeoRenderController::class, 'render'])->name('seo.home');

/**
 * Serve robots.txt dynamically with Access-Control-Allow-Origin header
 * to allow frontend dashboard to fetch it without CORS issues.
 */
Route::get('/robots.txt', function (Request $request) {
    $path = public_path('robots.txt');
    // If a custom robots file is stored in public, use it. Otherwise serve standard fallback.
    $frontUrl = rtrim(env('FRONTEND_URL') ?: $request->getSchemeAndHttpHost(), '/');
    $content = file_exists($path) ? file_get_contents($path) : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /admin/*\n\nSitemap: {$frontUrl}/sitemap.xml";
    
    return Response::make($content, 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
    ]);
});

/**
 * Serve sitemap.xml dynamically with Access-Control-Allow-Origin header.
 * Builds the sitemap from indexable SeoMeta records and public-page fallbacks.
 */
Route::get('/sitemap.xml', function (Request $request) {
    $allEntries = SeoMeta::query()->get();
    $entries = $allEntries->filter(
        static fn (SeoMeta $entry): bool => $entry->is_active
            && !preg_match('/\bnoindex\b/i', (string) $entry->meta_robots)
    )->values();
    $isRouteSlug = static fn (string $slug): bool => Slug::isValid($slug);
    $frontUrl = rtrim(env('FRONTEND_URL', $request->getSchemeAndHttpHost()), '/');
    $seenLocations = [];

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    // Defaults are only added when no SeoMeta record exists at all.
    $hasHomeEntry = $allEntries->contains(
        static fn (SeoMeta $entry): bool => $entry->page_identifier === 'home'
    );
    $hasShowroomsEntry = $allEntries->contains(
        static fn (SeoMeta $entry): bool => $entry->page_identifier === 'showrooms'
    );

    // Add default home page only if no custom "home" entry is configured in DB
    if (!$hasHomeEntry) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$frontUrl}/</loc>\n";
        $xml .= "    <priority>1.0</priority>\n";
        $xml .= "    <changefreq>daily</changefreq>\n";
        $xml .= "  </url>\n";
    }

    if (!$hasShowroomsEntry) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$frontUrl}/showrooms</loc>\n";
        $xml .= "    <priority>0.8</priority>\n";
        $xml .= "    <changefreq>weekly</changefreq>\n";
        $xml .= "  </url>\n";
    }

    $defaultStaticPages = [
        'boutique' => ['priority' => '0.9', 'changefreq' => 'daily'],
        'blog' => ['priority' => '0.8', 'changefreq' => 'weekly'],
        'a-propos' => ['priority' => '0.5', 'changefreq' => 'monthly'],
        'contact' => ['priority' => '0.6', 'changefreq' => 'monthly'],
    ];
    foreach ($defaultStaticPages as $pageIdentifier => $settings) {
        if ($allEntries->contains(
            static fn (SeoMeta $entry): bool => $entry->page_identifier === $pageIdentifier
        )) {
            continue;
        }

        $loc = htmlspecialchars("{$frontUrl}/{$pageIdentifier}", ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$loc}</loc>\n";
        $xml .= "    <priority>{$settings['priority']}</priority>\n";
        $xml .= "    <changefreq>{$settings['changefreq']}</changefreq>\n";
        $xml .= "  </url>\n";
    }

    $categoriesBySlug = null;

    foreach ($entries as $entry) {
        if ($entry->page_identifier === 'global') {
            continue;
        }
        if ($entry->page_identifier === 'faq') {
            continue;
        }
        if (str_starts_with($entry->page_identifier, 'product_')) {
            continue;
        }
        if (str_starts_with($entry->page_identifier, 'gamme_')) {
            continue;
        }
        // Skip individual showroom entries — they all map to /showrooms
        // and would create duplicate <url> entries. The page-level entry
        // "showrooms" already covers the unique /showrooms URL.
        if (str_starts_with($entry->page_identifier, 'showroom_')) {
            continue;
        }

        $path = $entry->page_identifier;
        $query = [];
        $entityUpdatedAt = null;
        if ($path === 'home') {
            $path = '';
        } elseif (str_starts_with($path, 'categorie_')) {
            $categorySlug = substr($path, 10);
            if ($categoriesBySlug === null) {
                $categoryColumns = ['id', 'label', 'updated_at'];
                if (Schema::hasColumn('categories', 'slug')) {
                    $categoryColumns[] = 'slug';
                }

                $categoriesBySlug = Categorie::query()
                    ->get($categoryColumns)
                    ->keyBy(static function (Categorie $category): string {
                        $label = (string) ($category->label ?: $category->id);
                        $storedSlug = trim((string) $category->slug);

                        return Slug::normalizeExisting(
                            $storedSlug !== '' ? $storedSlug : Slug::make($label),
                            $label
                        );
                    });
            }
            $category = $categoriesBySlug->get($categorySlug);
            if (!$isRouteSlug($categorySlug) || !$category) {
                continue;
            }
            $entityUpdatedAt = $category->updated_at;
            $path = 'boutique/' . $categorySlug;
        } elseif (str_starts_with($path, 'showroom_')) {
            $path = 'showrooms';
        } elseif (str_starts_with($path, 'blog_')) {
            $postSlug = substr($path, 5);
            $post = $isRouteSlug($postSlug)
                ? BlogPost::published()->where('slug', $postSlug)->first(['slug', 'updated_at'])
                : null;
            if (!$post) {
                continue;
            }
            $entityUpdatedAt = $post->updated_at;
            $path = 'blog/' . $postSlug;
        } elseif (!in_array($path, ['home', 'boutique', 'blog', 'a-propos', 'contact', 'showrooms'], true)) {
            continue;
        }

        $priority = $entry->page_identifier === 'home' ? '1.0' : ($entry->priority ?? '0.8');
        $changefreq = $entry->changefreq ?? 'weekly';
        $loc = $frontUrl . '/' . ltrim($path, '/');
        if ($query !== []) {
            $loc .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        if (isset($seenLocations[$loc])) {
            continue;
        }
        $seenLocations[$loc] = true;

        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
        $lastmod = $entityUpdatedAt ?? $entry->updated_at;
        if ($lastmod) {
            $xml .= "    <lastmod>" . e($lastmod->toAtomString()) . "</lastmod>\n";
        }
        $xml .= "    <priority>{$priority}</priority>\n";
        $xml .= "    <changefreq>{$changefreq}</changefreq>\n";
        $xml .= "  </url>\n";
    }

    $categoryColumns = ['id', 'label', 'updated_at'];
    if (Schema::hasColumn('categories', 'slug')) {
        $categoryColumns[] = 'slug';
    }
    foreach (Categorie::query()->orderBy('sort_order')->get($categoryColumns) as $category) {
        $label = (string) ($category->label ?: $category->id);
        $storedSlug = trim((string) $category->slug);
        $categorySlug = Slug::normalizeExisting(
            $storedSlug !== '' ? $storedSlug : Slug::make($label),
            $label
        );
        if (!$isRouteSlug($categorySlug)) {
            continue;
        }

        $categorySeoMeta = $allEntries->firstWhere('page_identifier', 'categorie_' . $categorySlug)
            ?? ($storedSlug !== '' ? $allEntries->firstWhere('page_identifier', 'categorie_' . $storedSlug) : null);
        if ($categorySeoMeta && (
            !$categorySeoMeta->is_active
            || preg_match('/\bnoindex\b/i', (string) $categorySeoMeta->meta_robots)
        )) {
            continue;
        }

        $loc = $frontUrl . '/boutique/' . $categorySlug;
        if (isset($seenLocations[$loc])) {
            continue;
        }
        $seenLocations[$loc] = true;

        $xml .= "  <url>\n";
        $xml .= '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
        if ($category->updated_at) {
            $xml .= "    <lastmod>" . e($category->updated_at->toAtomString()) . "</lastmod>\n";
        }
        $xml .= '    <priority>' . ($categorySeoMeta->priority ?? '0.8') . "</priority>\n";
        $xml .= '    <changefreq>' . ($categorySeoMeta->changefreq ?? 'weekly') . "</changefreq>\n";
        $xml .= "  </url>\n";
    }

    foreach (BlogPost::published()->get(['title', 'slug', 'updated_at']) as $post) {
        $postSlug = Slug::normalizeExisting((string) $post->slug, (string) $post->title);
        if (!$isRouteSlug($postSlug)) {
            continue;
        }

        $postSeoMeta = $allEntries->firstWhere('page_identifier', 'blog_' . $postSlug)
            ?? $allEntries->firstWhere('page_identifier', 'blog_' . $post->slug);
        if ($postSeoMeta && (
            !$postSeoMeta->is_active
            || preg_match('/\bnoindex\b/i', (string) $postSeoMeta->meta_robots)
        )) {
            continue;
        }

        $loc = $frontUrl . '/blog/' . $postSlug;
        if (isset($seenLocations[$loc])) {
            continue;
        }
        $seenLocations[$loc] = true;

        $xml .= "  <url>\n";
        $xml .= '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
        if ($post->updated_at) {
            $xml .= "    <lastmod>" . e($post->updated_at->toAtomString()) . "</lastmod>\n";
        }
        $xml .= '    <priority>' . ($postSeoMeta->priority ?? '0.7') . "</priority>\n";
        $xml .= '    <changefreq>' . ($postSeoMeta->changefreq ?? 'weekly') . "</changefreq>\n";
        $xml .= "  </url>\n";
    }

    foreach (Product::query()->get(['slug', 'name', 'updated_at']) as $product) {
        $productSlug = Slug::normalizeExisting((string) $product->slug, (string) $product->name);
        if (!$isRouteSlug($productSlug)) {
            continue;
        }

        $productSeoMeta = $allEntries->firstWhere('page_identifier', 'product_' . $productSlug)
            ?? $allEntries->firstWhere('page_identifier', 'product_' . $product->slug);
        if ($productSeoMeta && (
            !$productSeoMeta->is_active
            || preg_match('/\bnoindex\b/i', (string) $productSeoMeta->meta_robots)
        )) {
            continue;
        }

        $rawLoc = $frontUrl . '/produit/' . $productSlug;
        if (isset($seenLocations[$rawLoc])) {
            continue;
        }
        $seenLocations[$rawLoc] = true;
        $loc = htmlspecialchars($rawLoc, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$loc}</loc>\n";
        if ($product->updated_at) {
            $xml .= "    <lastmod>" . e($product->updated_at->toAtomString()) . "</lastmod>\n";
        }
        $xml .= '    <priority>' . ($productSeoMeta->priority ?? '0.5') . "</priority>\n";
        $xml .= '    <changefreq>' . ($productSeoMeta->changefreq ?? 'weekly') . "</changefreq>\n";
        $xml .= "  </url>\n";
    }

    foreach (Gamme::query()->get(['slug', 'name', 'updated_at']) as $gamme) {
        if (!is_string($gamme->slug)) {
            continue;
        }

        $gammeSlug = Slug::normalizeExisting($gamme->slug, $gamme->name);
        if (!$isRouteSlug($gammeSlug)) {
            continue;
        }

        $gammeSeoMeta = $allEntries->firstWhere('page_identifier', 'gamme_' . $gammeSlug)
            ?? $allEntries->firstWhere('page_identifier', 'gamme_' . $gamme->slug);
        if ($gammeSeoMeta && (!$gammeSeoMeta->is_active || preg_match('/\bnoindex\b/i', (string) $gammeSeoMeta->meta_robots))) {
            continue;
        }

        $rawLoc = $frontUrl . '/gamme/' . $gammeSlug;
        if (isset($seenLocations[$rawLoc])) {
            continue;
        }
        $seenLocations[$rawLoc] = true;
        $loc = htmlspecialchars($rawLoc, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$loc}</loc>\n";
        if ($gamme->updated_at) {
            $xml .= "    <lastmod>" . e($gamme->updated_at->toAtomString()) . "</lastmod>\n";
        }
        $xml .= "    <priority>0.8</priority>\n";
        $xml .= "    <changefreq>weekly</changefreq>\n";
        $xml .= "  </url>\n";
    }

    $xml .= '</urlset>';

    return Response::make($xml, 200, [
        'Content-Type' => 'application/xml; charset=UTF-8',
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
    ]);
});

// ── Pages statiques ──
Route::get('/boutique',         [SeoRenderController::class, 'render'])->name('seo.boutique');
Route::get('/showrooms',        [SeoRenderController::class, 'render'])->name('seo.showrooms');
Route::get('/a-propos',         [SeoRenderController::class, 'render'])->name('seo.about');
Route::get('/contact',          [SeoRenderController::class, 'render'])->name('seo.contact');
Route::get('/blog',             [SeoRenderController::class, 'render'])->name('seo.blog_index');
Route::get('/mentions-legales', [SeoRenderController::class, 'render'])->name('seo.mentions');

// ── Pages dynamiques (avec slug) ──
Route::get('/produit/{slug}',  [SeoRenderController::class, 'render'])->name('seo.produit');
Route::get('/boutique/{slug}', [SeoRenderController::class, 'render'])->name('seo.categorie');
Route::get('/blog/{slug}',     [SeoRenderController::class, 'render'])->name('seo.blog');
Route::get('/gamme/{slug}',    [SeoRenderController::class, 'render'])->name('seo.gamme');

// ── Pages privées (noindex, nofollow) ──
Route::get('/commander',  [SeoRenderController::class, 'renderPrivate'])->name('seo.private.commander');
Route::get('/connexion',  [SeoRenderController::class, 'renderPrivate'])->name('seo.private.connexion');
Route::get('/register',   [SeoRenderController::class, 'renderPrivate'])->name('seo.private.register');
Route::get('/mon-compte', [SeoRenderController::class, 'renderPrivate'])->name('seo.private.account');
Route::get('/admin/{any?}', [SeoRenderController::class, 'renderPrivate'])
    ->where('any', '.*')
    ->name('seo.private.admin');