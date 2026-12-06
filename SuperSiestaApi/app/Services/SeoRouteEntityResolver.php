<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Gamme;
use App\Models\Product;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Model;

class SeoRouteEntityResolver
{
    public function product(string $slug): ?Product
    {
        $entity = $this->findEntity(Product::class, 'name', $slug, withSizes: true);

        return $entity instanceof Product ? $entity : null;
    }

    public function blogPost(string $slug): ?BlogPost
    {
        $entity = $this->findEntity(BlogPost::class, 'title', $slug, publishedOnly: true);

        return $entity instanceof BlogPost ? $entity : null;
    }

    public function gamme(string $slug): ?Gamme
    {
        $entity = $this->findEntity(
            Gamme::class,
            'name',
            $slug,
            normalizeRequestedSlug: false
        );

        return $entity instanceof Gamme ? $entity : null;
    }

    public function exists(string $type, string $slug): bool
    {
        return match ($type) {
            'produit' => $this->findEntity(Product::class, 'name', $slug) !== null,
            'blog' => $this->findEntity(
                BlogPost::class,
                'title',
                $slug,
                publishedOnly: true
            ) !== null,
            'gamme' => $this->findEntity(
                Gamme::class,
                'name',
                $slug,
                normalizeRequestedSlug: false
            ) !== null,
            default => false,
        };
    }

    private function findEntity(
        string $modelClass,
        string $nameAttribute,
        string $slug,
        bool $publishedOnly = false,
        bool $withSizes = false,
        bool $normalizeRequestedSlug = true
    ): ?Model {
        $query = $modelClass::query();
        if ($publishedOnly) {
            $query->published();
        }
        if ($withSizes) {
            $query->with('sizes');
        }

        $entity = $query
            ->whereRaw('LOWER(slug) = ?', [mb_strtolower($slug, 'UTF-8')])
            ->first();

        if ($entity !== null) {
            return $entity;
        }

        $query = $modelClass::query();
        if ($publishedOnly) {
            $query->published();
        }
        if ($withSizes) {
            $query->with('sizes');
        }

        $expectedSlug = $normalizeRequestedSlug ? Slug::make($slug) : $slug;

        return $query->get()->first(
            static fn (Model $candidate): bool =>
                Slug::normalizeExisting(
                    (string) $candidate->slug,
                    (string) $candidate->{$nameAttribute}
                ) === $expectedSlug
        );
    }
}
