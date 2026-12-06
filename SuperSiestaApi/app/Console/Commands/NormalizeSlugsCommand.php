<?php

namespace App\Console\Commands;

use App\Models\BlogPost;
use App\Models\Categorie;
use App\Models\Gamme;
use App\Models\Product;
use App\Models\SeoMeta;
use App\Services\SlugRedirectService;
use App\Support\Slug;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class NormalizeSlugsCommand extends Command
{
    private const SEO_META_MERGE_FIELDS = [
        'page_label',
        'seoable_type',
        'seoable_id',
        'canonical_url',
        'canonical',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'meta_robots',
        'og_title',
        'og_description',
        'og_url',
        'og_image',
        'og_type',
        'og_locale',
        'twitter_card',
        'twitter_title',
        'twitter_description',
        'twitter_image',
        'json_ld_type',
        'json_ld_data',
        'priority',
        'changefreq',
        'is_active',
        'notes',
    ];

    protected $signature = 'seo:normalize-slugs
                            {--dry-run : Preview planned changes without writing (default)}
                            {--apply : Persist slug, SEO identifier, and redirect changes}';

    protected $description = 'Normalize public product, article, gamme, and category slugs';

    public function handle(SlugRedirectService $redirects): int
    {
        if ($this->option('dry-run') && $this->option('apply')) {
            $this->error('Choose either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        foreach (['products', 'blog_posts', 'gammes', 'categories', 'seo_metas'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->error("Required table is missing: {$table}");

                return self::FAILURE;
            }
        }

        $plan = array_merge(
            $this->planModel(Product::class, 'product', 'name', 'products', 'slug'),
            $this->planModel(BlogPost::class, 'article', 'title', 'blog_posts', 'slug'),
            $this->planModel(Gamme::class, 'gamme', 'name', 'gammes', 'slug'),
            $this->planModel(Categorie::class, 'category', 'label', 'categories', 'slug')
        );

        $changes = array_values(array_filter($plan, static fn (array $item): bool => $item['changed']));
        $seoConflicts = $this->findSeoIdentifierConflicts($changes);
        $seoMetaMoves = $this->seoMetaMoves($changes);
        $seoMetaMerges = $this->planSeoMetaMerges($changes, $redirects);
        $seoMetaMergeConflicts = array_values(array_filter(
            $seoMetaMerges,
            static fn (array $merge): bool => $merge['conflicts'] !== []
        ));

        $this->info($this->option('apply') ? 'Mode application' : 'Mode dry-run — aucune donnée ne sera modifiée');
        if ($changes === []) {
            $this->info('Aucun slug à modifier.');
        } else {
            $this->table(
                ['Type', 'ID', 'Ancien slug', 'Nouveau slug'],
                array_map(
                    static fn (array $item): array => [
                        $item['type'],
                        $item['id'],
                        $item['old_slug'],
                        $item['new_slug'],
                    ],
                    $changes
                )
            );
        }

        if ($seoConflicts !== []) {
            $this->newLine();
            $this->error('SEO identifier conflicts must be resolved before applying:');
            foreach ($seoConflicts as $conflict) {
                $this->line("  {$conflict['source']} → {$conflict['target']}");
            }

            return $this->option('apply') ? self::FAILURE : self::SUCCESS;
        }

        if ($seoMetaMerges !== []) {
            $this->newLine();
            $this->warn('SeoMeta déjà présent à la destination — fusion par champ (les valeurs non vides ne sont jamais écrasées) :');
            foreach ($seoMetaMerges as $merge) {
                $copyFields = array_keys($merge['values_to_copy']);
                $conflicts = [];
                foreach ($merge['conflicts'] as $field => $values) {
                    $conflicts[] = sprintf(
                        '%s (source=%s; cible=%s)',
                        $field,
                        $this->formatSeoMetaValue($values['source']),
                        $this->formatSeoMetaValue($values['destination'])
                    );
                }

                $this->line(sprintf(
                    '  %s → %s | à copier: %s | conflits: %s',
                    $merge['source_identifier'],
                    $merge['destination_identifier'],
                    $copyFields === [] ? 'aucun' : implode(', ', $copyFields),
                    $conflicts === [] ? 'aucun' : implode('; ', $conflicts)
                ));
            }
        }

        if ($this->option('apply') && $seoMetaMergeConflicts !== []) {
            $this->newLine();
            $this->error('Application annulée : résolvez les conflits SeoMeta listés avant --apply.');

            return self::FAILURE;
        }

        if (!$this->option('apply')) {
            $this->line('Aucune écriture effectuée. Ne lancez les migrations et --apply qu’après validation explicite.');

            return self::SUCCESS;
        }

        if (!Schema::hasTable('slug_redirects') || !Schema::hasColumn('categories', 'slug')) {
            $this->error('Run the slug schema migrations before applying this data migration.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($changes, $seoMetaMoves, $seoMetaMerges, $redirects): void {
            $this->moveSeoIdentifiersTemporarily($seoMetaMoves);
            $this->moveEntitySlugsTemporarily($changes);

            foreach ($changes as $item) {
                DB::table($item['table'])
                    ->where('id', $item['id'])
                    ->update(['slug' => $item['new_slug'], 'updated_at' => now()]);

                $this->applySeoMetaMerge($item, $seoMetaMerges);
                $this->finishSeoIdentifierMove($item, $redirects);
                $redirects->remember(
                    $item['type'],
                    (string) $item['id'],
                    $item['old_slug'],
                    $item['new_slug']
                );
            }

            $this->replaceStoredReferences($changes);
        });

        foreach ($changes as $item) {
            Cache::forget("seo_render:{$item['old_identifier']}");
            Cache::forget("seo_render:{$item['new_identifier']}");
        }

        $this->info('Slug migration applied successfully.');

        return self::SUCCESS;
    }

    private function planModel(
        string $modelClass,
        string $type,
        string $sourceField,
        string $table,
        string $slugField
    ): array {
        $entities = $modelClass::query()->orderBy('id')->get();
        $used = [];
        $plan = [];
        $candidates = [];

        /** @var Model $entity */
        foreach ($entities as $entity) {
            $storedSlug = (string) ($entity->getAttribute($slugField) ?? '');
            if ($storedSlug === '') {
                continue;
            }

            $name = (string) ($entity->getAttribute($sourceField) ?? '');
            $newSlug = Slug::normalizeExisting($storedSlug, $name);
            if ($newSlug === '') {
                $newSlug = 'slug-' . substr(hash('sha256', (string) $entity->getKey()), 0, 12);
            }

            $candidates[(string) $entity->getKey()] = $newSlug;
            if ($newSlug === $storedSlug) {
                $used[$storedSlug] = true;
            }
        }

        foreach ($entities as $entity) {
            $storedSlug = (string) ($entity->getAttribute($slugField) ?? '');
            if ($storedSlug === '') {
                continue;
            }

            $newSlug = $candidates[(string) $entity->getKey()] ?? $storedSlug;
            if ($newSlug !== $storedSlug) {
                $newSlug = Slug::unique(
                    $newSlug,
                    static fn (string $candidate): bool => isset($used[$candidate])
                );
                $used[$newSlug] = true;
            }

            $seoPrefix = match ($type) {
                'product' => 'product',
                'article' => 'blog',
                'gamme' => 'gamme',
                'category' => 'categorie',
            };
            $plan[] = [
                'type' => $type,
                'table' => $table,
                'id' => (string) $entity->getKey(),
                'old_slug' => $storedSlug,
                'new_slug' => $newSlug,
                'changed' => $storedSlug !== $newSlug,
                'old_identifier' => "{$seoPrefix}_{$storedSlug}",
                'new_identifier' => "{$seoPrefix}_{$newSlug}",
                'temporary_identifier' => '__slug_' . substr(hash('sha256', "{$type}|{$entity->getKey()}"), 0, 24),
                'temporary_slug' => '__slug_' . substr(hash('sha256', "{$type}|{$entity->getKey()}"), 0, 24),
            ];
        }

        return $plan;
    }

    private function replaceStoredReferences(array $changes): void
    {
        $replacements = [];
        foreach ($changes as $item) {
            $lowerSlug = Str::lower($item['old_slug']);
            foreach (array_unique([
                $item['old_slug'],
                $lowerSlug,
                rawurlencode($item['old_slug']),
                urlencode($item['old_slug']),
                rawurlencode($lowerSlug),
                urlencode($lowerSlug),
            ]) as $oldValue) {
                if ($oldValue !== '') {
                    if (isset($replacements[$oldValue]) && $replacements[$oldValue] !== $item['new_slug']) {
                        throw new \RuntimeException("Ambiguous slug reference '{$oldValue}' cannot be rewritten safely.");
                    }
                    $replacements[$oldValue] = $item['new_slug'];
                }
            }
        }

        $this->replaceTextColumns('blog_posts', ['content', 'excerpt'], $replacements);
        $this->replaceTextColumns('hero_slides', ['cta_link'], $replacements);
        $this->replaceTextColumns('seo_blocks', ['body', 'cta_url'], $replacements);
        $this->replaceTextColumns('site_content', ['content'], $replacements, static function ($query): void {
            $query->where('key', 'like', '%menu%')->orWhere('key', 'like', '%nav%');
        });
        $this->replaceTextColumns('settings', ['value'], $replacements, static function ($query): void {
            $query->where('key', 'like', '%menu%')->orWhere('key', 'like', '%nav%');
        });

        $seoColumns = array_values(array_filter(
            ['canonical_url', 'canonical', 'og_url', 'og_image', 'twitter_image', 'json_ld_data'],
            static fn (string $column): bool => Schema::hasColumn('seo_metas', $column)
        ));
        $this->replaceTextColumns('seo_metas', $seoColumns, $replacements);

        if (Schema::hasTable('seo_pages') && Schema::hasColumn('seo_pages', 'medico_product_slug')) {
            foreach ($changes as $item) {
                if ($item['type'] === 'product') {
                    DB::table('seo_pages')
                        ->where('medico_product_slug', $item['old_slug'])
                        ->update(['medico_product_slug' => $item['new_slug']]);
                }
            }
        }
    }

    private function replaceTextColumns(
        string $table,
        array $columns,
        array $replacements,
        ?callable $constrain = null
    ): void {
        if ($replacements === [] || !Schema::hasTable($table)) {
            return;
        }

        $columns = array_values(array_intersect($columns, Schema::getColumnListing($table)));
        if ($columns === []) {
            return;
        }

        $query = DB::table($table)->select(array_merge(['id'], $columns))->orderBy('id');
        if ($constrain !== null) {
            $constrain($query);
        }

        foreach ($query->get() as $row) {
            $updates = [];
            foreach ($columns as $column) {
                $value = $row->{$column};
                if (!is_string($value) || $value === '') {
                    continue;
                }

                if ($column === 'json_ld_data') {
                    $decoded = json_decode($value, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        throw new \UnexpectedValueException("Invalid JSON-LD data in {$table}.{$column}.");
                    }

                    $updated = $this->replaceJsonStrings($decoded, $replacements);
                    $updated = json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($updated === false) {
                        throw new \UnexpectedValueException('Unable to encode updated JSON-LD data.');
                    }
                } else {
                    $updated = strtr($value, $replacements);
                }

                if ($updated !== $value) {
                    $updates[$column] = $updated;
                }
            }

            if ($updates !== []) {
                if (Schema::hasColumn($table, 'updated_at')) {
                    $updates['updated_at'] = now();
                }
                DB::table($table)->where('id', $row->id)->update($updates);
            }
        }
    }

    private function replaceJsonStrings(mixed $value, array $replacements): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->replaceJsonStrings($item, $replacements);
            }

            return $value;
        }

        return is_string($value) ? strtr($value, $replacements) : $value;
    }

    private function findSeoIdentifierConflicts(array $changes): array
    {
        $targets = [];
        foreach ($changes as $item) {
            if (isset($targets[$item['new_identifier']])) {
                return [[
                    'source' => $item['old_identifier'],
                    'target' => $item['new_identifier'],
                ]];
            }
            $targets[$item['new_identifier']] = $item['old_identifier'];
        }

        return [];
    }

    private function seoMetaMoves(array $changes): array
    {
        $sources = array_fill_keys(array_column($changes, 'old_identifier'), true);
        $moves = [];
        foreach ($changes as $item) {
            if ($item['old_identifier'] === $item['new_identifier']) {
                continue;
            }

            if (
                SeoMeta::query()->where('page_identifier', $item['new_identifier'])->exists()
                && !isset($sources[$item['new_identifier']])
            ) {
                continue;
            }

            $moves[] = $item;
        }

        return $moves;
    }

    private function planSeoMetaMerges(array $changes, SlugRedirectService $redirects): array
    {
        $plans = [];
        foreach ($changes as $item) {
            if ($item['old_identifier'] === $item['new_identifier']) {
                continue;
            }

            $source = SeoMeta::query()->where('page_identifier', $item['old_identifier'])->first();
            $destination = SeoMeta::query()->where('page_identifier', $item['new_identifier'])->first();
            if (!$destination) {
                continue;
            }

            $valuesToCopy = [];
            $conflicts = [];
            if ($source) {
                foreach (self::SEO_META_MERGE_FIELDS as $field) {
                    if (!Schema::hasColumn('seo_metas', $field)) {
                        continue;
                    }

                    $sourceValue = $source->getAttribute($field);
                    $destinationValue = $destination->getAttribute($field);
                    if ($field === 'json_ld_data') {
                        if ($sourceValue !== null) {
                            $sourceValue = $redirects->rewriteJsonLdUrls(
                                $sourceValue,
                                $item['type'],
                                $item['old_slug'],
                                $item['new_slug']
                            );
                        }
                        if ($destinationValue !== null) {
                            $destinationValue = $redirects->rewriteJsonLdUrls(
                                $destinationValue,
                                $item['type'],
                                $item['old_slug'],
                                $item['new_slug']
                            );
                        }
                    } elseif (in_array($field, ['canonical_url', 'canonical', 'og_url', 'og_image', 'twitter_image'], true)) {
                        $replacements = [
                            $item['old_slug'] => $item['new_slug'],
                            Str::lower($item['old_slug']) => $item['new_slug'],
                            rawurlencode($item['old_slug']) => $item['new_slug'],
                            rawurlencode(Str::lower($item['old_slug'])) => $item['new_slug'],
                        ];
                        $sourceValue = is_string($sourceValue) ? strtr($sourceValue, $replacements) : $sourceValue;
                        $destinationValue = is_string($destinationValue)
                            ? strtr($destinationValue, $replacements)
                            : $destinationValue;
                    }

                    if ($this->isEmptySeoMetaValue($sourceValue)) {
                        continue;
                    }
                    if ($this->isEmptySeoMetaValue($destinationValue)) {
                        $valuesToCopy[$field] = $sourceValue;
                    } elseif ($sourceValue != $destinationValue) {
                        $conflicts[$field] = [
                            'source' => $sourceValue,
                            'destination' => $destinationValue,
                        ];
                    }
                }
            }

            $plans[] = [
                'source_identifier' => $item['old_identifier'],
                'destination_identifier' => $item['new_identifier'],
                'source_id' => $source?->id,
                'destination_id' => $destination->id,
                'values_to_copy' => $valuesToCopy,
                'conflicts' => $conflicts,
            ];
        }

        return $plans;
    }

    private function isEmptySeoMetaValue(mixed $value): bool
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return true;
        }

        return is_array($value) && $value === [];
    }

    private function formatSeoMetaValue(mixed $value): string
    {
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        } elseif (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }

        return '"' . Str::limit(str_replace(["\r", "\n"], ' ', (string) $value), 100) . '"';
    }

    private function applySeoMetaMerge(array $item, array $mergePlans): void
    {
        foreach ($mergePlans as $merge) {
            if ($merge['source_identifier'] !== $item['old_identifier']) {
                continue;
            }

            if ($merge['conflicts'] !== [] || $merge['source_id'] === null) {
                return;
            }

            $source = SeoMeta::query()->find($merge['source_id']);
            $destination = SeoMeta::query()->find($merge['destination_id']);
            if (!$source || !$destination) {
                return;
            }

            if ($merge['values_to_copy'] !== []) {
                foreach ($merge['values_to_copy'] as $field => $value) {
                    $destination->setAttribute($field, $value);
                }
                $destination->save();
            }
            $source->delete();

            return;
        }
    }

    private function moveSeoIdentifiersTemporarily(array $changes): void
    {
        foreach ($changes as $item) {
            if ($item['old_identifier'] === $item['new_identifier']) {
                continue;
            }

            SeoMeta::query()
                ->where('page_identifier', $item['old_identifier'])
                ->update([
                    'page_identifier' => $item['temporary_identifier'],
                    'updated_at' => now(),
                ]);
        }
    }

    private function moveEntitySlugsTemporarily(array $changes): void
    {
        foreach ($changes as $item) {
            if (!$item['changed']) {
                continue;
            }

            DB::table($item['table'])
                ->where('id', $item['id'])
                ->update(['slug' => $item['temporary_slug']]);
        }
    }

    private function finishSeoIdentifierMove(array $item, SlugRedirectService $redirects): void
    {
        if ($item['old_identifier'] === $item['new_identifier']) {
            return;
        }

        $meta = SeoMeta::query()
            ->where('page_identifier', $item['temporary_identifier'])
            ->first();

        if (!$meta) {
            return;
        }

        $meta->page_identifier = $item['new_identifier'];
        $meta->json_ld_data = $redirects->rewriteJsonLdUrls(
            $meta->json_ld_data,
            $item['type'],
            $item['old_slug'],
            $item['new_slug']
        );
        $meta->save();
    }
}
