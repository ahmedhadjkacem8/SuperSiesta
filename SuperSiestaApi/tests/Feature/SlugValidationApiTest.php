<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SeoJsonLdGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SlugValidationApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'seo_metas',
            'dimensions',
            'product_sizes',
            'products',
            'blog_posts',
            'gammes',
            'categories',
            'user_roles',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id');
            $table->string('role');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('categorie');
            $table->string('fermete');
            $table->string('gamme')->nullable();
            $table->string('image')->nullable();
            $table->json('images')->nullable();
            $table->text('description')->nullable();
            $table->json('specs')->nullable();
            $table->string('badge')->nullable();
            $table->boolean('in_promo')->default(false);
            $table->integer('grammage')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_sizes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('product_id');
            $table->string('label');
            $table->decimal('price', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('dimensions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('excerpt')->nullable();
            $table->text('content');
            $table->string('image_url')->nullable();
            $table->string('video_url')->nullable();
            $table->string('category')->nullable();
            $table->json('tags')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('is_favorite')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('cover_image')->nullable();
            $table->text('description')->nullable();
            $table->string('video_url')->nullable();
            $table->json('photos')->nullable();
            $table->json('images_3d')->nullable();
            $table->integer('sort_order')->default(0);
            $table->integer('warranty')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('label')->unique();
            $table->string('slug')->unique();
            $table->string('image')->nullable();
            $table->string('description')->nullable();
            $table->string('color')->nullable();
            $table->string('text_color')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->json('json_ld_data')->nullable();
        });

        $seoJsonLd = \Mockery::mock(SeoJsonLdGenerator::class);
        $seoJsonLd->shouldReceive('sync')->zeroOrMoreTimes();
        $seoJsonLd->shouldReceive('delete')->zeroOrMoreTimes();
        app()->instance(SeoJsonLdGenerator::class, $seoJsonLd);

        $admin = User::query()->create([
            'name' => 'Slug test admin',
            'email' => 'slug-admin@example.test',
            'password' => 'password',
        ]);
        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'role' => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);
        $this->withHeader('Accept', 'application/json');
    }

    public function test_product_article_and_gamme_can_be_created_and_updated_over_http(): void
    {
        $this->postJson('/api/products', $this->productPayload())
            ->assertCreated();
        $productId = DB::table('products')->where('slug', 'valid-product')->value('id');
        $this->putJson("/api/products/{$productId}", ['slug' => 'valid-product'])
            ->assertOk();

        $this->postJson('/api/blog-posts', $this->blogPostPayload())
            ->assertCreated();
        $postId = DB::table('blog_posts')->where('slug', 'valid-article')->value('id');
        $this->putJson("/api/blog-posts/{$postId}", ['slug' => 'valid-article'])
            ->assertOk();

        $this->postJson('/api/gammes', $this->gammePayload())
            ->assertCreated();
        $gammeId = DB::table('gammes')->where('slug', 'valid-gamme')->value('id');
        $this->putJson("/api/gammes/{$gammeId}", ['slug' => 'valid-gamme'])
            ->assertOk();
    }

    public function test_published_blog_post_resolves_by_its_normalized_slug(): void
    {
        $legacySlug = 'Relax matelas en Tunisie';
        DB::table('blog_posts')->insert([
            'id' => (string) Str::uuid(),
            'title' => $legacySlug,
            'slug' => $legacySlug,
            'content' => 'Article de test.',
            'published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/blog-posts/relax-matelas-en-tunisie')
            ->assertOk()
            ->assertJsonPath('data.slug', $legacySlug);
    }

    public function test_slug_validation_rejects_malformed_values_for_article_gamme_and_updates(): void
    {
        $invalidSlugs = [
            'Uppercase',
            'médico',
            'two words',
            'two--words',
            '-leading',
            'trailing-',
            str_repeat('a', 61),
        ];

        $this->postJson('/api/products', $this->productPayload())->assertCreated();
        $productId = DB::table('products')->where('slug', 'valid-product')->value('id');

        $this->postJson('/api/blog-posts', $this->blogPostPayload())->assertCreated();
        $postId = DB::table('blog_posts')->where('slug', 'valid-article')->value('id');

        $this->postJson('/api/gammes', $this->gammePayload())->assertCreated();
        $gammeId = DB::table('gammes')->where('slug', 'valid-gamme')->value('id');

        foreach ($invalidSlugs as $index => $slug) {
            $this->putJson("/api/products/{$productId}", ['slug' => $slug])
                ->assertUnprocessable();

            $this->postJson('/api/blog-posts', $this->blogPostPayload([
                'slug' => $slug,
                'title' => "Invalid article {$index}",
            ]))->assertUnprocessable();
            $this->putJson("/api/blog-posts/{$postId}", ['slug' => $slug])
                ->assertUnprocessable();

            $this->postJson('/api/gammes', $this->gammePayload([
                'slug' => $slug,
                'name' => "Invalid gamme {$index}",
            ]))->assertUnprocessable();
            $this->putJson("/api/gammes/{$gammeId}", ['slug' => $slug])
                ->assertUnprocessable();
        }
    }

    public function test_product_creation_normalizes_a_supplied_slug_before_validation(): void
    {
        $this->postJson('/api/products', $this->productPayload([
            'name' => 'Médico Matelas+',
            'slug' => 'Médico Matelas+',
        ]))->assertCreated();

        $this->assertDatabaseHas('products', ['slug' => 'medico-matelas-plus']);
    }

    public function test_empty_slugs_are_generated_from_names_and_titles_on_creation(): void
    {
        $this->postJson('/api/products', $this->productPayload([
            'name' => 'Orthopédie Matelas',
            'slug' => '',
        ]))->assertCreated();
        $this->assertDatabaseHas('products', ['slug' => 'orthopedie-matelas']);

        $this->postJson('/api/blog-posts', $this->blogPostPayload([
            'title' => 'Choisir son matelas',
            'slug' => '',
        ]))->assertCreated();
        $this->assertDatabaseHas('blog_posts', ['slug' => 'choisir-son-matelas']);

        $this->postJson('/api/gammes', $this->gammePayload([
            'name' => 'Médico Comfort',
            'slug' => '',
        ]))->assertCreated();
        $this->assertDatabaseHas('gammes', ['slug' => 'medico-comfort']);
    }

    public function test_duplicate_slugs_are_rejected_for_products_articles_and_gammes(): void
    {
        $this->postJson('/api/products', $this->productPayload())->assertCreated();
        $this->postJson('/api/products', $this->productPayload(['name' => 'Another product']))
            ->assertUnprocessable();

        $this->postJson('/api/blog-posts', $this->blogPostPayload())->assertCreated();
        $this->postJson('/api/blog-posts', $this->blogPostPayload(['title' => 'Another article']))
            ->assertUnprocessable();

        $this->postJson('/api/gammes', $this->gammePayload())->assertCreated();
        $this->postJson('/api/gammes', $this->gammePayload(['name' => 'Another gamme']))
            ->assertUnprocessable();
    }

    public function test_article_can_be_updated_without_revalidating_a_legacy_long_slug(): void
    {
        $legacySlug = str_repeat('a', 61);
        $postId = (string) Str::uuid();
        DB::table('blog_posts')->insert([
            'id' => $postId,
            'title' => 'Legacy article',
            'slug' => $legacySlug,
            'content' => 'Legacy content',
            'published' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->putJson("/api/blog-posts/{$postId}", ['excerpt' => 'Updated excerpt'])
            ->assertOk();

        $this->assertDatabaseHas('blog_posts', [
            'id' => $postId,
            'slug' => $legacySlug,
            'excerpt' => 'Updated excerpt',
        ]);
    }

    public function test_product_can_be_updated_without_revalidating_an_unchanged_legacy_slug(): void
    {
        $legacySlug = 'Legacy_Product Matelas';
        $productId = (string) Str::uuid();
        DB::table('products')->insert([
            'id' => $productId,
            'name' => 'Legacy product',
            'slug' => $legacySlug,
            'categorie' => 'Literie',
            'fermete' => 'Medium',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->putJson("/api/products/{$productId}", [
            'name' => 'Legacy product',
            'slug' => $legacySlug,
            'description' => 'Updated description',
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'slug' => $legacySlug,
            'description' => 'Updated description',
        ]);
    }

    public function test_category_slug_is_generated_and_collision_gets_a_suffix_on_create_and_update(): void
    {
        $this->postJson('/api/categories', ['label' => 'Living Room'])
            ->assertCreated();
        $this->assertDatabaseHas('categories', ['label' => 'Living Room', 'slug' => 'living-room']);

        $this->postJson('/api/categories', ['label' => 'Living Room!'])
            ->assertCreated();
        $this->assertDatabaseHas('categories', ['label' => 'Living Room!', 'slug' => 'living-room-2']);

        $this->postJson('/api/categories', ['label' => 'Another category'])
            ->assertCreated();
        $categoryId = DB::table('categories')->where('label', 'Another category')->value('id');

        $this->putJson("/api/categories/{$categoryId}", ['label' => 'Living Room?'])
            ->assertOk();
        $this->assertDatabaseHas('categories', ['label' => 'Living Room?', 'slug' => 'living-room-3']);
    }

    public function test_category_index_exposes_a_canonical_slug_for_legacy_categories_without_one(): void
    {
        DB::table('categories')->insert([
            'id' => (string) Str::uuid(),
            'label' => 'Ortho-médical',
            'slug' => '',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/categories')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'ortho-medical');
    }

    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Valid product',
            'slug' => 'valid-product',
            'categorie' => 'Literie',
            'fermete' => 'Medium',
        ], $overrides);
    }

    private function blogPostPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Valid article',
            'slug' => 'valid-article',
            'content' => 'Article content',
        ], $overrides);
    }

    private function gammePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Valid gamme',
            'slug' => 'valid-gamme',
        ], $overrides);
    }
}
