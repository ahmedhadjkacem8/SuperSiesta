<?php

namespace App\Http\Controllers\Api;

use App\Models\BlogPost;
use App\Support\Slug;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BlogPostController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        $query = BlogPost::query();
        $user = $request->user('sanctum'); 
        if (!$user || !$user->roles()->where('role', 'admin')->exists()) {
            $query->published();
        }

        if ($request->has('category')) {
            $query->where('category', $request->category);
        }
        
        if ($request->has('is_favorite')) {
            $query->where('is_favorite', $request->is_favorite);
        }

        $perPage = $request->get('per_page');
        $posts = $query->orderBy('sort_order', 'asc')
                       ->orderBy('published_at', 'desc');

        if ($perPage !== null) {
            $posts = $posts->paginate((int) $perPage);
        } else {
            $posts = $posts->get();
        }

        if (!$user || !$user->roles()->where('role', 'admin')->exists()) {
            $items = method_exists($posts, 'getCollection') ? $posts->getCollection() : $posts;
            $items->each(function (BlogPost $post) {
                $post->setAttribute('has_video', (bool) $post->getRawOriginal('video_url'));
                $post->setAttribute('video_url', null);
            });
        }

        return $this->sendResponse($posts, 'Blog posts retrieved successfully');
    }

    public function show(Request $request, BlogPost $post): JsonResponse
    {
        $user = $request->user('sanctum');
        $isAdmin = $user && $user->roles()->where('role', 'admin')->exists();
        if (!$post->published && !$isAdmin) {
            return $this->sendError('Not found', 404);
        }

        if (!$isAdmin) {
            $post->setAttribute('has_video', (bool) $post->getRawOriginal('video_url'));
            $post->setAttribute('video_url', null);
        }

        return $this->sendResponse($post, 'Blog post retrieved successfully');
    }

    public function videoUrl(Request $request, BlogPost $post): JsonResponse
    {
        $user = $request->user('sanctum');
        $isAdmin = $user && $user->roles()->where('role', 'admin')->exists();
        if ((!$post->published && !$isAdmin) || !$post->getRawOriginal('video_url')) {
            return $this->sendError('Not found', 404);
        }

        $url = URL::temporarySignedRoute(
            'blog-posts.video',
            now()->addMinutes(30),
            ['post' => $post->slug]
        );

        return $this->sendResponse(['stream_url' => $url], 'Temporary video URL created');
    }

    public function streamVideo(BlogPost $post): BinaryFileResponse|JsonResponse
    {
        if (!$post->published && !auth('sanctum')->user()?->roles()->where('role', 'admin')->exists()) {
            return $this->sendError('Not found', 404);
        }

        $path = $post->getRawOriginal('video_url');
        $relativePath = is_string($path) ? parse_url($path, PHP_URL_PATH) : null;
        if (!is_string($relativePath)) {
            return $this->sendError('Not found', 404);
        }

        if (preg_match('#^/storage/blog-posts/([A-Za-z0-9._-]+\.(?:mp4|webm|mov|avi))$#i', $relativePath, $matches)) {
            $directory = storage_path('app/public/blog-posts');
        } elseif (preg_match('#^/uploads/blog-posts/([A-Za-z0-9._-]+\.(?:mp4|webm|mov|avi))$#i', $relativePath, $matches)) {
            $directory = public_path('uploads/blog-posts');
        } else {
            return $this->sendError('Not found', 404);
        }

        $basePath = realpath($directory);
        $filePath = $basePath ? realpath($basePath . DIRECTORY_SEPARATOR . $matches[1]) : false;
        if (!$basePath || !$filePath || !str_starts_with($filePath, $basePath . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
            return $this->sendError('Not found', 404);
        }

        $mimeTypes = [
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'avi' => 'video/x-msvideo',
        ];
        $mimeType = $mimeTypes[strtolower(pathinfo($filePath, PATHINFO_EXTENSION))];

        return response()->file($filePath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="' . basename($filePath) . '"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', BlogPost::class);

        if (!$request->filled('slug')) {
            $request->merge([
                'slug' => Slug::unique(
                    (string) $request->input('title', ''),
                    static fn (string $slug): bool => BlogPost::query()->where('slug', $slug)->exists()
                ),
            ]);
        }

        $videoRules = $request->hasFile('video_url')
            ? 'nullable|file|mimes:mp4,webm,mov,avi|max:204800'
            : 'nullable|string|max:2048';
        $imageRules = $request->hasFile('image_url')
            ? 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:204800'
            : 'nullable|string|max:2048';

        $validated = $request->validate([
            'title'     => 'required|string|max:255',
            'slug'      => ['required', 'string', 'max:60', Slug::validationRule(), 'unique:blog_posts'],
            'excerpt'   => 'nullable|string',
            'content'   => 'required|string',
            'image_url' => $imageRules,
            'video_url' => $videoRules,
            'category'  => 'string',
            'tags'      => 'nullable|array',
            'published' => 'boolean',
            'is_favorite' => 'boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $validated['published_at'] = isset($validated['published']) && $validated['published'] ? now() : null;

        if ($request->hasFile('video_url')) {
            unset($validated['video_url']);
        }

        $post = new BlogPost($validated);

        if ($request->hasFile('image_url')) {
            $post->image_url = $post->saveUploadedImage($request->file('image_url'));
        }

        if ($request->hasFile('video_url')) {
            $post->video_url = $post->saveUploadedImage($request->file('video_url'));
        }

        $post->save();

        return $this->sendResponse($post, 'Blog post created successfully', 201);
    }

    public function update(Request $request, BlogPost $post): JsonResponse
    {
        $this->authorize('update', $post);

        if (
            $request->exists('title')
            && (string) $request->input('title') !== (string) $post->title
            && (!$request->filled('slug') || (string) $request->input('slug') === (string) $post->slug)
        ) {
            $request->merge([
                'slug' => Slug::unique(
                    (string) $request->input('title'),
                    static fn (string $slug): bool => BlogPost::query()
                        ->where('slug', $slug)
                        ->where('id', '!=', $post->id)
                        ->exists()
                ),
            ]);
        }

        $videoRules = $request->hasFile('video_url')
            ? 'nullable|file|mimes:mp4,webm,mov,avi|max:204800'
            : 'nullable|string|max:2048';
        $imageRules = $request->hasFile('image_url')
            ? 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:204800'
            : 'nullable|string|max:2048';

        $slugRules = ['sometimes', 'required', 'string'];
        if (
            $request->exists('slug')
            && (string) $request->input('slug') !== (string) $post->slug
        ) {
            $slugRules[] = 'max:60';
            $slugRules[] = Slug::validationRule();
        }
        $slugRules[] = 'unique:blog_posts,slug,' . $post->id;

        $validated = $request->validate([
            'title'     => 'string|max:255',
            'slug'      => $slugRules,
            'excerpt'   => 'nullable|string',
            'content'   => 'string',
            'image_url' => $imageRules,
            'video_url' => $videoRules,
            'category'  => 'string',
            'tags'      => 'nullable|array',
            'published' => 'boolean',
            'is_favorite' => 'boolean',
            'published_at' => 'nullable|date',
            'sort_order' => 'nullable|integer',
        ]);

        if (array_key_exists('published', $validated)) {
            if ($validated['published']) {
                $validated['published_at'] = $validated['published_at'] ?? now();
            } else {
                $validated['published_at'] = null;
            }
        }

        if ($request->hasFile('image_url')) {
            $validated['image_url'] = $post->saveUploadedImage(
                $request->file('image_url'),
                $post->image_url
            );
        } elseif ($request->exists('image_url')) {
            $imageUrl = $request->input('image_url');
            if ($imageUrl === null || $imageUrl === '') {
                $post->deleteLocalImage($post->image_url);
                $validated['image_url'] = null;
            } else {
                $validated['image_url'] = $imageUrl;
            }
        }

        if ($request->hasFile('video_url')) {
            $validated['video_url'] = $post->saveUploadedImage(
                $request->file('video_url'),
                $post->video_url
            );
        } elseif ($request->exists('video_url')) {
            $videoUrl = $request->input('video_url');
            if ($videoUrl === null || $videoUrl === '') {
                $post->deleteLocalImage($post->video_url);
                $validated['video_url'] = null;
            } else {
                $validated['video_url'] = $videoUrl;
            }
        }

        $post->update($validated);

        return $this->sendResponse($post, 'Blog post updated successfully');
    }

    public function destroy(BlogPost $post): JsonResponse
    {
        $this->authorize('delete', $post);

        $post->delete();

        return $this->sendResponse(null, 'Blog post deleted successfully');
    }
}
