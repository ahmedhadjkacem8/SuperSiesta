<?php

namespace Tests\Feature;

use App\Models\Gamme;
use App\Models\Product;
use App\Models\SeoBlock;
use App\Models\SeoContentRevision;
use App\Models\SeoFaq;
use App\Models\SeoFlag;
use App\Models\SeoPage;
use App\Models\User;
use App\Models\UserRole;
use App\Services\HomeSeoContent;
use App\Services\HomeSeoContentValidator;
use Database\Seeders\HomeSeoContentSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HomeSeoAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('role');
            $table->timestamps();
        });
        $migration = require base_path('database/migrations/2026_12_05_120000_create_home_seo_content_tables.php');
        $migration->up();
        $medicoProductMigration = require base_path('database/migrations/2026_12_05_140000_add_medico_product_slug_to_seo_pages_table.php');
        $medicoProductMigration->up();
        $revisionBatchMigration = require base_path('database/migrations/2026_12_05_130000_add_batch_id_to_seo_content_revisions.php');
        $revisionBatchMigration->up();

        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('categorie')->nullable();
            $table->string('fermete')->nullable();
            $table->string('gamme')->nullable();
            $table->string('badge')->nullable();
            $table->string('image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        DB::table('products')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Matelas Ortho Medical',
            'slug' => 'ortho-medical',
            'gamme' => 'Medico+',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
            $table->boolean('is_standard')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('gammes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->integer('warranty')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('showrooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('sort_order')->default(0);
        });
        Schema::create('seo_metas', function (Blueprint $table): void {
            $table->id();
            $table->string('page_identifier')->unique();
            $table->string('page_label')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description')->nullable();
            $table->string('og_title')->nullable();
            $table->string('og_description')->nullable();
            $table->text('og_image')->nullable();
            $table->string('og_type')->nullable();
            $table->string('og_locale')->nullable();
            $table->string('meta_robots')->nullable();
            $table->json('json_ld_data')->nullable();
            $table->timestamps();
        });
        Schema::create('categories', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('label');
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('hero_slides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->string('cta_text')->nullable();
            $table->string('cta_link')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('blog_posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('category')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('is_favorite')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('city')->nullable();
            $table->text('message')->nullable();
            $table->integer('rating')->default(5);
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });

        config(['home_seo.delivery_claim_confirmed' => false]);
        Cache::forget(HomeSeoContent::cacheKey());
    }

    public function test_empty_seo_tables_fall_back_to_the_current_config(): void
    {
        $resolved = app(HomeSeoContent::class)->resolve();

        $this->assertSame(config('home_seo.meta.title'), $resolved['meta']['title']);
        $this->assertSame(config('home_seo.blocks.presentation.title'), $resolved['blocks']['presentation']['title']);
        $this->assertSame(config('home_seo.blocks.presentation.cta_label'), $resolved['blocks']['presentation']['cta_label']);
        $this->assertStringNotContainsString(':delivery_', $resolved['blocks']['presentation']['body']);
        $this->assertSame(count(config('home_seo.faq')) - 1, count($resolved['faq']));
    }

    public function test_admin_only_draft_preview_publish_and_restore_flow(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->actingAs($admin, 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        HomeSeoContent::invalidateCache();

        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $beforePublicationResponse = $this->getJson('/api/seo/home-content')->assertOk();
        $cacheControl = $beforePublicationResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('max-age=0', $cacheControl);
        $beforePublication = $beforePublicationResponse->json();
        $original = $beforePublication['blocks']['presentation']['body'];
        $editor['blocks'][0]['body'] = 'Texte éditorial préparé en brouillon.';

        $this->putJson('/api/admin/seo/home-content/draft', $editor)
            ->assertOk()
            ->assertJsonPath('has_draft', true);
        $this->assertSame($original, $this->getJson('/api/seo/home-content')->json('blocks.presentation.body'));
        $this->assertStringNotContainsString(
            'Texte éditorial préparé en brouillon.',
            $this->get('/')->assertOk()->getContent()
        );
        $crawlerHtml = $this->get('/')->getContent();
        preg_match_all('/<script type="application\/ld\+json">([\s\S]*?)<\/script>/', $crawlerHtml, $jsonLdMatches);
        $this->assertStringNotContainsString('Texte éditorial préparé en brouillon.', json_encode($jsonLdMatches[1]));

        $this->postJson('/api/admin/seo/home-content/preview', $editor)
            ->assertOk()
            ->assertJsonPath('preview.blocks.presentation.body', $editor['blocks'][0]['body']);
        $this->postJson('/api/admin/seo/home-content/publish', [])
            ->assertOk()
            ->assertJsonPath('has_draft', false);
        $afterPublication = $this->getJson('/api/seo/home-content')->assertOk()->json();
        $this->assertSame('Texte éditorial préparé en brouillon.', $afterPublication['blocks']['presentation']['body']);
        $this->assertNotSame($original, $afterPublication['blocks']['presentation']['body']);

        $presentationId = SeoBlock::query()->where('block_key', 'presentation')->value('id');
        $publishRevision = SeoContentRevision::query()
            ->where('subject_type', 'block')
            ->where('subject_id', $presentationId)
            ->where('action', 'published')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(config('home_seo.blocks.presentation.body'), $publishRevision->old_value['body']);
        $this->assertSame('Texte éditorial préparé en brouillon.', $publishRevision->new_value['body']);
        $this->assertNotNull($publishRevision->batch_id);
        $this->postJson("/api/admin/seo/home-content/revisions/{$publishRevision->id}/restore", [])
            ->assertOk()
            ->assertJsonPath('has_draft', true);
        $this->assertSame(
            'Texte éditorial préparé en brouillon.',
            $this->getJson('/api/seo/home-content')->json('blocks.presentation.body')
        );
        $this->assertDatabaseHas('seo_content_revisions', [
            'subject_type' => 'block',
            'subject_id' => $presentationId,
            'action' => 'restored',
        ]);
    }

    public function test_admin_can_select_another_product_and_the_product_url_tracks_it(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        DB::table('seo_blocks')
            ->where('page_key', 'home')
            ->where('block_key', 'medico')
            ->update([
                'body' => 'Produit :medico_name. :medico_warranty_sentence',
            ]);
        DB::table('products')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Matelas Soft',
            'slug' => 'soft-mattress',
            'gamme' => 'Soft+',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $adminResponse = $this->getJson('/api/admin/seo/home-content')->assertOk();
        $editor = $adminResponse->json('editor');
        $this->assertSame(
            'Produit :produit_name. :produit_warranty_sentence',
            collect($editor['blocks'])->firstWhere('block_key', 'medico')['body']
        );
        $this->assertContains(
            'soft-mattress',
            array_column($adminResponse->json('products'), 'slug')
        );
        $editor['page']['medico_product_slug'] = 'soft-mattress';

        $this->putJson('/api/admin/seo/home-content/draft', $editor)
            ->assertOk()
            ->assertJsonPath('editor.page.medico_product_slug', 'soft-mattress');
        $this->getJson('/api/seo/home-content')
            ->assertOk()
            ->assertJsonPath('blocks.medico.cta_url', '/produit/ortho-medical');
        $this->postJson('/api/admin/seo/home-content/preview', $editor)
            ->assertOk()
            ->assertJsonPath('preview.blocks.medico.cta_url', '/produit/soft-mattress')
            ->assertJsonPath('preview.facts.medico.slug', 'soft-mattress');
        $this->postJson('/api/admin/seo/home-content/publish', [])->assertOk();

        $this->getJson('/api/seo/home-content')
            ->assertOk()
            ->assertJsonPath('blocks.medico.cta_url', '/produit/soft-mattress')
            ->assertJsonPath('facts.medico.slug', 'soft-mattress');

        $revision = SeoContentRevision::query()
            ->where('subject_type', 'page')
            ->where('action', 'draft_saved')
            ->firstOrFail();
        $this->assertSame('ortho-medical', $revision->old_value['medico_product_slug']);
        $this->assertSame('soft-mattress', $revision->new_value['medico_product_slug']);
    }

    public function test_admin_routes_reject_non_admin_users(): void
    {
        $admin = $this->createUserWithRole('admin');
        app(HomeSeoContentSeeder::class)->run();
        $editor = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/seo/home-content')
            ->assertOk()
            ->json('editor');
        $revision = SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => 'block',
            'subject_id' => SeoBlock::query()->where('block_key', 'presentation')->value('id'),
            'action' => 'published',
            'batch_id' => (string) \Illuminate\Support\Str::uuid(),
            'old_value' => ['title' => 'Ancien titre'],
            'new_value' => ['title' => 'Titre courant'],
            'user_id' => $admin->id,
        ]);
        $this->actingAs($this->createUserWithRole('user'), 'sanctum');

        $this->getJson('/api/admin/seo/home-content')->assertForbidden();
        $this->getJson('/api/admin/seo/home-content/history')->assertForbidden();
        $this->postJson('/api/admin/seo/home-content/preview', $editor)->assertForbidden();
        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertForbidden();
        $this->postJson('/api/admin/seo/home-content/publish', [])->assertForbidden();
        $this->postJson("/api/admin/seo/home-content/revisions/{$revision->id}/restore", [])->assertForbidden();
        $this->postJson("/api/admin/seo/home-content/revisions/batches/{$revision->batch_id}/restore", [])->assertForbidden();
        $this->putJson('/api/admin/seo/home-content/flags/delivery-claim', [
            'value' => true,
            'confirmed' => true,
        ])->assertForbidden();
    }

    public function test_seeder_is_idempotent_and_never_overwrites_edited_content(): void
    {
        app(HomeSeoContentSeeder::class)->run();
        $page = SeoPage::query()->where('page_key', 'home')->firstOrFail();
        $block = SeoBlock::query()->where('block_key', 'presentation')->firstOrFail();
        $faq = SeoFaq::query()->where('faq_key', 'faq-01')->firstOrFail();
        $flag = SeoFlag::query()->where('key', 'delivery_claim_confirmed')->firstOrFail();

        $page->update(['meta_title' => 'Titre manuel']);
        $block->update(['body' => 'Texte manuel']);
        $faq->update(['answer' => 'Réponse manuelle', 'position' => 999]);
        $flag->update(['value' => true]);
        $counts = [
            SeoPage::query()->count(),
            SeoBlock::query()->count(),
            SeoFaq::query()->count(),
            SeoFlag::query()->count(),
        ];

        app(HomeSeoContentSeeder::class)->run();
        app(HomeSeoContentSeeder::class)->run();

        $this->assertSame($counts, [
            SeoPage::query()->count(),
            SeoBlock::query()->count(),
            SeoFaq::query()->count(),
            SeoFlag::query()->count(),
        ]);
        $this->assertSame('Titre manuel', $page->fresh()->meta_title);
        $this->assertSame('Texte manuel', $block->fresh()->body);
        $this->assertSame('Réponse manuelle', $faq->fresh()->answer);
        $this->assertSame(999, $faq->fresh()->position);
        $this->assertTrue((bool) $flag->fresh()->value);
    }

    public function test_saving_an_unchanged_draft_creates_no_revisions_or_version_change(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $version = SeoPage::query()->where('page_key', 'home')->value('version');

        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertOk();

        $this->assertSame(0, SeoContentRevision::query()->count());
        $this->assertSame($version, SeoPage::query()->where('page_key', 'home')->value('version'));
    }

    public function test_saving_one_changed_block_creates_one_revision_with_published_comparison(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $block = SeoBlock::query()->where('block_key', 'presentation')->firstOrFail();
        $publishedBody = $block->body;
        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $editor['blocks'][0]['body'] = 'Un seul bloc modifié.';

        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertOk();

        $revision = SeoContentRevision::query()->where('action', 'draft_saved')->firstOrFail();
        $this->assertSame(1, SeoContentRevision::query()->count());
        $this->assertSame('block', $revision->subject_type);
        $this->assertSame($publishedBody, $revision->old_value['body']);
        $this->assertSame('Un seul bloc modifié.', $revision->new_value['body']);
        $this->assertNotNull($revision->batch_id);
    }

    public function test_history_groups_a_save_and_restores_the_entire_operation(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $block = SeoBlock::query()->where('block_key', 'presentation')->firstOrFail();
        $faq = SeoFaq::query()->where('faq_key', 'faq-01')->firstOrFail();
        $publishedBody = $block->body;
        $publishedAnswer = $faq->answer;
        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $editor['blocks'][0]['body'] = 'Bloc modifié pour le batch.';
        $editor['faqs'][0]['answer'] = 'FAQ modifiée pour le batch.';

        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertOk();

        $revisions = SeoContentRevision::query()->where('action', 'draft_saved')->get();
        $this->assertCount(2, $revisions);
        $this->assertCount(1, $revisions->pluck('batch_id')->unique());
        $batchId = $revisions->first()->batch_id;
        $history = $this->getJson('/api/admin/seo/home-content/history?action=draft_saved')
            ->assertOk()
            ->json();
        $this->assertSame(1, $history['pagination']['total']);
        $this->assertCount(2, $history['operations'][0]['items']);
        $this->assertStringContainsString('Bloc', $history['operations'][0]['items'][0]['label']);
        $this->assertStringContainsString('FAQ —', $history['operations'][0]['items'][1]['label']);

        $this->postJson("/api/admin/seo/home-content/revisions/batches/{$batchId}/restore")
            ->assertOk()
            ->assertJsonPath('has_draft', true);

        $this->assertSame($publishedBody, $block->fresh()->draft['body']);
        $this->assertSame($publishedAnswer, $faq->fresh()->draft['answer']);
        $restorations = SeoContentRevision::query()->where('action', 'restored')->get();
        $this->assertCount(2, $restorations);
        $this->assertCount(1, $restorations->pluck('batch_id')->unique());
    }

    public function test_history_filters_and_paginates_operations_while_showing_legacy_revisions(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->actingAs($admin, 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $olderBatch = (string) \Illuminate\Support\Str::uuid();
        $newerBatch = (string) \Illuminate\Support\Str::uuid();
        SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => 'block',
            'subject_id' => SeoBlock::query()->where('block_key', 'presentation')->value('id'),
            'action' => 'draft_saved',
            'batch_id' => $olderBatch,
            'old_value' => ['body' => 'Avant'],
            'new_value' => ['body' => 'Après'],
            'user_id' => $admin->id,
            'created_at' => now()->subDays(2),
        ]);
        SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => 'faq',
            'subject_id' => SeoFaq::query()->where('faq_key', 'faq-01')->value('id'),
            'action' => 'draft_saved',
            'batch_id' => $olderBatch,
            'old_value' => ['question' => 'Question avant'],
            'new_value' => ['question' => 'Question après'],
            'user_id' => $admin->id,
            'created_at' => now()->subDays(2),
        ]);
        SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => 'page',
            'subject_id' => SeoPage::query()->where('page_key', 'home')->value('id'),
            'action' => 'draft_saved',
            'batch_id' => $newerBatch,
            'old_value' => ['meta_title' => 'Ancien'],
            'new_value' => ['meta_title' => 'Nouveau'],
            'user_id' => $admin->id,
            'created_at' => now()->subDay(),
        ]);
        SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => 'block',
            'subject_id' => SeoBlock::query()->where('block_key', 'guide')->value('id'),
            'action' => 'published',
            'old_value' => ['title' => 'Ancien guide'],
            'new_value' => ['block_key' => 'guide', 'position' => 20, 'title' => 'Guide'],
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        $firstPage = $this->getJson('/api/admin/seo/home-content/history?action=draft_saved&per_page=1')
            ->assertOk()
            ->json();
        $this->assertSame(2, $firstPage['pagination']['total']);
        $this->assertSame(2, $firstPage['pagination']['last_page']);
        $this->assertSame($newerBatch, $firstPage['operations'][0]['batch_id']);

        $secondPage = $this->getJson('/api/admin/seo/home-content/history?action=draft_saved&per_page=1&page=2')
            ->assertOk()
            ->json();
        $this->assertSame($olderBatch, $secondPage['operations'][0]['batch_id']);
        $this->assertCount(2, $secondPage['operations'][0]['items']);

        $filtered = $this->getJson(
            '/api/admin/seo/home-content/history?action=draft_saved&type=faq'
                . '&date_from=' . now()->subDays(3)->format('Y-m-d')
                . '&date_to=' . now()->subDay()->format('Y-m-d')
        )->assertOk()->json();
        $this->assertSame(1, $filtered['pagination']['total']);
        $this->assertSame($olderBatch, $filtered['operations'][0]['batch_id']);

        $legacy = $this->getJson('/api/admin/seo/home-content/history?action=published')
            ->assertOk()
            ->json('operations.0');
        $this->assertNull($legacy['batch_id']);
        $this->assertStringStartsWith('legacy-', $legacy['id']);
        $this->assertSame('Bloc 20 — Guide', $legacy['items'][0]['label']);
    }

    public function test_stale_draft_version_is_rejected_with_conflict(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $firstRead = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $firstRead['blocks'][0]['body'] = 'Première modification.';
        $this->putJson('/api/admin/seo/home-content/draft', $firstRead)->assertOk();

        $staleRead = $firstRead;
        $staleRead['version'] = 1;
        $staleRead['blocks'][0]['body'] = 'Écriture périmée.';
        $this->putJson('/api/admin/seo/home-content/draft', $staleRead)
            ->assertStatus(409)
            ->assertJsonPath('current_version', 2);
        $this->assertDatabaseMissing('seo_blocks', [
            'block_key' => 'presentation',
            'draft->body' => 'Écriture périmée.',
        ]);
    }

    public function test_public_api_and_crawler_never_serve_any_draft_to_an_authenticated_admin(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $editor['page']['meta_title'] = 'DRAFT_META_DO_NOT_EXPOSE';
        $editor['blocks'][0]['body'] = 'DRAFT_BLOCK_DO_NOT_EXPOSE';
        $editor['faqs'][0]['answer'] = 'DRAFT_FAQ_DO_NOT_EXPOSE';
        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertOk();

        $publicApi = json_encode($this->getJson('/api/seo/home-content')->assertOk()->json());
        $crawlerHtml = $this->get('/')->assertOk()->getContent();

        foreach (['DRAFT_META_DO_NOT_EXPOSE', 'DRAFT_BLOCK_DO_NOT_EXPOSE', 'DRAFT_FAQ_DO_NOT_EXPOSE'] as $secret) {
            $this->assertStringNotContainsString($secret, $publicApi);
            $this->assertStringNotContainsString($secret, $crawlerHtml);
        }
        preg_match_all(
            '/<script type="application\/ld\+json">([\s\S]*?)<\/script>/',
            $crawlerHtml,
            $jsonLdMatches
        );
        foreach (['DRAFT_META_DO_NOT_EXPOSE', 'DRAFT_BLOCK_DO_NOT_EXPOSE', 'DRAFT_FAQ_DO_NOT_EXPOSE'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($jsonLdMatches[1]));
        }
    }

    public function test_direct_database_html_injection_is_sanitized_when_served(): void
    {
        app(HomeSeoContentSeeder::class)->run();
        DB::table('seo_blocks')->where('block_key', 'presentation')->update([
            'body' => '<p onclick="evil()">Visible <script>alert(1)</script><a href="/boutique" onmouseover="evil()">lien</a></p>',
        ]);
        DB::table('seo_faqs')->where('faq_key', 'faq-01')->update([
            'answer' => '<img src=x onerror=evil()>Texte FAQ',
        ]);
        HomeSeoContent::invalidateCache();

        $publicJson = json_encode($this->getJson('/api/seo/home-content')->assertOk()->json());
        $crawlerHtml = $this->get('/')->assertOk()->getContent();

        foreach ([$publicJson, $crawlerHtml] as $output) {
            $this->assertStringNotContainsString('<script>alert(1)</script>', $output);
            $this->assertStringNotContainsString('<img', $output);
            $this->assertStringNotContainsString('onclick=', $output);
            $this->assertStringNotContainsString('onmouseover=', $output);
            $this->assertStringNotContainsString('onerror=', $output);
        }
        $this->assertStringContainsString('Visible', $publicJson);
        $this->assertStringContainsString('Texte FAQ', $publicJson);
    }

    public function test_publication_restore_and_flag_changes_invalidate_warm_content_cache(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $before = app(HomeSeoContent::class)->resolve()['blocks']['presentation']['body'];

        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $editor['blocks'][0]['body'] = 'Contenu publié après warmup.';
        $this->putJson('/api/admin/seo/home-content/draft', $editor)->assertOk();
        app(HomeSeoContent::class)->resolve();
        $this->assertTrue(Cache::has(HomeSeoContent::cacheKey()));
        $this->postJson('/api/admin/seo/home-content/publish', [])->assertOk();
        $this->assertFalse(Cache::has(HomeSeoContent::cacheKey()));
        $this->assertNotSame($before, app(HomeSeoContent::class)->resolve()['blocks']['presentation']['body']);
        $this->assertSame('Contenu publié après warmup.', app(HomeSeoContent::class)->resolve()['blocks']['presentation']['body']);

        $revision = SeoContentRevision::query()
            ->where('subject_type', 'block')
            ->where('subject_id', SeoBlock::query()->where('block_key', 'presentation')->value('id'))
            ->where('action', 'published')
            ->latest('id')
            ->firstOrFail();
        $expectedRestoredBody = $before;
        $this->assertTrue(Cache::has(HomeSeoContent::cacheKey()));
        $this->postJson("/api/admin/seo/home-content/revisions/{$revision->id}/restore", [])->assertOk();
        $this->assertFalse(Cache::has(HomeSeoContent::cacheKey()));
        $this->assertSame('Contenu publié après warmup.', app(HomeSeoContent::class)->resolve()['blocks']['presentation']['body']);
        $this->postJson('/api/admin/seo/home-content/publish', [])->assertOk();
        $this->assertSame($expectedRestoredBody, app(HomeSeoContent::class)->resolve()['blocks']['presentation']['body']);

        $this->assertTrue(Cache::has(HomeSeoContent::cacheKey()));
        $this->putJson('/api/admin/seo/home-content/flags/delivery-claim', [
            'value' => true,
            'confirmed' => true,
        ])->assertOk();
        $this->assertFalse(Cache::has(HomeSeoContent::cacheKey()));
        $this->assertStringContainsString(
            'livraison gratuite',
            app(HomeSeoContent::class)->resolve()['meta']['description']
        );
    }

    public function test_flag_confirmation_controls_public_blocks_and_faq(): void
    {
        $admin = $this->createUserWithRole('admin');
        $this->actingAs($admin, 'sanctum');
        app(HomeSeoContentSeeder::class)->run();

        $this->putJson('/api/admin/seo/home-content/flags/delivery-claim', [
            'value' => true,
            'confirmed' => true,
        ])->assertOk();
        $confirmed = $this->getJson('/api/seo/home-content')->assertOk()->json();
        $this->assertStringContainsString('livraison gratuite', $confirmed['meta']['description']);
        $this->assertContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($confirmed['faq'], 'question')
        );
        $this->assertDatabaseHas('seo_content_revisions', [
            'subject_type' => 'flag',
            'action' => 'flag_updated',
        ]);

        $this->putJson('/api/admin/seo/home-content/flags/delivery-claim', [
            'value' => false,
            'confirmed' => true,
        ])->assertOk();
        $unconfirmed = $this->getJson('/api/seo/home-content')->assertOk()->json();
        $this->assertStringNotContainsString('livraison gratuite', $unconfirmed['meta']['description']);
        $this->assertNotContains(
            'Super Siesta propose-t-elle la livraison gratuite ?',
            array_column($unconfirmed['faq'], 'question')
        );
    }

    public function test_invalid_content_is_rejected_before_it_can_be_saved_or_published(): void
    {
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum');
        app(HomeSeoContentSeeder::class)->run();
        $editor = $this->getJson('/api/admin/seo/home-content')->assertOk()->json('editor');
        $endpoint = '/api/admin/seo/home-content/preview';

        $unknownVariable = $editor;
        $unknownVariable['blocks'][0]['body'] .= ' :unknown_value';
        $this->postJson($endpoint, $unknownVariable)->assertUnprocessable();

        $twoHeadings = $editor;
        $twoHeadings['blocks'][0]['body'] = '<h1>Un</h1><h1>Deux</h1>';
        $this->postJson($endpoint, $twoHeadings)->assertUnprocessable();

        $invalidLink = $editor;
        $invalidLink['blocks'][0]['cta_url'] = '/route-qui-nexiste-pas';
        $this->postJson($endpoint, $invalidLink)->assertUnprocessable();

        $fixedMedicoLink = $editor;
        $medicoIndex = array_search('medico', array_column($fixedMedicoLink['blocks'], 'block_key'), true);
        $fixedMedicoLink['blocks'][$medicoIndex]['cta_url'] = '/produit/ortho-medical';
        $this->postJson($endpoint, $fixedMedicoLink)->assertUnprocessable();

        $unknownProduct = $editor;
        $unknownProduct['page']['medico_product_slug'] = 'produit-inexistant';
        $this->postJson($endpoint, $unknownProduct)->assertUnprocessable();

        $forbiddenHtml = $editor;
        $forbiddenHtml['blocks'][0]['body'] = '<script>alert(1)</script>';
        $this->postJson($endpoint, $forbiddenHtml)->assertUnprocessable();
    }

    public function test_array_cache_resolves_without_database_queries_after_warmup(): void
    {
        app(HomeSeoContentSeeder::class)->run();
        HomeSeoContent::invalidateCache();
        $service = app(HomeSeoContent::class);
        $service->resolve();

        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $service->resolve();

        $this->assertSame(0, $queries);
    }

    public function test_database_cache_hit_queries_only_the_shared_cache_table(): void
    {
        Schema::create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        app(HomeSeoContentSeeder::class)->run();
        Cache::setDefaultDriver('database');
        Cache::forget(HomeSeoContent::cacheKey());
        $service = app(HomeSeoContent::class);
        $service->resolve();

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $service->resolve();

        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertStringContainsString('cache', $query);
            $this->assertStringNotContainsString('seo_pages', $query);
            $this->assertStringNotContainsString('seo_blocks', $query);
            $this->assertStringNotContainsString('seo_faqs', $query);
        }
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::query()->create([
            'name' => ucfirst($role),
            'email' => $role . '@example.test',
            'password' => 'password',
        ]);
        UserRole::query()->create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }
}
