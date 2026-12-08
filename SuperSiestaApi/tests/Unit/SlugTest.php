<?php

namespace Tests\Unit;

use App\Support\Slug;
use PHPUnit\Framework\TestCase;

class SlugTest extends TestCase
{
    public function test_it_transliterates_accents_replaces_plus_and_normalizes_separators(): void
    {
        $this->assertSame('orthopedique', Slug::make('Orthopédique'));
        $this->assertSame('medico', Slug::make('Médico'));
        $this->assertSame('viscoelastique', Slug::make('viscoélastique'));
        $this->assertSame(
            'oreiller-orthopedique-relax-pillow',
            Slug::make('Oreiller Orthopédique Relax Pillow')
        );
        $this->assertSame('relax-plus', Slug::make('Relax+'));
        $this->assertSame('venise-plus-gold', Slug::make('Venise+ Gold'));
        $this->assertSame('medico-pillow', Slug::make('Médico Pillow'));
        $this->assertSame('orthopedie-plus-matelas-90x190', Slug::make('  Orthopédie + Matelas 90x190  '));
        $this->assertSame('a-plus-plus-b', Slug::make('A++B'));
        $this->assertSame('relax', Slug::make('ماتلاس-Relax'));
    }

    public function test_it_normalizes_existing_slugs_and_restores_plus_tokens_from_names(): void
    {
        $this->assertSame('guide-choisir-matelas', Slug::normalizeExisting('guide-choisir-matelas', 'Titre différent'));
        $this->assertSame('matelas-relax-plus', Slug::normalizeExisting('Matelas-relax', 'Relax+'));
        $this->assertSame('venise-plus-gold', Slug::normalizeExisting('Venise-Gold', 'Venise+ Gold'));
        $this->assertSame('matelas-tendresse-plus', Slug::normalizeExisting('Matelas-Tendresse+'));
        $this->assertSame('matelas-venise-plus', Slug::make('Matelas-Venise+'));
        $this->assertSame('matelas-venise-plus', Slug::normalizeExisting('Matelas-Venise+'));
        $this->assertSame('matelas-medico-pillow', Slug::normalizeExisting('Matelas-Médico-pillow'));
        $this->assertSame('medico-pillow', Slug::normalizeExisting('m-dico-pillow', 'Médico Pillow'));
        $this->assertSame(
            'top-relax-matelas-viscoelastique',
            Slug::normalizeExisting('top-relax-matelas-visco-lastique', 'Top Relax Matelas Viscoélastique')
        );
        $this->assertSame(
            'oreiller-orthopedique-relax-pillow',
            Slug::normalizeExisting(
                'oreiller-orthop-dique-relax-pillow',
                'Oreiller Orthopédique Relax Pillow'
            )
        );
    }

    public function test_it_caps_generated_slugs_at_sixty_characters(): void
    {
        $slug = Slug::make(str_repeat('matelas-extra-long-', 8));

        $this->assertLessThanOrEqual(60, strlen($slug));
        $this->assertTrue(Slug::isValid($slug));
    }

    public function test_it_validates_only_lowercase_ascii_words_separated_by_hyphens(): void
    {
        $this->assertTrue(Slug::isValid('medico-pillow-2'));
        $this->assertFalse(Slug::isValid('Médico-Pillow'));
        $this->assertFalse(Slug::isValid('medico pillow'));
        $this->assertFalse(Slug::isValid('medico--pillow'));
        $this->assertFalse(Slug::isValid(str_repeat('a', 61)));
    }

    public function test_validation_rule_is_a_laravel_regex_rule_string(): void
    {
        $this->assertSame(
            'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            Slug::validationRule()
        );
    }

    public function test_it_adds_a_deterministic_suffix_when_a_candidate_is_taken(): void
    {
        $taken = ['medico-pillow' => true, 'medico-pillow-2' => true];

        $this->assertSame(
            'medico-pillow-3',
            Slug::unique('Médico Pillow', static fn (string $slug): bool => isset($taken[$slug]))
        );
    }
}
