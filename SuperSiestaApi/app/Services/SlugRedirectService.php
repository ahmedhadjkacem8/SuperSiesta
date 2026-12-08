<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Categorie;
use App\Models\Gamme;
use App\Models\Product;
use App\Models\SeoMeta;
use App\Models\SlugRedirect;
use App\Support\Slug;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SlugRedirectService
{
    private const SEO_PREFIXES = [
        'product' => 'product',
        'article' => 'blog',
        'gamme' => 'gamme',
        'category' => 'categorie',
    ];

    public function remember(string $type, string $entityId, string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === '' || $oldSlug === $newSlug || !Schema::hasTable('slug_redirects')) {
            return;
        }

        SlugRedirect::query()
            ->where('entity_type', $type)
            ->where('entity_id', $entityId)
            ->where('new_slug', $oldSlug)
            ->update(['new_slug' => $newSlug]);

        $existing = SlugRedirect::query()
            ->where('entity_type', $type)
            ->where('old_slug', $oldSlug)
            ->first();

        if ($existing && (string) $existing->entity_id !== $entityId) {
            Log::warning('Slug redirect was not recorded because its old slug is already assigned.', [
                'entity_type' => $type,
                'old_slug' => $oldSlug,
                'entity_id' => $entityId,
                'existing_entity_id' => $existing->entity_id,
            ]);

            return;
        }

        SlugRedirect::query()->updateOrCreate(
            ['entity_type' => $type, 'old_slug' => $oldSlug],
            ['entity_id' => $entityId, 'new_slug' => $newSlug]
        );

        SlugRedirect::query()
            ->where('entity_type', $type)
            ->where('entity_id', $entityId)
            ->where('old_slug', '!=', $newSlug)
            ->update(['new_slug' => $newSlug]);
    }

    public function renameSeoMetaIdentifier(string $type, string $oldSlug, string $newSlug): void
    {
        $prefix = self::SEO_PREFIXES[$type] ?? null;
        if (!$prefix || $oldSlug === '' || $oldSlug === $newSlug) {
            return;
        }

        $oldIdentifier = "{$prefix}_{$oldSlug}";
        $newIdentifier = "{$prefix}_{$newSlug}";
        $meta = SeoMeta::query()->where('page_identifier', $oldIdentifier)->first();
        if (!$meta) {
            return;
        }

        $target = SeoMeta::query()->where('page_identifier', $newIdentifier)->first();
        if ($target && $target->id !== $meta->id) {
            Log::warning('SEO metadata identifier was not renamed because the target already exists.', [
                'old_identifier' => $oldIdentifier,
                'new_identifier' => $newIdentifier,
            ]);

            return;
        }

        $meta->page_identifier = $newIdentifier;
        $meta->json_ld_data = $this->rewriteJsonLdUrls($meta->json_ld_data, $type, $oldSlug, $newSlug);
        $meta->save();
    }

    public function canonicalPathFor(string $requestUri): ?string
    {
        $parts = parse_url($requestUri);
        $path = rawurldecode($parts['path'] ?? '/');
        $queryString = $parts['query'] ?? '';
        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn (string $segment): bool => $segment !== ''));
        $prefix = strtolower($segments[0] ?? '');
        $canonicalPath = null;

        if ($prefix === 'boutique' && count($segments) === 2) {
            if ($queryString === '') {
                $canonicalSlug = $this->canonicalSlug('category', $segments[1]);
                if ($canonicalSlug !== null) {
                    $canonicalPath = '/boutique/' . $canonicalSlug;
                }
            }
        } elseif ($prefix === 'boutique' && count($segments) === 1 && $queryString !== '') {
            parse_str($queryString, $query);
            if (
                count($query) === 1
                && isset($query['categorie'])
                && is_string($query['categorie'])
                && !str_contains($query['categorie'], ',')
            ) {
                $canonicalSlug = $this->canonicalSlug('category', $query['categorie']);
                if ($canonicalSlug !== null) {
                    $canonicalPath = '/boutique/' . $canonicalSlug;
                }
            }
        } elseif (count($segments) === 2) {
            $type = match ($prefix) {
                'produit' => 'product',
                'blog' => 'article',
                'gamme' => 'gamme',
                default => null,
            };

            if ($type !== null) {
                $canonicalSlug = $this->canonicalSlug($type, $segments[1]);
                if ($canonicalSlug !== null) {
                    $canonicalPath = '/' . $prefix . '/' . $canonicalSlug;
                }
            }
        }

        if ($canonicalPath === null) {
            return null;
        }

        if ($queryString !== '' && !str_contains($canonicalPath, '?') && $prefix !== 'boutique') {
            $canonicalPath .= '?' . $queryString;
        }

        return $canonicalPath;
    }

    private function canonicalSlug(string $type, string $requestedSlug): ?string
    {
        if ($type === 'category') {
            $normalizedSlug = Slug::make($requestedSlug);
            $category = Categorie::query()->get()->first(
                static fn (Categorie $candidate): bool =>
                    mb_strtolower((string) ($candidate->slug ?: Slug::make($candidate->label ?: (string) $candidate->id)), 'UTF-8')
                        === mb_strtolower($requestedSlug, 'UTF-8')
                    || mb_strtolower((string) ($candidate->slug ?: Slug::make($candidate->label ?: (string) $candidate->id)), 'UTF-8')
                        === mb_strtolower($normalizedSlug, 'UTF-8')
                    || mb_strtolower((string) $candidate->label, 'UTF-8')
                        === mb_strtolower($requestedSlug, 'UTF-8')
            );
        } else {
            $modelClass = match ($type) {
                'product' => Product::class,
                'article' => BlogPost::class,
                'gamme' => Gamme::class,
            };
            $query = $modelClass::query();
            if ($type === 'article') {
                $query->published();
            }

            $categorySlug = Slug::make($requestedSlug);
            $entity = $query->whereRaw('LOWER(slug) = ?', [mb_strtolower($requestedSlug, 'UTF-8')])
                ->first();

            if (!$entity && $categorySlug !== '') {
                $fallbackQuery = $modelClass::query();
                if ($type === 'article') {
                    $fallbackQuery->published();
                }
                $entity = $fallbackQuery->where('slug', $categorySlug)->first();
            }

            if (!$entity && $categorySlug !== '') {
                $fallbackQuery = $modelClass::query();
                if ($type === 'article') {
                    $fallbackQuery->published();
                }

                $entity = $fallbackQuery->get()->first(
                    static fn (Product|BlogPost|Gamme $candidate): bool =>
                        Slug::normalizeExisting(
                            (string) $candidate->slug,
                            $type === 'article' ? (string) $candidate->title : (string) $candidate->name
                        ) === $categorySlug
                );
            }

            if ($entity) {
                return Slug::normalizeExisting(
                    (string) $entity->slug,
                    $type === 'article' ? (string) $entity->title : (string) $entity->name
                );
            }

            $category = null;
        }

        if ($type === 'category' && $category) {
            $storedSlug = trim((string) $category->slug);

            return Slug::normalizeExisting(
                $storedSlug !== '' ? $storedSlug : Slug::make($category->label ?: (string) $category->id),
                $category->label ?: (string) $category->id
            );
        }

        if (!Schema::hasTable('slug_redirects')) {
            return null;
        }

        $redirect = SlugRedirect::query()
            ->where('entity_type', $type)
            ->whereRaw('LOWER(old_slug) = ?', [mb_strtolower($requestedSlug, 'UTF-8')])
            ->first();

        if (!$redirect) {
            return null;
        }

        $entity = match ($type) {
            'product' => Product::query()->find($redirect->entity_id),
            'article' => BlogPost::query()->find($redirect->entity_id),
            'gamme' => Gamme::query()->find($redirect->entity_id),
            'category' => Categorie::query()->find($redirect->entity_id),
        };

        if ($entity instanceof Categorie) {
            $storedSlug = trim((string) $entity->slug);

            return Slug::normalizeExisting(
                $storedSlug !== '' ? $storedSlug : Slug::make($entity->label ?: (string) $entity->id),
                $entity->label ?: (string) $entity->id
            );
        }

        return $entity ? (string) $entity->slug : (string) $redirect->new_slug;
    }

    public function rewriteJsonLdUrls(mixed $value, string $type, string $oldSlug, string $newSlug): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $prefix = match ($type) {
            'product' => '/produit/',
            'article' => '/blog/',
            'gamme' => '/gamme/',
            'category' => '/boutique/',
        };

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->rewriteJsonLdUrls($item, $type, $oldSlug, $newSlug);
            } elseif (is_string($item) && in_array((string) $key, ['url', '@id'], true)) {
                $pattern = '~' . preg_quote($prefix, '~') . preg_quote($oldSlug, '~') . '(?=[/?#]|$)~';
                $value[$key] = preg_replace($pattern, $prefix . $newSlug, $item) ?? $item;

                if ($type === 'category') {
                    $value[$key] = str_replace(
                        '?categorie=' . rawurlencode($oldSlug),
                        '?categorie=' . rawurlencode($newSlug),
                        $value[$key]
                    );
                }
            }
        }

        return $value;
    }
}
