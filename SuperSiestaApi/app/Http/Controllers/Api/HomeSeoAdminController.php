<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SeoBlock;
use App\Models\SeoContentRevision;
use App\Models\SeoFaq;
use App\Models\SeoFlag;
use App\Models\SeoPage;
use App\Services\HomeSeoContent;
use App\Services\HomeSeoContentValidator;
use Database\Seeders\HomeSeoContentSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HomeSeoAdminController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->ensureSeeded();

        return response()->json($this->adminData());
    }

    public function history(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->ensureSeeded();

        $filters = $request->validate([
            'action' => ['nullable', 'in:draft_saved,published,restored,flag_updated'],
            'type' => ['nullable', 'in:page,block,faq,flag'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 10);
        $revisionQuery = SeoContentRevision::query()->where('page_key', 'home');
        if (isset($filters['action'])) {
            $revisionQuery->where('action', $filters['action']);
        }
        if (isset($filters['type'])) {
            $revisionQuery->where('subject_type', $filters['type']);
        }
        if (isset($filters['date_from'])) {
            $revisionQuery->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (isset($filters['date_to'])) {
            $revisionQuery->whereDate('created_at', '<=', $filters['date_to']);
        }

        $batchGroups = (clone $revisionQuery)
            ->whereNotNull('batch_id')
            ->selectRaw('batch_id, MAX(created_at) as latest_at, MAX(id) as latest_id')
            ->groupBy('batch_id');
        $legacyGroups = (clone $revisionQuery)
            ->whereNull('batch_id')
            ->selectRaw('NULL as batch_id, created_at as latest_at, id as latest_id');
        $groupsQuery = DB::query()
            ->fromSub($batchGroups->unionAll($legacyGroups), 'history_operations')
            ->orderByDesc('latest_at')
            ->orderByDesc('latest_id');
        $total = (clone $groupsQuery)->count();
        $groupRows = $groupsQuery->forPage($page, $perPage)->get();
        $batchIds = $groupRows->whereNotNull('batch_id')->pluck('batch_id');
        $legacyIds = $groupRows->whereNull('batch_id')->pluck('latest_id');

        $revisions = collect();
        if ($batchIds->isNotEmpty() || $legacyIds->isNotEmpty()) {
            $revisions = SeoContentRevision::query()
                ->where('page_key', 'home')
                ->with('user:id,name,email')
                ->where(function ($query) use ($batchIds, $legacyIds): void {
                    if ($batchIds->isNotEmpty()) {
                        $query->whereIn('batch_id', $batchIds);
                    }
                    if ($legacyIds->isNotEmpty()) {
                        $method = $batchIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                        $query->{$method}('id', $legacyIds);
                    }
                })
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();
        }
        $revisionsByOperation = $revisions->groupBy(
            static fn (SeoContentRevision $revision): string => $revision->batch_id
                ? 'batch:' . $revision->batch_id
                : 'legacy:' . $revision->id
        );

        return response()->json([
            'operations' => $groupRows->map(function (object $group) use ($revisionsByOperation): array {
                $operationKey = $group->batch_id
                    ? 'batch:' . $group->batch_id
                    : 'legacy:' . $group->latest_id;
                $items = $revisionsByOperation->get($operationKey, collect());

                return [
                    'id' => $group->batch_id ?: 'legacy-' . $group->latest_id,
                    'batch_id' => $group->batch_id,
                    'action' => $items->first()?->action,
                    'created_at' => $group->latest_at,
                    'user' => $items->last()?->user,
                    'items' => $items->map(fn (SeoContentRevision $revision): array => array_merge(
                        $revision->toArray(),
                        ['label' => $this->revisionLabel($revision)]
                    ))->values(),
                ];
            })->values(),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    public function preview(Request $request, HomeSeoContentValidator $validator, HomeSeoContent $content): JsonResponse
    {
        $this->ensureAdmin($request);
        $payload = $validator->validatePayload($request->all());

        return response()->json(['preview' => $content->preview($payload)]);
    }

    public function saveDraft(Request $request, HomeSeoContentValidator $validator): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->ensureSeeded();
        $payload = $validator->validatePayload($request->all());
        $userId = (int) $request->user()->id;
        $batchId = (string) Str::uuid();

        $conflictVersion = null;
        $changed = false;
        DB::transaction(function () use ($payload, $userId, $batchId, &$conflictVersion, &$changed): void {
            $page = SeoPage::query()->where('page_key', 'home')->lockForUpdate()->firstOrFail();
            if ((int) $page->version !== (int) $payload['version']) {
                $conflictVersion = (int) $page->version;
                return;
            }
            $changed = $this->saveDraftValue(
                'page',
                $page->id,
                $page->draft ?? $this->pageValue($page),
                $payload['page'],
                $page,
                $userId,
                $batchId
            ) || $changed;

            foreach ($payload['blocks'] as $value) {
                $block = SeoBlock::query()
                    ->where('page_key', 'home')
                    ->where('block_key', $value['block_key'])
                    ->firstOrFail();
                $blockChanged = $this->saveDraftValue(
                    'block',
                    $block->id,
                    $block->draft ?? $this->blockValue($block),
                    $value,
                    $block,
                    $userId,
                    $batchId
                );
                $changed = $blockChanged || $changed;
            }

            foreach ($payload['faqs'] as $value) {
                if (isset($value['id'])) {
                    $faq = SeoFaq::query()
                        ->where('page_key', 'home')
                        ->whereKey($value['id'])
                        ->firstOrFail();
                } else {
                    $temporaryPosition = (int) SeoFaq::query()->where('page_key', 'home')->max('position') + 1000;
                    $faq = SeoFaq::query()->create([
                        'page_key' => 'home',
                        'faq_key' => 'custom-' . \Illuminate\Support\Str::uuid(),
                        'position' => $temporaryPosition,
                        'question' => '',
                        'answer' => '',
                        'enabled' => false,
                        'requires_variables' => [],
                    ]);
                }

                $draft = $value;
                unset($draft['id']);
                $faqChanged = $this->saveDraftValue(
                    'faq',
                    $faq->id,
                    $faq->draft ?? $this->faqValue($faq),
                    $draft,
                    $faq,
                    $userId,
                    $batchId
                );
                $changed = $faqChanged || $changed;
            }
            if ($changed) {
                $page->version++;
                $page->save();
            }
        });

        if ($conflictVersion !== null) {
            return response()->json([
                'message' => 'Le brouillon a été modifié depuis son chargement. Rechargez-le avant de réessayer.',
                'current_version' => $conflictVersion,
            ], 409);
        }
        if ($changed) {
            HomeSeoContent::invalidateCache();
        }

        return response()->json($this->adminData())->setStatusCode(200);
    }

    public function publish(Request $request, HomeSeoContentValidator $validator, HomeSeoContent $content): JsonResponse
    {
        $this->ensureAdmin($request);
        $this->ensureSeeded();
        $hasDraft = SeoPage::query()->where('page_key', 'home')->whereNotNull('draft')->exists()
            || SeoBlock::query()->where('page_key', 'home')->whereNotNull('draft')->exists()
            || SeoFaq::query()->where('page_key', 'home')->whereNotNull('draft')->exists();
        if (!$hasDraft) {
            throw ValidationException::withMessages(['draft' => ['Aucun brouillon à publier.']]);
        }
        $payload = $this->editorPayload();
        $payload = $validator->validatePayload($payload);
        $validator->assertPublishable($payload, $content->preview($payload));
        $userId = (int) $request->user()->id;
        $batchId = (string) Str::uuid();

        DB::transaction(function () use ($payload, $userId, $batchId): void {
            $publishedAt = now();
            $page = SeoPage::query()->where('page_key', 'home')->firstOrFail();
            $oldPage = $this->pageValue($page);
            $page->fill($payload['page']);
            $page->draft = null;
            $page->version++;
            $page->published_at = $publishedAt;
            $page->published_by = $userId;
            $page->save();
            $this->recordRevision('page', $page->id, 'published', $oldPage, $this->pageValue($page), $userId, $batchId);

            $blocks = SeoBlock::query()->where('page_key', 'home')->orderBy('position')->get();
            $oldBlockValues = $blocks->mapWithKeys(fn (SeoBlock $block): array => [
                $block->id => $this->blockValue($block),
            ]);
            foreach ($blocks as $block) {
                $block->position = 1000000 + $block->id;
                $block->save();
            }
            foreach ($payload['blocks'] as $value) {
                $block = $blocks->firstWhere('block_key', $value['block_key']);
                $oldValue = $oldBlockValues[$block->id];
                $block->fill($value);
                $block->draft = null;
                $block->published_at = $publishedAt;
                $block->published_by = $userId;
                $block->save();
                $this->recordRevision('block', $block->id, 'published', $oldValue, $this->blockValue($block), $userId, $batchId);
            }

            $faqs = SeoFaq::query()->where('page_key', 'home')->orderBy('position')->get();
            $oldFaqValues = $faqs->mapWithKeys(fn (SeoFaq $faq): array => [
                $faq->id => $this->faqValue($faq),
            ]);
            foreach ($faqs as $faq) {
                $faq->position = 1000000 + $faq->id;
                $faq->save();
            }
            foreach ($faqs as $faq) {
                $oldValue = $oldFaqValues[$faq->id];
                if ($faq->draft !== null) {
                    $faq->fill($faq->draft);
                    $faq->draft = null;
                    $faq->published_at = $publishedAt;
                    $faq->published_by = $userId;
                } else {
                    $faq->position = $oldValue['position'];
                }
                $faq->save();
                $this->recordRevision(
                    'faq',
                    $faq->id,
                    'published',
                    $oldValue,
                    $this->faqValue($faq),
                    $userId,
                    $batchId
                );
            }
        });

        HomeSeoContent::invalidateCache();

        return response()->json($this->adminData());
    }

    public function updateDeliveryFlag(Request $request): JsonResponse
    {
        $this->ensureAdmin($request);
        $validated = $request->validate([
            'value' => ['required', 'boolean'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $userId = (int) $request->user()->id;

        $flag = SeoFlag::query()->firstOrCreate(
            ['page_key' => 'home', 'key' => 'delivery_claim_confirmed'],
            ['value' => false]
        );
        $oldValue = ['value' => (bool) $flag->value];
        $newValue = ['value' => (bool) $validated['value']];
        if ($this->valuesEqual($oldValue, $newValue)) {
            return response()->json($this->adminData());
        }
        $batchId = (string) Str::uuid();
        DB::transaction(function () use ($flag, $oldValue, $newValue, $userId, $batchId): void {
            $flag->value = $newValue['value'];
            $flag->updated_by = $userId;
            $flag->updated_at = now();
            $flag->save();
            SeoPage::query()->where('page_key', 'home')->increment('version');
            $this->recordRevision('flag', null, 'flag_updated', $oldValue, $newValue, $userId, $batchId);
        });

        HomeSeoContent::invalidateCache();

        return response()->json($this->adminData());
    }

    public function restore(Request $request, int $revisionId, HomeSeoContentValidator $validator): JsonResponse
    {
        $this->ensureAdmin($request);
        $revision = SeoContentRevision::query()
            ->where('page_key', 'home')
            ->whereKey($revisionId)
            ->firstOrFail();
        if ($revision->old_value === null) {
            throw ValidationException::withMessages([
                'revision' => ['Cette révision ne contient pas de version restaurable.'],
            ]);
        }

        $userId = (int) $request->user()->id;
        $changed = $this->restoreRevisions(collect([$revision]), $validator, $userId);
        if ($changed) {
            HomeSeoContent::invalidateCache();
        }

        return response()->json($this->adminData());
    }

    public function restoreBatch(Request $request, string $batchId, HomeSeoContentValidator $validator): JsonResponse
    {
        $this->ensureAdmin($request);
        abort_unless(Str::isUuid($batchId), 404);

        $revisions = SeoContentRevision::query()
            ->where('page_key', 'home')
            ->where('batch_id', $batchId)
            ->orderBy('id')
            ->get();
        abort_if($revisions->isEmpty(), 404);

        $changed = $this->restoreRevisions($revisions, $validator, (int) $request->user()->id);
        if ($changed) {
            HomeSeoContent::invalidateCache();
        }

        return response()->json($this->adminData());
    }

    private function adminData(): array
    {
        $page = SeoPage::query()->where('page_key', 'home')->firstOrFail();
        return [
            'editor' => $this->editorPayload(),
            'has_draft' => $page->draft !== null
                || SeoBlock::query()->where('page_key', 'home')->whereNotNull('draft')->exists()
                || SeoFaq::query()->where('page_key', 'home')->whereNotNull('draft')->exists(),
            'flags' => SeoFlag::query()->where('page_key', 'home')->where('key', 'delivery_claim_confirmed')->first(),
            'products' => Product::query()
                ->orderBy('name')
                ->get(['name', 'slug', 'gamme'])
                ->map(static fn (Product $product): array => [
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'gamme' => $product->gamme,
                ])
                ->values(),
        ];
    }

    private function editorPayload(): array
    {
        $page = SeoPage::query()->where('page_key', 'home')->firstOrFail();
        $blocks = SeoBlock::query()->where('page_key', 'home')->orderBy('position')->get();
        $faqs = SeoFaq::query()->where('page_key', 'home')->orderBy('position')->get();

        return [
            'version' => $page->version,
            'page' => array_merge($this->pageValue($page), $page->draft ?? []),
            'blocks' => $blocks->map(function (SeoBlock $block): array {
                $value = $block->draft ?? $this->blockValue($block);
                $value['block_key'] = $block->block_key;
                if ($block->block_key === 'medico') {
                    $value['cta_url'] = ':product_url';
                    $value['body'] = str_replace(
                        [':medico_name', ':medico_warranty_sentence'],
                        [':produit_name', ':produit_warranty_sentence'],
                        (string) $value['body']
                    );
                }
                return $value;
            })->values()->all(),
            'faqs' => $faqs->map(function (SeoFaq $faq): array {
                $value = $faq->draft ?? $this->faqValue($faq);
                $value['id'] = $faq->id;
                return $value;
            })->values()->all(),
        ];
    }

    private function ensureSeeded(): void
    {
        app(HomeSeoContentSeeder::class)->run();
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403, 'Admin access required.');
    }

    private function saveDraftValue(
        string $type,
        int $id,
        array $oldValue,
        array $newValue,
        SeoPage|SeoBlock|SeoFaq $model,
        int $userId,
        string $batchId
    ): bool
    {
        if ($this->valuesEqual($oldValue, $newValue)) {
            return false;
        }

        $model->draft = $newValue;
        $model->save();
        $this->recordRevision($type, $id, 'draft_saved', $oldValue, $newValue, $userId, $batchId);

        return true;
    }

    private function recordRevision(
        string $type,
        ?int $id,
        string $action,
        ?array $oldValue,
        ?array $newValue,
        int $userId,
        string $batchId
    ): bool {
        if ($this->valuesEqual($oldValue, $newValue)) {
            return false;
        }

        SeoContentRevision::query()->create([
            'page_key' => 'home',
            'subject_type' => $type,
            'subject_id' => $id,
            'action' => $action,
            'batch_id' => $batchId,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'user_id' => $userId,
        ]);

        return true;
    }

    private function restoreRevisions(
        \Illuminate\Support\Collection $revisions,
        HomeSeoContentValidator $validator,
        int $userId
    ): bool {
        $restorable = $revisions->filter(static fn (SeoContentRevision $revision): bool =>
            $revision->old_value !== null
            && in_array($revision->subject_type, ['page', 'block', 'faq', 'flag'], true)
        );
        if ($restorable->isEmpty()) {
            throw ValidationException::withMessages([
                'revision' => ['Cette opération ne contient aucune valeur restaurable.'],
            ]);
        }

        $payload = $this->editorPayload();
        $hasContent = false;
        foreach ($restorable as $revision) {
            $target = $revision->old_value;
            if ($revision->subject_type === 'page') {
                $payload['page'] = $target;
                $hasContent = true;
                continue;
            }
            if ($revision->subject_type === 'block') {
                $block = SeoBlock::query()->where('page_key', 'home')->whereKey($revision->subject_id)->firstOrFail();
                foreach ($payload['blocks'] as &$value) {
                    if ($value['block_key'] === $block->block_key) {
                        $value = $target;
                        $value['block_key'] = $block->block_key;
                    }
                }
                unset($value);
                $hasContent = true;
                continue;
            }
            if ($revision->subject_type === 'faq') {
                $faq = SeoFaq::query()->where('page_key', 'home')->whereKey($revision->subject_id)->firstOrFail();
                foreach ($payload['faqs'] as &$value) {
                    if (($value['id'] ?? null) === $faq->id) {
                        $value = $target;
                        $value['id'] = $faq->id;
                    }
                }
                unset($value);
                $hasContent = true;
            }
        }
        if ($hasContent) {
            $validator->validatePayload($payload);
        }

        $batchId = (string) Str::uuid();
        $changed = false;
        DB::transaction(function () use ($restorable, $userId, $batchId, &$changed): void {
            foreach ($restorable as $revision) {
                $target = $revision->old_value;
                if ($revision->subject_type === 'flag') {
                    $flag = SeoFlag::query()
                        ->where('page_key', 'home')
                        ->where('key', 'delivery_claim_confirmed')
                        ->firstOrFail();
                    $oldValue = ['value' => (bool) $flag->value];
                    $newValue = ['value' => (bool) ($target['value'] ?? false)];
                    if ($this->valuesEqual($oldValue, $newValue)) {
                        continue;
                    }
                    $flag->value = $newValue['value'];
                    $flag->updated_by = $userId;
                    $flag->updated_at = now();
                    $flag->save();
                    $this->recordRevision('flag', null, 'restored', $oldValue, $newValue, $userId, $batchId);
                    $changed = true;
                    continue;
                }

                $model = $this->revisionModel($revision);
                $oldValue = $model->draft ?? match ($revision->subject_type) {
                    'page' => $this->pageValue($model),
                    'block' => $this->blockValue($model),
                    'faq' => $this->faqValue($model),
                };
                if ($this->valuesEqual($oldValue, $target)) {
                    continue;
                }

                $model->draft = $target;
                $model->save();
                $this->recordRevision(
                    $revision->subject_type,
                    $revision->subject_id,
                    'restored',
                    $oldValue,
                    $target,
                    $userId,
                    $batchId
                );
                $changed = true;
            }

            if ($changed) {
                SeoPage::query()->where('page_key', 'home')->increment('version');
            }
        });

        return $changed;
    }

    private function revisionModel(SeoContentRevision $revision): SeoPage|SeoBlock|SeoFaq
    {
        return match ($revision->subject_type) {
            'page' => SeoPage::query()->where('page_key', 'home')->whereKey($revision->subject_id)->firstOrFail(),
            'block' => SeoBlock::query()->where('page_key', 'home')->whereKey($revision->subject_id)->firstOrFail(),
            'faq' => SeoFaq::query()->where('page_key', 'home')->whereKey($revision->subject_id)->firstOrFail(),
            default => throw ValidationException::withMessages(['revision' => ['Type de révision inconnu.']]),
        };
    }

    private function revisionLabel(SeoContentRevision $revision): string
    {
        $value = $revision->new_value ?? $revision->old_value ?? [];

        return match ($revision->subject_type) {
            'page' => 'Réglages de la page d’accueil',
            'block' => 'Bloc ' . ($value['position'] ?? '?') . ' — ' . ($value['title'] ?? $value['block_key'] ?? 'Sans titre'),
            'faq' => 'FAQ — ' . ($value['question'] ?? 'Question sans texte'),
            'flag' => 'Réglage — Livraison gratuite confirmée',
            default => 'Élément SEO',
        };
    }

    private function valuesEqual(?array $left, ?array $right): bool
    {
        return $this->normalizeValue($left) === $this->normalizeValue($right);
    }

    private function normalizeValue(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $key => $nested) {
            $value[$key] = $this->normalizeValue($nested);
        }

        return $value;
    }

    private function pageValue(SeoPage $page): array
    {
        return [
            'meta_title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'faq_title' => $page->faq_title,
            'medico_product_slug' => $page->medico_product_slug ?? config('home_seo.medico_product_slug', 'ortho-medical'),
        ];
    }

    private function blockValue(SeoBlock $block): array
    {
        return [
            'block_key' => $block->block_key,
            'position' => $block->position,
            'title' => $block->title,
            'body' => $block->body,
            'cta_label' => $block->cta_label,
            'cta_url' => $block->cta_url,
            'enabled' => $block->enabled,
            'requires_variables' => $block->requires_variables ?? [],
        ];
    }

    private function faqValue(SeoFaq $faq): array
    {
        return [
            'faq_key' => $faq->faq_key,
            'position' => $faq->position,
            'question' => $faq->question,
            'answer' => $faq->answer,
            'enabled' => $faq->enabled,
            'requires_variables' => $faq->requires_variables ?? [],
        ];
    }
}
