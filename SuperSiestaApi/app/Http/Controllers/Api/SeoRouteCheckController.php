<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SlugRedirectService;
use App\Services\SeoRouteEntityResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeoRouteCheckController extends Controller
{
    public function __invoke(
        Request $request,
        SeoRouteEntityResolver $entities,
        SlugRedirectService $slugRedirects
    ): Response
    {
        $originalUri = (string) $request->header('X-Original-URI');
        $requestParts = parse_url($originalUri);
        $requestPath = is_array($requestParts) ? ($requestParts['path'] ?? null) : null;

        if ($requestPath === '/boutique') {
            parse_str($requestParts['query'] ?? '', $query);
            if (!array_key_exists('categorie', $query)) {
                return response('', 204);
            }

            if (!is_string($query['categorie'])) {
                return response('', 403);
            }

            $categories = array_map('trim', explode(',', $query['categorie']));
            if (in_array('', $categories, true)) {
                return response('', 403);
            }

            foreach ($categories as $category) {
                $categoryUri = '/boutique?categorie=' . rawurlencode($category);
                if ($slugRedirects->canonicalPathFor($categoryUri) === null) {
                    return response('', 403);
                }
            }

            return response('', 204);
        }

        if (
            !is_string($requestPath)
            || preg_match('#^/(produit|blog|gamme)/([^/]+)/?$#u', $requestPath, $matches) !== 1
        ) {
            return response('', 403);
        }

        $slug = rawurldecode($matches[2]);
        if ($slug === '' || str_contains($slug, '/')) {
            return response('', 403);
        }

        return response('', $entities->exists($matches[1], $slug) ? 204 : 403);
    }
}