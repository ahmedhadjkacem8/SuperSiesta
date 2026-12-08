<?php

namespace App\Models;

use App\Traits\HasImageUpload;
use App\Support\Slug;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BlogPost extends Model
{
    use HasUuids, HasImageUpload;

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== 'slug') {
            return parent::resolveRouteBinding($value, $field);
        }

        $requestedSlug = (string) $value;
        $post = static::query()
            ->whereRaw('LOWER(slug) = ?', [mb_strtolower($requestedSlug, 'UTF-8')])
            ->first();

        if ($post) {
            return $post;
        }

        $canonicalSlug = Slug::normalizeExisting($requestedSlug);
        $matches = static::query()->get()->filter(
            static fn (BlogPost $candidate): bool =>
                Slug::normalizeExisting((string) $candidate->slug, (string) $candidate->title)
                    === $canonicalSlug
        );

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /** Dossier : public/uploads/blog-posts/ */
    protected string $uploadFolder = 'blog-posts';

    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'content',
        'image_url',
        'video_url',
        'category',
        'tags',
        'published',
        'is_favorite',
        'published_at',
        'sort_order',
    ];

    protected $casts = [
        'tags'         => 'array',
        'published'    => 'boolean',
        'is_favorite'   => 'boolean',
        'published_at' => 'datetime',
        'sort_order'    => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (BlogPost $post) {
            $post->deleteAllImages(['image_url', 'video_url']);
        });
    }

    public function scopePublished($query)
    {
        return $query->where('published', true);
    }
}
