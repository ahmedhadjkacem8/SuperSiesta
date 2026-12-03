<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Response;
use Illuminate\Http\Request;
use App\Models\Categorie;
use App\Models\SeoMeta;
use App\Http\Controllers\SeoRenderController;
use Illuminate\Support\Str;

Route::get('/', [SeoRenderController::class, 'render'])->name('seo.home');

/**
 * Serve robots.txt dynamically with Access-Control-Allow-Origin header
 * to allow frontend dashboard to fetch it without CORS issues.
 */
Route::get('/robots.txt', function () {
    $path = public_path('robots.txt');
    // If a custom robots file is stored in public, use it. Otherwise serve standard fallback.
    $content = file_exists($path) ? file_get_contents($path) : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /admin/*\n\nSitemap: " . rtrim(env('FRONTEND_URL', 'http://localhost'), '/') . "/sitemap.xml";
    
    return Response::make($content, 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
    ]);
});

/**
 * Serve sitemap.xml dynamically with Access-Control-Allow-Origin header.
 * Builds the sitemap dynamically from active SeoMeta records.
 */
Route::get('/sitemap.xml', function (Request $request) {
    $entries = SeoMeta::active()->get();
    $frontUrl = rtrim(env('FRONTEND_URL', $request->getSchemeAndHttpHost()), '/');

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    // Check if a custom home page entry exists in DB
    $hasHomeEntry = false;

    foreach ($entries as $entry) {
        if ($entry->page_identifier === 'home') {
            $hasHomeEntry = true;
            break;
        }
    }

    // Add default home page only if no custom "home" entry is configured in DB
    if (!$hasHomeEntry) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>{$frontUrl}/</loc>\n";
        $xml .= "    <priority>1.0</priority>\n";
        $xml .= "    <changefreq>daily</changefreq>\n";
        $xml .= "  </url>\n";
    }

    $categorySlugs = null;

    foreach ($entries as $entry) {
        if ($entry->page_identifier === 'global') {
            continue;
        }
        if ($entry->page_identifier === 'faq') {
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
        if ($path === 'home') {
            $path = '';
        } elseif (str_starts_with($path, 'product_')) {
            $path = 'produit/' . substr($path, 8);
        } elseif (str_starts_with($path, 'categorie_')) {
            $categorySlug = substr($path, 10);
            if ($categorySlugs === null) {
                $categorySlugs = Categorie::query()
                    ->get(['id', 'label'])
                    ->map(fn (Categorie $category): string => Str::slug($category->label ?: (string) $category->id))
                    ->filter(fn (string $slug): bool => $slug !== '')
                    ->all();
            }
            if ($categorySlug === '' || !in_array($categorySlug, $categorySlugs, true)) {
                continue;
            }
            $path = 'boutique';
            $query = ['categorie' => $categorySlug];
        } elseif (str_starts_with($path, 'showroom_')) {
            $path = 'showrooms';
        } elseif (str_starts_with($path, 'blog_')) {
            $path = 'blog/' . substr($path, 5);
        }

        $priority = $entry->priority ?? '0.8';
        $changefreq = $entry->changefreq ?? 'weekly';
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
        $loc = $frontUrl . '/' . $encodedPath;
        if ($query !== []) {
            $loc .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
        if ($entry->updated_at) {
            $xml .= "    <lastmod>" . e($entry->updated_at->toAtomString()) . "</lastmod>\n";
        }
        $xml .= "    <priority>{$priority}</priority>\n";
        $xml .= "    <changefreq>{$changefreq}</changefreq>\n";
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
Route::get('/boutique',  [SeoRenderController::class, 'render'])->name('seo.boutique');
Route::get('/showrooms', [SeoRenderController::class, 'render'])->name('seo.showrooms');
Route::get('/a-propos',  [SeoRenderController::class, 'render'])->name('seo.about');
Route::get('/contact',   [SeoRenderController::class, 'render'])->name('seo.contact');
Route::get('/blog',      [SeoRenderController::class, 'render'])->name('seo.blog_index');

// ── Pages dynamiques (avec slug) ──
Route::get('/produit/{slug}',  [SeoRenderController::class, 'render'])->name('seo.produit');
Route::get('/boutique/{slug}', [SeoRenderController::class, 'render'])->name('seo.categorie');
Route::get('/blog/{slug}',     [SeoRenderController::class, 'render'])->name('seo.blog');