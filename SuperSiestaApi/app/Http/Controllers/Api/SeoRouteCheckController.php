<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SeoRouteEntityResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SeoRouteCheckController extends Controller
{
    public function __invoke(Request $request, SeoRouteEntityResolver $entities): Response
    {
        $requestPath = parse_url((string) $request->header('X-Original-URI'), PHP_URL_PATH);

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