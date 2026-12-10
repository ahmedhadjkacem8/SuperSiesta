<?php

namespace App\Services;

use App\Models\Gamme;
use App\Models\Product;
use App\Models\SeoBlock;
use App\Models\SeoFaq;
use App\Models\SeoFlag;
use App\Models\SeoPage;
use App\Models\Showroom;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
use PDOException;

class HomeSeoContent
{
    public const CACHE_KEY = 'seo.home_content.resolved.v2';
    public const CACHE_SCHEMA_VERSION = 1; // Increment when the resolution logic changes.

    private const CACHE_INVALIDATION_KEY = 'seo.home_content.invalidation_version';

    private static ?string $configFileHash = null;

    public function resolve(): array
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(30), fn (): array => $this->build());
    }

    public static function invalidateCache(): void
    {
        Cache::forever(self::CACHE_INVALIDATION_KEY, (string) Str::uuid());
        SeoRenderCache::bump();
    }

    public static function cacheKey(): string
    {
        return self::buildCacheKey(
            self::CACHE_SCHEMA_VERSION,
            self::configFileHash(),
            self::invalidationVersion()
        );
    }

    private static function invalidationVersion(): string
    {
        $version = Cache::get(self::CACHE_INVALIDATION_KEY);
        if (is_string($version) && $version !== '') {
            return $version;
        }

        $version = (string) Str::uuid();
        Cache::forever(self::CACHE_INVALIDATION_KEY, $version);

        return $version;
    }

    private static function configFileHash(): string
    {
        if (self::$configFileHash === null) {
            $hash = md5_file(config_path('home_seo.php'));
            if ($hash === false) {
                throw new \RuntimeException('Unable to hash config/home_seo.php for the homepage SEO cache.');
            }

            self::$configFileHash = $hash;
        }

        return self::$configFileHash;
    }

    private static function buildCacheKey(int $schemaVersion, string $configHash, string $invalidationVersion): string
    {
        return self::CACHE_KEY
            . '.schema-' . $schemaVersion
            . '.config-' . $configHash
            . '.invalidation-' . $invalidationVersion;
    }

    public function preview(array $payload): array
    {
        $published = $this->publishedContent() ?? $this->fallbackContent();
        $blocks = [];
        foreach ($payload['blocks'] as $block) {
            $blocks[$block['block_key']] = $block;
        }
        $blocks['faq_title'] = $payload['page']['faq_title'];

        $content = [
            'meta' => [
                'title' => $payload['page']['meta_title'],
                'description' => $payload['page']['meta_description'],
            ],
            'medico_product_slug' => $payload['page']['medico_product_slug'],
            'blocks' => $blocks,
            'faq' => array_map(static function (array $faq): array {
                $faq['requires_variables'] = $faq['requires_variables'] ?? [];
                return $faq;
            }, $payload['faqs']),
            'delivery_claim_confirmed' => $published['delivery_claim_confirmed'],
        ];

        return $this->buildContent($content, true);
    }

    private function build(): array
    {
        $catalogueAvailable = true;
        try {
            $content = $this->publishedContent() ?? $this->fallbackContent();
        } catch (QueryException|PDOException $exception) {
            Log::warning('Unable to read published homepage SEO content; using config fallback.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $content = $this->fallbackContent();
            $catalogueAvailable = false;
        }

        return $this->buildContent($content, $catalogueAvailable);
    }

    private function buildContent(array $content, bool $catalogueAvailable): array
    {
        try {
            $gammes = $catalogueAvailable
                ? Gamme::query()->orderBy('sort_order')->get(['name', 'warranty'])
                : collect();
            $products = $catalogueAvailable
                ? Product::query()->orderBy('name')->get(['name', 'slug', 'gamme'])
                : collect();
            $showroomNames = $catalogueAvailable
                ? Showroom::query()
                    ->orderBy('sort_order')
                    ->get(['name'])
                    ->pluck('name')
                    ->map(static fn (?string $name): string => trim((string) $name))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all()
                : [];
        } catch (QueryException|PDOException $exception) {
            Log::warning('Unable to resolve dynamic homepage SEO values; using empty catalog facts.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $gammes = collect();
            $products = collect();
            $showroomNames = [];
        }
        $mattressProductSlugs = array_fill_keys(
            config('home_seo.mattress_product_slugs', []),
            true
        );

        $gammesByName = $gammes->keyBy(
            fn (Gamme $gamme): string => $this->nameKey($gamme->name)
        );
        $rangeNames = [];
        $ranges = [];
        foreach ($gammes as $gamme) {
            $rangeNames[$gamme->name] = $this->displayName($gamme->name);
            $ranges[] = [
                'source_name' => $gamme->name,
                'display_name' => $this->displayName($gamme->name),
            ];
        }

        $availableMattressGammes = [];
        foreach ($products as $product) {
            if (!isset($mattressProductSlugs[$product->slug]) || trim((string) $product->gamme) === '') {
                continue;
            }

            $gamme = $gammesByName->get($this->nameKey((string) $product->gamme));
            if ($gamme !== null) {
                $availableMattressGammes[$this->nameKey($gamme->name)] = $this->displayName($gamme->name);
            }
        }
        $resolveRangeNames = fn (array $requestedNames): array => array_values(array_unique(array_filter(array_map(
            fn (string $name): ?string => $availableMattressGammes[$this->nameKey($name)] ?? null,
            $requestedNames
        ))));
        $guideRangeNames = $resolveRangeNames(config('home_seo.guide_range_names', []));
        $faqRangeNames = $resolveRangeNames(config('home_seo.faq_range_names', []));
        $productFacts = $products->mapWithKeys(function (Product $product) use ($gammesByName, $mattressProductSlugs): array {
            $gamme = $gammesByName->get($this->nameKey((string) $product->gamme));
            $warranty = (int) ($gamme?->warranty ?? 0);
            $facts = [
                'name' => $this->displayName((string) ($product->gamme ?: $product->name)),
                'slug' => (string) $product->slug,
                'is_mattress' => isset($mattressProductSlugs[$product->slug]),
            ];

            if ($warranty > 0) {
                $facts['warranty_years'] = $warranty;
            }

            return [$product->slug => $facts];
        });

        $medico = $productFacts->get((string) ($content['medico_product_slug'] ?? config('home_seo.medico_product_slug', 'ortho-medical')));
        if ($medico !== null) {
            $medicoDetails = [];
            if (isset($medico['warranty_years'])) {
                $medicoDetails[] = 'Garantie : ' . $medico['warranty_years'] . ' ans.';
            }
            $medico['details'] = implode(' ', $medicoDetails);
            $medico['image_alt'] = 'Matelas ' . $medico['name'] . ' de Super Siesta';
        }

        $warranties = $productFacts
            ->filter(fn (array $facts): bool => $facts['is_mattress'] && isset($facts['warranty_years']))
            ->pluck('warranty_years')
            ->unique()
            ->sort()
            ->values();
        $tokens = [
            ':produit_name' => $medico['name'] ?? '',
            ':produit_warranty_sentence' => isset($medico['warranty_years'])
                ? 'Sa garantie est de ' . $medico['warranty_years'] . ' ans.'
                : '',
            ':medico_name' => $medico['name'] ?? '',
            ':medico_details' => $medico['details'] ?? '',
            ':medico_warranty_sentence' => isset($medico['warranty_years'])
                ? 'Sa garantie est de ' . $medico['warranty_years'] . ' ans.'
                : '',
            ':product_url' => isset($medico['slug']) && $medico['slug'] !== ''
                ? '/produit/' . $medico['slug']
                : '',
            ':medico_warranty' => isset($medico['warranty_years']) ? (string) $medico['warranty_years'] : '',
            ':warranty_range' => $this->warrantyRangeText($warranties),
            ':min_warranty' => $warranties->isNotEmpty() ? (string) $warranties->first() : '',
            ':max_warranty' => $warranties->isNotEmpty() ? (string) $warranties->last() : '',
            ':featured_range_sentence' => $guideRangeNames !== []
                ? ' Découvrez nos gammes ' . $this->frenchList($guideRangeNames) . ' pour trouver le matelas adapté à vos besoins.'
                : '',
            ':faq_range_sentence' => $faqRangeNames !== []
                ? ' Découvrez notamment ' . $this->frenchList($faqRangeNames) . '.'
                : '',
            ':showrooms_intro' => $showroomNames !== []
                ? 'Vous recherchez un magasin spécialisé dans la vente de matelas à Tunis ? Super Siesta vous accueille dans ses showrooms : '
                    . $this->frenchList($showroomNames)
                    . '. Nos conseillers vous accompagnent dans le choix de votre matelas selon votre morphologie, votre budget et vos préférences de confort.'
                : '',
        ];
        $deliveryClaimConfirmed = (bool) $content['delivery_claim_confirmed'];
        $tokens += [
            ':delivery_presentation' => $deliveryClaimConfirmed
                ? ' et de la livraison gratuite partout en Tunisie'
                : '',
            ':delivery_prices' => $deliveryClaimConfirmed
                ? ' et commandez avec livraison gratuite en Tunisie'
                : '',
            ':delivery_showrooms' => $deliveryClaimConfirmed
                ? ' avec livraison gratuite partout en Tunisie'
                : '',
            ':delivery_meta' => $deliveryClaimConfirmed
                ? ' Profitez de la livraison gratuite.'
                : '',
            ':delivery_faq' => $deliveryClaimConfirmed ? 'confirmed' : '',
            ':showrooms_faq' => $showroomNames !== []
                ? ' ou dans nos showrooms : ' . $this->frenchList($showroomNames)
                : '',
        ];

        $blocks = [];
        foreach ($content['blocks'] as $key => $block) {
            if ($key === 'medico' && $medico === null) {
                continue;
            }
            if ($key === 'medico' && is_array($block)) {
                $block['cta_url'] = ':product_url';
            }

            if (is_array($block) && (
                !($block['enabled'] ?? true)
                || array_filter(
                    $block['requires_variables'] ?? [],
                    fn (string $token): bool => ($tokens[$token] ?? '') === ''
                ) !== []
            )) {
                continue;
            }

            $blocks[$key] = is_array($block)
                ? array_map(
                    function (mixed $value) use ($tokens): mixed {
                        if (!is_string($value)) {
                            return $value;
                        }

                        $resolved = $this->resolveTemplate($value, $tokens);
                        return $this->sanitizeDisplayHtml($resolved);
                    },
                    $block
                )
                : $this->resolveTemplate((string) $block, $tokens);
        }

        $faq = [];
        foreach ($content['faq'] as $item) {
            if (!($item['enabled'] ?? true)) {
                continue;
            }
            $requiredTokens = $item['requires_variables'] ?? [];
            if (array_filter($requiredTokens, fn (string $token): bool => ($tokens[$token] ?? '') === '') !== []) {
                continue;
            }

            $question = $this->resolveTemplate($item['question'] ?? '', $tokens);
            $answer = $this->sanitizeDisplayHtml($this->resolveTemplate($item['answer'] ?? '', $tokens));
            if ($question !== '' && $answer !== '') {
                $faq[] = ['question' => $question, 'answer' => $answer];
            }
        }

        $meta = $content['meta'];
        if (isset($meta['description']) && is_string($meta['description'])) {
            $meta['description'] = $this->resolveTemplate($meta['description'], $tokens);
        }
        if (isset($meta['title']) && is_string($meta['title'])) {
            $meta['title'] = $this->resolveTemplate($meta['title'], $tokens);
        }

        $facts = [];
        if ($medico !== null) {
            unset($medico['is_mattress']);
            $facts['medico'] = $medico;
        }
        if ($warranties->isNotEmpty()) {
            $facts['warranty_range'] = [
                'min' => $warranties->first(),
                'max' => $warranties->last(),
            ];
        }

        return [
            'meta' => $meta,
            'blocks' => $blocks,
            'faq' => $faq,
            'ranges' => $ranges,
            'range_names' => $rangeNames,
            'facts' => $facts,
        ];
    }

    private function publishedContent(): ?array
    {
        foreach (['seo_pages', 'seo_blocks', 'seo_faqs', 'seo_flags'] as $table) {
            if (!Schema::hasTable($table)) {
                return null;
            }
        }

        $page = SeoPage::query()->where('page_key', 'home')->first();
        if ($page === null) {
            return null;
        }

        $blockRows = SeoBlock::query()->where('page_key', 'home')->orderBy('position')->get();
        $faqRows = SeoFaq::query()->where('page_key', 'home')->orderBy('position')->get();
        if ($blockRows->isEmpty() && $faqRows->isEmpty()) {
            return null;
        }

        $blocks = $blockRows->mapWithKeys(static fn (SeoBlock $block): array => [
            $block->block_key => [
                'title' => $block->title,
                'body' => $block->body,
                'cta_label' => $block->cta_label,
                'cta_url' => $block->cta_url,
                'enabled' => $block->enabled,
                'requires_variables' => $block->requires_variables ?? [],
                'position' => $block->position,
            ],
        ])->all();
        $blocks['faq_title'] = $page->faq_title;

        return [
            'meta' => [
                'title' => $page->meta_title,
                'description' => $page->meta_description,
            ],
            'medico_product_slug' => $page->medico_product_slug ?? config('home_seo.medico_product_slug', 'ortho-medical'),
            'blocks' => $blocks,
            'faq' => $faqRows->map(static fn (SeoFaq $faq): array => [
                'question' => $faq->question,
                'answer' => $faq->answer,
                'enabled' => $faq->enabled,
                'requires_variables' => $faq->requires_variables ?? [],
                'position' => $faq->position,
            ])->all(),
            'delivery_claim_confirmed' => (bool) (
                SeoFlag::query()->where('page_key', 'home')->where('key', 'delivery_claim_confirmed')->value('value')
                ?? config('home_seo.delivery_claim_confirmed', false)
            ),
        ];
    }

    private function fallbackContent(): array
    {
        $config = config('home_seo');

        return [
            'meta' => $config['meta'],
            'medico_product_slug' => $config['medico_product_slug'] ?? 'ortho-medical',
            'blocks' => $config['blocks'],
            'faq' => array_map(static function (array $faq): array {
                $faq['requires_variables'] = $faq['requires'] ?? [];
                unset($faq['requires']);
                return $faq;
            }, $config['faq']),
            'delivery_claim_confirmed' => (bool) ($config['delivery_claim_confirmed'] ?? false),
        ];
    }

    private function sanitizeDisplayHtml(string $value): string
    {
        return app(HomeSeoContentValidator::class)->sanitizeForDisplay($value);
    }

    private function warrantyRangeText($warranties): string
    {
        if ($warranties->isEmpty()) {
            return '';
        }

        $minimum = $warranties->first();
        $maximum = $warranties->last();

        return $minimum === $maximum
            ? 'La garantie des matelas actuellement référencés est de ' . $minimum . ' ans.'
            : 'Les garanties des matelas actuellement référencés vont de ' . $minimum . ' à ' . $maximum . ' ans selon le modèle.';
    }

    private function resolveTemplate(string $template, array $tokens): string
    {
        $resolved = strtr($template, $tokens);
        $resolved = preg_replace('/\s+([,.;])/u', '$1', $resolved) ?? $resolved;
        $resolved = preg_replace('/\s{2,}/u', ' ', $resolved) ?? $resolved;

        return trim($resolved);
    }

    private function frenchList(array $items): string
    {
        if (count($items) < 2) {
            return $items[0] ?? '';
        }

        $last = array_pop($items);

        return implode(', ', $items) . ' et ' . $last;
    }

    private function displayName(string $name): string
    {
        $trimmed = trim($name);
        $normalized = preg_replace('/\s+\+/u', '+', $trimmed);

        return $normalized === null ? $trimmed : $normalized;
    }

    private function nameKey(string $name): string
    {
        return Str::lower($this->displayName($name));
    }
}
