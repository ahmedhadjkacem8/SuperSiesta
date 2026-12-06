<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Categorie;
use App\Models\Product;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use App\Support\Slug;

class HomeSeoContentValidator
{
    public const ALLOWED_VARIABLES = [
        ':delivery_meta',
        ':delivery_presentation',
        ':featured_range_sentence',
        ':delivery_prices',
        ':produit_name',
        ':produit_warranty_sentence',
        ':medico_name',
        ':medico_warranty_sentence',
        ':product_url',
        ':showrooms_intro',
        ':delivery_showrooms',
        ':faq_range_sentence',
        ':showrooms_faq',
        ':delivery_faq',
    ];

    private const ALLOWED_HTML_TAGS = ['p', 'br', 'strong', 'em', 'ul', 'ol', 'li', 'a'];

    public function validatePayload(array $payload): array
    {
        validator($payload, [
            'version' => ['required', 'integer', 'min:1'],
            'page' => ['required', 'array'],
            'page.meta_title' => ['required', 'string', 'max:60'],
            'page.meta_description' => ['required', 'string', 'max:160'],
            'page.faq_title' => ['required', 'string', 'max:160'],
            'page.medico_product_slug' => ['required', 'string', 'max:255', 'exists:products,slug'],
            'blocks' => ['required', 'array', 'min:1'],
            'blocks.*.block_key' => ['required', 'string', 'max:100'],
            'blocks.*.position' => ['required', 'integer', 'min:1'],
            'blocks.*.title' => ['required', 'string', 'max:160'],
            'blocks.*.body' => ['required', 'string', 'max:3000'],
            'blocks.*.cta_label' => ['required', 'string', 'max:80'],
            'blocks.*.cta_url' => ['required', 'string', 'max:255'],
            'blocks.*.enabled' => ['required', 'boolean'],
            'blocks.*.requires_variables' => ['sometimes', 'array'],
            'blocks.*.requires_variables.*' => ['string'],
            'faqs' => ['required', 'array'],
            'faqs.*.id' => ['sometimes', 'integer', 'min:1'],
            'faqs.*.faq_key' => ['sometimes', 'string', 'max:100'],
            'faqs.*.position' => ['required', 'integer', 'min:1'],
            'faqs.*.question' => ['required', 'string', 'max:250'],
            'faqs.*.answer' => ['required', 'string', 'max:2000'],
            'faqs.*.enabled' => ['required', 'boolean'],
            'faqs.*.requires_variables' => ['sometimes', 'array'],
            'faqs.*.requires_variables.*' => ['string'],
        ])->validate();

        $blockKeys = array_column($payload['blocks'], 'block_key');
        $faqIds = array_values(array_filter(array_column($payload['faqs'], 'id')));
        $this->ensureDistinct($blockKeys, 'blocks');
        $this->ensureDistinct(array_column($payload['blocks'], 'position'), 'blocks');
        $this->ensureDistinct(array_column($payload['faqs'], 'position'), 'faqs');
        $this->ensureDistinct($faqIds, 'faqs');

        $allowedBlockKeys = array_values(array_filter(
            array_keys(config('home_seo.blocks', [])),
            static fn (string $key): bool => $key !== 'faq_title'
        ));
        if (array_diff($blockKeys, $allowedBlockKeys) !== [] || array_diff($allowedBlockKeys, $blockKeys) !== []) {
            throw ValidationException::withMessages([
                'blocks' => ['La liste des blocs ne correspond pas aux blocs autorisés pour la page d’accueil.'],
            ]);
        }

        $this->validateVariables($payload);
        $this->validateMarkup($payload);

        foreach ($payload['blocks'] as $block) {
            if ($block['block_key'] === 'medico' && $block['cta_url'] !== ':product_url') {
                throw ValidationException::withMessages([
                    'blocks' => ['Le lien du bloc produit est déterminé par le produit sélectionné.'],
                ]);
            }
            if ($block['block_key'] !== 'medico' && !$this->isExistingInternalLink($block['cta_url'])) {
                throw ValidationException::withMessages([
                    'blocks' => ["Le lien du bloc {$block['block_key']} n’est pas une route interne existante."],
                ]);
            }
        }

        return $payload;
    }

    public function assertPublishable(array $payload, array $resolved): void
    {
        foreach ([
            'meta.title' => [$resolved['meta']['title'] ?? '', 60],
            'meta.description' => [$resolved['meta']['description'] ?? '', 160],
            'blocks.faq_title' => [$resolved['blocks']['faq_title'] ?? '', 160],
        ] as $field => [$value, $maximum]) {
            $this->assertResolvedText((string) $value, (int) $maximum, $field);
        }

        foreach ($payload['blocks'] as $block) {
            if (!$block['enabled']) {
                continue;
            }
            $resolvedBlock = $resolved['blocks'][$block['block_key']] ?? null;
            if ($resolvedBlock === null) {
                if ($block['block_key'] === 'medico' || ($block['requires_variables'] ?? []) !== []) {
                    continue;
                }
                throw ValidationException::withMessages([
                    'blocks' => ["Le bloc {$block['block_key']} ne peut pas être publié."],
                ]);
            }
            foreach ([
                'title' => 160,
                'body' => 3000,
                'cta_label' => 80,
            ] as $field => $maximum) {
                $this->assertResolvedText((string) ($resolvedBlock[$field] ?? ''), $maximum, "blocks.{$block['block_key']}.{$field}");
            }
        }

        $enabledFaqs = array_values(array_filter($payload['faqs'], static fn (array $faq): bool => $faq['enabled']));
        $requiredFaqCount = count(array_filter(
            $enabledFaqs,
            static fn (array $faq): bool => ($faq['requires_variables'] ?? []) !== []
        ));
        $resolvedFaq = $resolved['faq'] ?? [];
        if (count($resolvedFaq) < count($enabledFaqs) - $requiredFaqCount) {
            throw ValidationException::withMessages(['faqs' => ['Une question FAQ ne peut pas être publiée.']]);
        }
        foreach ($resolvedFaq as $faq) {
            $this->assertResolvedText((string) $faq['question'], 250, 'faqs.question');
            $this->assertResolvedText((string) $faq['answer'], 2000, 'faqs.answer');
        }
    }

    public function sanitizeForDisplay(string $html): string
    {
        return $this->sanitizeHtml($html, false);
    }

    private function ensureDistinct(array $values, string $field): void
    {
        if (count($values) !== count(array_unique($values))) {
            throw ValidationException::withMessages([
                $field => ['Les positions ou identifiants doivent être uniques.'],
            ]);
        }
    }

    private function validateVariables(array $payload): void
    {
        $strings = [
            $payload['page']['meta_title'],
            $payload['page']['meta_description'],
            $payload['page']['faq_title'],
        ];
        foreach ($payload['blocks'] as $block) {
            array_push($strings, $block['title'], $block['body'], $block['cta_label'], $block['cta_url']);
        }
        foreach ($payload['faqs'] as $faq) {
            array_push($strings, $faq['question'], $faq['answer']);
        }

        foreach ($strings as $text) {
            preg_match_all('/:([a-zA-Z][a-zA-Z0-9_]*)/', $text, $matches);
            foreach ($matches[0] as $variable) {
                if (!in_array($variable, self::ALLOWED_VARIABLES, true)) {
                    throw ValidationException::withMessages([
                        'content' => ["La variable {$variable} n’est pas autorisée."],
                    ]);
                }
            }
        }

        foreach (array_merge($payload['blocks'], $payload['faqs']) as $item) {
            foreach ($item['requires_variables'] ?? [] as $variable) {
                if (!in_array($variable, self::ALLOWED_VARIABLES, true)) {
                    throw ValidationException::withMessages([
                        'content' => ["La dépendance {$variable} n’est pas autorisée."],
                    ]);
                }
            }
        }
    }

    private function validateMarkup(array $payload): void
    {
        $this->validatePlainText($payload['page']['meta_title'], 'page.meta_title');
        $this->validatePlainText($payload['page']['meta_description'], 'page.meta_description');
        $this->validatePlainText($payload['page']['faq_title'], 'page.faq_title');
        foreach ($payload['blocks'] as $index => $block) {
            $this->validatePlainText($block['title'], "blocks.{$index}.title");
            $this->validateMarkupField($block['body'], "blocks.{$index}.body");
            $this->validatePlainText($block['cta_label'], "blocks.{$index}.cta_label");
        }

        foreach ($payload['faqs'] as $index => $faq) {
            $this->validatePlainText($faq['question'], "faqs.{$index}.question");
            $this->validateMarkupField($faq['answer'], "faqs.{$index}.answer");
        }
    }

    private function assertResolvedText(string $value, int $maximum, string $field): void
    {
        if (trim(strip_tags($value)) === '') {
            throw ValidationException::withMessages([$field => ['La valeur résolue ne peut pas être vide.']]);
        }
        if (mb_strlen(strip_tags($value)) > $maximum) {
            throw ValidationException::withMessages([$field => ['La valeur résolue dépasse la longueur maximale.']]);
        }
        if (preg_match('/:([a-zA-Z][a-zA-Z0-9_]*)/', $value, $matches)) {
            throw ValidationException::withMessages([$field => ["La variable {$matches[0]} ne peut pas être résolue."]]);
        }
    }

    private function validatePlainText(string $value, string $field): void
    {
        if (preg_match('/<\/?[a-z][^>]*>/i', $value)) {
            throw ValidationException::withMessages([$field => ['Les balises HTML ne sont pas autorisées dans ce champ.']]);
        }
    }

    private function validateMarkupField(string $value, string $field): void
    {
        if (!preg_match('/<\/?[a-z][^>]*>/i', $value)) {
            return;
        }

        $clean = $this->sanitizeHtml($value, true);
        if ($clean !== $value) {
            throw ValidationException::withMessages([$field => ['Le HTML doit respecter la liste blanche autorisée.']]);
        }
    }

    private function sanitizeHtml(string $html, bool $rejectInvalid): string
    {
        if (!preg_match('/<\/?[a-z][^>]*>/i', $html)) {
            return $html;
        }

        $previousState = libxml_use_internal_errors(true);
        $document = new \DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<!doctype html><html><body><div id="seo-root">' . $html . '</div></body></html>',
            LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        $root = $document->getElementById('seo-root');
        if (!$root) {
            return $rejectInvalid ? '' : e($html);
        }

        $invalid = false;
        $walk = function (\DOMNode $node) use (&$walk, &$invalid): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child instanceof \DOMComment) {
                    $invalid = true;
                    continue;
                }
                if ($child instanceof \DOMElement) {
                    if (!in_array(strtolower($child->tagName), self::ALLOWED_HTML_TAGS, true)) {
                        $invalid = true;
                    }
                    foreach (iterator_to_array($child->attributes) as $attribute) {
                        if (strtolower($child->tagName) !== 'a' || $attribute->name !== 'href') {
                            $invalid = true;
                        }
                    }
                    if (strtolower($child->tagName) === 'a') {
                        $href = $child->getAttribute('href');
                        if (!$href || !$this->isExistingInternalLink($href)) {
                            $invalid = true;
                        }
                    }
                }
                $walk($child);
            }
        };
        $walk($root);

        if ($invalid && $rejectInvalid) {
            return '';
        }
        if ($invalid) {
            return e(strip_tags($html));
        }

        $result = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $result .= $document->saveHTML($child);
        }

        return $result;
    }

    private function isExistingInternalLink(string $href): bool
    {
        if (!str_starts_with($href, '/') || str_starts_with($href, '//') || str_contains($href, '\\')) {
            return false;
        }

        $parts = parse_url($href);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['fragment'])) {
            return false;
        }
        $path = $parts['path'] ?? '';
        $query = $parts['query'] ?? '';
        if ($query !== '' && $path !== '/boutique') {
            return false;
        }

        $staticRoutes = [
            '/' => 'seo.home',
            '/boutique' => 'seo.boutique',
            '/showrooms' => 'seo.showrooms',
            '/a-propos' => 'seo.about',
            '/contact' => 'seo.contact',
            '/blog' => 'seo.blog_index',
        ];
        if (isset($staticRoutes[$path]) && Route::has($staticRoutes[$path])) {
            if ($query === '') {
                return true;
            }

            parse_str($query, $parameters);
            $categorySlug = $parameters['categorie'] ?? null;
            return count($parameters) === 1
                && is_string($categorySlug)
                && Categorie::query()->get(['id', 'label', 'slug'])->contains(
                    static fn (Categorie $category): bool =>
                        (string) ($category->slug ?: Slug::make($category->label ?: (string) $category->id)) === $categorySlug
                );
        }

        if (preg_match('#^/produit/([^/]+)$#', $path, $matches)) {
            return Route::has('seo.produit') && Product::query()->where('slug', $matches[1])->exists();
        }

        if (preg_match('#^/blog/([^/]+)$#', $path, $matches)) {
            return Route::has('seo.blog') && BlogPost::query()->where('slug', $matches[1])->where('published', true)->exists();
        }

        if (preg_match('#^/boutique/([^/]+)$#', $path, $matches)) {
            return Route::has('seo.categorie') && Categorie::query()->get(['id', 'label', 'slug'])->contains(
                static fn (Categorie $category): bool =>
                    (string) ($category->slug ?: Slug::make($category->label ?: (string) $category->id)) === $matches[1]
            );
        }

        return false;
    }
}
