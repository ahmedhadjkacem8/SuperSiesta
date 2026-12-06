<?php

namespace App\Http\Controllers\Api;

use App\Services\SlugRedirectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlugRedirectController extends BaseController
{
    public function resolve(Request $request, SlugRedirectService $redirects): JsonResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:2048', 'starts_with:/'],
        ]);

        return response()->json([
            'path' => $redirects->canonicalPathFor($validated['path']),
        ]);
    }
}
