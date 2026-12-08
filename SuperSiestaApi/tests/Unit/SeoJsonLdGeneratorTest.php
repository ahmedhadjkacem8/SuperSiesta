<?php

namespace Tests\Unit;

use App\Models\Gamme;
use App\Models\Product;
use App\Services\SeoJsonLdGenerator;
use Tests\TestCase;

class SeoJsonLdGeneratorTest extends TestCase
{
    public function test_product_offers_use_real_tunisian_price_without_invented_stock(): void
    {
        $product = new Product();
        $product->id = 'product-test';
        $product->name = 'Matelas test';
        $product->slug = 'matelas-test';
        $product->setRelation('sizes', collect([
            (object) ['label' => '90x190', 'price' => 450],
        ]));

        $generator = new SeoJsonLdGenerator();
        $jsonLd = $generator->generateJsonLd($product, 'Product', 'product-test');
        $meta = $generator->generateMetaFields($product, 'Product');

        $this->assertSame('TND', $jsonLd['offers']['priceCurrency']);
        $this->assertSame('450', $jsonLd['offers']['price']);
        $this->assertArrayNotHasKey('availability', $jsonLd['offers']);
        $this->assertSame('Super Siesta', $jsonLd['brand']['name']);
        $this->assertGreaterThanOrEqual(50, mb_strlen($meta['meta_title']));
        $this->assertLessThanOrEqual(60, mb_strlen($meta['meta_title']));
        $this->assertGreaterThanOrEqual(120, mb_strlen($meta['meta_description']));
        $this->assertLessThanOrEqual(155, mb_strlen($meta['meta_description']));
        $this->assertStringContainsString('Tunisie', $meta['meta_keywords']);
    }

    public function test_product_schema_omits_zero_prices_and_fake_reviews(): void
    {
        $product = new Product();
        $product->id = 'product-without-valid-price';
        $product->name = 'Oreiller test';
        $product->slug = 'oreiller-test';
        $product->setRelation('sizes', collect([
            (object) ['label' => 'Standard', 'price' => 0],
        ]));

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd($product, 'Product', 'product-test');

        $this->assertArrayNotHasKey('offers', $jsonLd);
        $this->assertArrayNotHasKey('aggregateRating', $jsonLd);
        $this->assertArrayNotHasKey('review', $jsonLd);
    }

    public function test_article_author_is_the_super_siesta_organization(): void
    {
        config(['app.name' => 'A Different Application Name']);
        $post = (object) [
            'slug' => 'article-test',
            'title' => 'Article test',
            'excerpt' => 'Résumé de l’article.',
            'content' => 'Contenu de l’article.',
            'image_url' => null,
            'published_at' => null,
            'updated_at' => null,
            'tags' => [],
        ];

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd($post, 'Article', 'blog_article-test');

        $this->assertSame([
            '@type' => 'Organization',
            'name' => 'Super Siesta',
        ], $jsonLd['author']);
        $this->assertArrayNotHasKey('datePublished', $jsonLd);
        $this->assertArrayNotHasKey('dateModified', $jsonLd);
    }

    public function test_organization_schema_uses_the_canonical_contact_email(): void
    {
        config(['app.name' => 'A Different Application Name']);

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd((object) [], 'Organization', 'home');

        $this->assertSame('Super Siesta', $jsonLd['name']);
        $this->assertSame('https://siestaofficiel.com', $jsonLd['url']);
        $this->assertSame('contact@siestaofficiel.com', $jsonLd['email']);
        $this->assertSame('contact@siestaofficiel.com', $jsonLd['contactPoint']['email']);
    }

    public function test_gamme_collection_schema_uses_its_public_route_and_name(): void
    {
        $gamme = new Gamme();
        $gamme->name = 'Collection Confort';
        $gamme->slug = 'collection-confort';
        $gamme->description = 'Une collection pour un sommeil confortable.';

        $generator = new SeoJsonLdGenerator();
        $jsonLd = $generator->generateJsonLd($gamme, 'CollectionPage', 'gamme_collection-confort');
        $meta = $generator->generateMetaFields($gamme, 'CollectionPage');

        $this->assertSame('Collection Confort | Super Siesta', $jsonLd['name']);
        $this->assertStringEndsWith('/gamme/collection-confort', $jsonLd['url']);
        $this->assertGreaterThanOrEqual(50, mb_strlen($meta['meta_title']));
        $this->assertLessThanOrEqual(60, mb_strlen($meta['meta_title']));
        $this->assertGreaterThanOrEqual(120, mb_strlen($meta['meta_description']));
        $this->assertLessThanOrEqual(155, mb_strlen($meta['meta_description']));
    }

    public function test_showroom_schema_uses_tunisia_country_code(): void
    {
        $showroom = (object) [
            'name' => 'Showroom Tunis',
            'address' => 'Avenue Habib Bourguiba',
            'city' => 'Tunis',
            'phone' => '+216 71 234 567',
            'email' => 'contact@example.com',
            'opening_days' => [
                'mon' => true,
                'tue' => true,
                'wed' => false,
                'sun' => true,
            ],
            'opening_hours_from' => '8:00',
            'opening_hours_until' => '19:30',
        ];

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd($showroom, 'LocalBusiness', 'showrooms');

        $this->assertSame('TN', $jsonLd['address']['addressCountry']);
        $this->assertSame('FurnitureStore', $jsonLd['@type']);
        $this->assertSame('+21671234567', $jsonLd['telephone']);
        $this->assertSame('contact@example.com', $jsonLd['email']);
        $this->assertSame([[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => [
                'https://schema.org/Monday',
                'https://schema.org/Tuesday',
                'https://schema.org/Sunday',
            ],
            'opens' => '08:00',
            'closes' => '19:30',
        ]], $jsonLd['openingHoursSpecification']);
    }

    public function test_showroom_schema_omits_invalid_email_and_incomplete_hours(): void
    {
        $showroom = (object) [
            'name' => 'Showroom Sousse',
            'phone' => '73 123 456',
            'email' => 'not-an-email',
            'opening_days' => ['sat' => true, 'sun' => false],
            'opening_hours_from' => '09:00',
        ];

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd($showroom, 'LocalBusiness', 'showrooms');

        $this->assertSame('+21673123456', $jsonLd['telephone']);
        $this->assertArrayNotHasKey('email', $jsonLd);
        $this->assertArrayNotHasKey('openingHoursSpecification', $jsonLd);
    }

    public function test_faq_schema_is_not_generated_without_visible_faq_content(): void
    {
        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd((object) ['name' => 'FAQ'], 'FAQPage', 'faq');

        $this->assertSame([], $jsonLd);
    }
}
