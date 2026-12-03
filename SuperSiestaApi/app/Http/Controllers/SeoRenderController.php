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
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SeoRenderController extends Controller
{
    public function render(Request $request, string $slug = null)
    {
        // Reconstitue l'identifiant selon le type de route appelée
        $routeName = $request->route()->getName(); // ex: 'seo.produit'

        $identifier = match ($routeName) {
            'seo.home'       => 'home',
            'seo.about'      => 'a-propos',
            'seo.contact'    => 'contact',
            'seo.blog_index' => 'blog',
            'seo.faq'        => 'faq',
            'seo.produit'    => 'product_' . $slug,
            'seo.categorie'  => 'categorie_' . $slug,
            'seo.blog'       => 'blog_' . $slug,
            'seo.showrooms'  => 'showrooms',
            'seo.boutique'   => 'boutique',
            default          => 'global',
        };

        $category = null;
        $categorySlug = null;

        if ($routeName === 'seo.boutique') {
            $requestedCategory = $request->query('categorie');

            if (is_string($requestedCategory) && $requestedCategory !== '') {
                $categories = Categorie::query()->get(['id', 'label', 'description']);
                $category = $categories->first(fn (Categorie $candidate): bool =>
                    Str::slug($candidate->label ?: (string) $candidate->id) === $requestedCategory
                ) ?? $categories->first(fn (Categorie $candidate): bool =>
                    $candidate->label === $requestedCategory
                );

                if ($category) {
                    $categorySlug = Str::slug($category->label ?: (string) $category->id);
                    $identifier = 'categorie_' . $categorySlug;
                }
            }
        }

        // Support deep-linking for specific showrooms via query parameters (e.g. ?showroom=showroom_oran or ?id=uuid)
        // Enables social crawlers and SEO debug tools to test/preview individual showroom metadata.
        if ($routeName === 'seo.showrooms' && ($request->has('showroom') || $request->has('id'))) {
            $param = $request->query('showroom') ?? $request->query('id');
            $targetId = str_starts_with($param, 'showroom_') ? $param : 'showroom_' . \Illuminate\Support\Str::slug($param);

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

        // Cache court (5 min) pour éviter une requête DB à chaque hit de bot
        $seo = Cache::remember("seo_render:{$identifier}", 300, function () use ($identifier) {
            return SeoMeta::where('page_identifier', $identifier)->first();
        });

        // 404 propre pour les pages entity supprimées (produit/blog/catégorie qui n'existe plus)
        // — évite de faire croire au bot qu'une page morte existe toujours avec un 200.
        $isEntityRoute = in_array($routeName, ['seo.produit', 'seo.categorie', 'seo.blog']);
        if (!$seo && $isEntityRoute) {
            abort(404);
        }

        // Fallback si aucune entrée trouvée (pages statiques sans entrée SEO configurée)
        $title       = $seo?->meta_title ?: $seo?->og_title ?: $seo?->page_label ?: 'Super Siesta | Matelas et literie';
        $description = $seo?->meta_description
            ?: $seo?->og_description
            ?: 'Découvrez notre sélection de matelas, sommiers et accessoires de literie pour un sommeil plus confortable.';
        $image       = $seo?->og_image ?? '/default-og-image.jpg';
        $ogType      = $seo?->og_type ?? $defaultOgType;
        $ogLocale    = $seo?->og_locale ?? 'fr_FR';
        $robots      = $seo?->meta_robots ?? 'index, follow';

        // Build the public frontend URL using FRONTEND_URL from env, falling back to request host
        $frontUrl = rtrim(env('FRONTEND_URL', $request->getSchemeAndHttpHost()), '/');
        $url      = $frontUrl . $request->getPathInfo();
        $bodyContent = '';

        if ($routeName === 'seo.home') {
            $bodyContent = $this->buildHomeContent($frontUrl);
        }

        if ($routeName === 'seo.boutique' && $request->query->has('categorie')) {
            $url = $category && $categorySlug
                ? $frontUrl . '/boutique?categorie=' . rawurlencode($categorySlug)
                : $frontUrl . '/boutique';
        }

        if ($category) {
            $categoryText = html_entity_decode(
                strip_tags((string) $category->description),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
            $categoryText = trim((string) preg_replace('/\s+/u', ' ', $categoryText));

            if ($categoryText === '') {
                $categoryText = "Découvrez notre sélection de {$category->label}.";
            }

            $categoryText = mb_substr($categoryText, 0, 300);
            $title = $seo?->meta_title ?: $seo?->og_title ?: "{$category->label} | Super Siesta";
            $description = $seo?->meta_description
                ?: $seo?->og_description
                ?: mb_substr($categoryText, 0, 160);

            $products = Product::query()
                ->where('categorie', $category->label)
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                ->orderBy('sort_order')
                ->orderBy('created_at')
                ->get(['name', 'slug']);

            $productLinks = '';
            foreach ($products as $product) {
                $productUrl = '/produit/' . rawurlencode($product->slug);
                $productLinks .= '<li><a href="' . e($productUrl) . '">' . e($product->name) . '</a></li>';
            }

            $bodyContent = '<main><h1>' . e($category->label) . '</h1>'
                . '<p>' . e($categoryText) . '</p><ul>' . $productLinks . '</ul></main>';
        }

        // Bug fix : og_image / twitter_image stockés en base sont souvent des chemins
        // relatifs ("/storage/seo/xxx.jpg") — Facebook/Twitter exigent une URL absolue.
        if ($image && !str_starts_with($image, 'http')) {
            $image = $frontUrl . '/' . ltrim($image, '/');
        }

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

        if ($routeName === 'seo.showrooms') {
            $jsonLdScript = $this->buildShowroomsJsonLd($frontUrl);
        } elseif ($seo && $seo->json_ld_data && !$this->containsFaqPageSchema($seo->json_ld_data)) {
            $jsonLd = json_encode(
                $seo->json_ld_data,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            $jsonLdScript = "<script type=\"application/ld+json\">{$jsonLd}</script>";
        }

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="facebook-domain-verification" content="jfk6m2ea23p1idt9zny0pqmps6a5wg" />
    <title>{$title}</title>
    <meta name="description" content="{$description}" />
    <meta name="robots" content="{$robots}" />
    <link rel="canonical" href="{$url}" />

    <meta property="og:title" content="{$title}" />
    <meta property="og:description" content="{$description}" />
    <meta property="og:image" content="{$image}" />
    <meta property="og:image:width" content="1200" />
    <meta property="og:image:height" content="630" />
    <meta property="og:url" content="{$url}" />
    <meta property="og:type" content="{$ogType}" />
    <meta property="og:locale" content="{$ogLocale}" />
    <meta property="og:site_name" content="Super Siesta" />

    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{$title}" />
    <meta name="twitter:description" content="{$description}" />
    <meta name="twitter:image" content="{$image}" />
    {$jsonLdScript}
</head>
<body>{$bodyContent}</body>
</html>
HTML;

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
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

    private function buildHomeContent(string $frontUrl): string
    {
        $apiProducts = Product::query()
            ->with('sizes')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->limit(15)
            ->get(['id', 'name', 'slug', 'categorie', 'fermete', 'gamme', 'badge']);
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
        $gammes = Gamme::query()->orderBy('sort_order')->limit(20)->get(['name']);
        $dimensions = Dimension::query()
            ->orderBy('sort_order', 'asc')
            ->orderBy('label', 'asc')
            ->get(['label', 'is_standard']);
        $settings = Setting::query()
            ->whereIn('key', ['trust_badges', 'promo_cards'])
            ->pluck('value', 'key');

        $trustBadges = json_decode((string) ($settings['trust_badges'] ?? ''), true);
        if (!is_array($trustBadges) || !array_is_list($trustBadges) || $trustBadges === []) {
            $trustBadges = [
                ['title' => 'Livraison gratuite', 'sub' => 'Partout en Tunisie'],
                ['title' => 'Paiement à la livraison', 'sub' => 'Sans frais cachés'],
                ['title' => 'Garantie 10 ans', 'sub' => 'Sur tous nos matelas'],
                ['title' => 'Service client 24/7', 'sub' => '+216 71 000 000'],
            ];
        }
        $trustBadges = array_values(array_filter($trustBadges, 'is_array'));

        $promoCards = json_decode((string) ($settings['promo_cards'] ?? ''), true);
        $promo = is_array($promoCards) && array_is_list($promoCards) && isset($promoCards[0]) && is_array($promoCards[0])
            ? $promoCards[0]
            : [
                'badge' => 'OFFRE LIMITÉE',
                'title' => "Jusqu'à -20% sur les top modèles",
                'description' => 'Profitez de nos meilleures offres sur les matelas Top Relax et Tendresse pour des nuits inoubliables.',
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
        if (in_array($promoDescriptionValue, [
            'Profitez de nos meilleures offres sur les matelas Top Relax et Tendresse pour des nuits inoubliables.',
            'Profitez de nos meilleures offres sur les matelas Top Relax et Tendresse.',
        ], true)) {
            $promoDescriptionValue = 'Profitez de nos meilleures offres sur les matelas Top Relax et Tendresse.';
        }
        $promoDescription = $this->homeText($promoDescriptionValue);
        $promoLinkTextValue = is_scalar($promo['link_text'] ?? null) ? (string) $promo['link_text'] : '';
        if ($promoLinkTextValue === '') {
            $promoLinkTextValue = "Profiter de l'offre";
        }
        $promoLinkText = $promoLinkTextValue;

        $html = '<main><h1>Découvrez nos matelas, sommiers et accessoires de literie</h1>';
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

        if ($favoritePosts->isNotEmpty()) {
            $favoriteItems = '';
            foreach ($favoritePosts as $post) {
                $postHref = $post->slug ? $this->homeHref($frontUrl, '/blog/' . $post->slug) : null;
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

        $renderProducts = function ($items) use ($frontUrl): string {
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
                foreach ([$product->badge, $product->fermete, $product->gamme] as $productLabel) {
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
                if ($this->homeText($gamme->name) === '') {
                    continue;
                }
                $matchingProducts = $apiProducts->filter(
                    fn (Product $product): bool => ($product->gamme ?: '') === $gamme->name
                );
                $matchedProduct = $matchingProducts->count() === 1 ? $matchingProducts->first() : null;
                $gammeHref = $matchedProduct && $matchedProduct->slug
                    ? $this->homeHref($frontUrl, '/produit/' . $matchedProduct->slug)
                    : $this->homeHref($frontUrl, '/boutique', ['gamme' => $gamme->name]);
                $gammeItems .= '<li>' . $this->homeAnchor($gammeHref, $gamme->name) . '</li>';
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

        $html .= '<section><span>Populaires</span><h2>Best Sellers</h2>'
            . '<p>' . $this->homeAnchor($this->homeHref($frontUrl, '/boutique'), 'Voir tout') . '</p>'
            . $renderProducts($products->take(6))
            . '</section>';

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
        $reviewAverage = $reviewAverage === null ? 5.0 : round((float) $reviewAverage, 1);
        $reviewRatingText = rtrim(rtrim(number_format($reviewAverage, 1, '.', ''), '0'), '.');
        $reviews = Review::query()
            ->where('is_published', true)
            ->latest()
            ->take(10)
            ->get(['name', 'city', 'message', 'rating'])
            ->take(3);
        $reviewItems = '';
        foreach ($reviews as $review) {
            $reviewMessage = $this->homeText($review->message);
            $reviewName = $this->homeText($review->name ?: 'Utilisateur');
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
        $html .= '<section><span>Témoignages</span><h2>Ce que disent nos clients</h2>'
            . '<p>' . $reviewRatingText . '/5</p>';
        if ($reviewItems !== '') {
            $html .= '<ul>' . $reviewItems . '</ul>';
        } else {
            $html .= '<p>Aucun article pour le moment.</p>';
        }
        $html .= '</section>';

        if ($blogPosts->isNotEmpty()) {
            $blogItems = '';
            foreach ($blogPosts as $post) {
                $postHref = $post->slug ? $this->homeHref($frontUrl, '/blog/' . $post->slug) : null;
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
     * Build a JSON-LD ItemList containing every showroom as a LocalBusiness.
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

            $business = [
                '@type'   => 'LocalBusiness',
                'name'    => $sr->name ?? 'Super Siesta Showroom',
                'url'     => "{$frontUrl}/showrooms",
                'address' => [
                    '@type'           => 'PostalAddress',
                    'streetAddress'   => $sr->address ?? '',
                    'addressLocality' => $sr->city ?? '',
                    'addressCountry'  => 'TN',
                ],
            ];

            if (!empty($sr->phone)) {
                $business['telephone'] = $sr->phone;
            }
            if (!empty($sr->email)) {
                $business['email'] = $sr->email;
            }
            if (!empty($sr->lat) && !empty($sr->lng)) {
                $business['geo'] = [
                    '@type'     => 'GeoCoordinates',
                    'latitude'  => (float) $sr->lat,
                    'longitude' => (float) $sr->lng,
                ];
            }
            if (!empty($sr->google_maps_url)) {
                $business['hasMap'] = $sr->google_maps_url;
            }

            // Opening hours
            $days = is_array($sr->opening_days) ? $sr->opening_days : [];
            if (!empty($days) && (!empty($sr->opening_hours_from) || !empty($sr->opening_hours_until))) {
                $opens  = $sr->opening_hours_from  ?? '09:00';
                $closes = $sr->opening_hours_until ?? '18:00';
                $business['openingHoursSpecification'] = array_map(fn($day) => [
                    '@type'     => 'OpeningHoursSpecification',
                    'dayOfWeek' => "https://schema.org/{$day}",
                    'opens'     => $opens,
                    'closes'    => $closes,
                ], $days);
            }

            // Image
            if (!empty($sr->image_url)) {
                $img = $sr->image_url;
                if (!str_starts_with($img, 'http')) {
                    $img = $storageUrl . '/' . ltrim($img, '/');
                }
                $business['image'] = $img;
            }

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

        $json = json_encode($itemList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return "<script type=\"application/ld+json\">{$json}</script>";
    }
} 