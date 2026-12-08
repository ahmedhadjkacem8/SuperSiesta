<?php

namespace App\Observers;

use App\Models\BlogPost;
use App\Services\SeoJsonLdGenerator;
use App\Services\SeoRenderCache;
use App\Services\SlugRedirectService;
use App\Support\Slug;

/**
 * BlogPostObserver
 *
 * Fires on every CRUD event for App\Models\BlogPost and keeps the associated
 * SeoMeta record (JSON-LD + meta fields) perfectly in sync.
 *
 * Schema.org type used: Article
 * page_identifier pattern: "blog_{slug}"
 * Only published posts get a SeoMeta record; unpublished ones are skipped
 * (the record is deleted if the post is unpublished after being published).
 */
class BlogPostObserver
{
    public function __construct(
        protected SeoJsonLdGenerator $generator,
        protected SlugRedirectService $slugRedirects
    ) {}

    public function created(BlogPost $post): void
    {
        if ($post->published) {
            $this->sync($post);
        }
    }

    public function updated(BlogPost $post): void
    {
        $oldSlug = (string) $post->getRawOriginal('slug');
        if ($oldSlug !== '' && $oldSlug !== (string) $post->slug) {
            $this->slugRedirects->renameSeoMetaIdentifier('article', $oldSlug, (string) $post->slug);
            $this->slugRedirects->remember('article', (string) $post->id, $oldSlug, (string) $post->slug);
            SeoRenderCache::forget(
                'blog_' . $oldSlug,
                'blog_' . Slug::normalizeExisting($oldSlug, (string) $post->title)
            );
        }

        if ($post->published) {
            $this->sync($post);
        } else {
            // Was published before, now unpublished → remove SEO entry
            $this->generator->delete($this->pageId($post));
        }
    }

    public function deleted(BlogPost $post): void
    {
        SeoRenderCache::forget(
            $this->pageId($post),
            'blog_' . Slug::normalizeExisting((string) $post->slug, (string) $post->title)
        );
        $this->generator->delete($this->pageId($post));
    }

    protected function sync(BlogPost $post): void
    {
        $this->generator->sync(
            entity:    $post,
            schemaType: 'Article',
            pageId:    $this->pageId($post),
            pageLabel: "Blog : {$post->title}",
        );
    }

    protected function pageId(BlogPost $post): string
    {
        return 'blog_' . ($post->slug ?: $post->id);
    }
}
