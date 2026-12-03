<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\SeoJsonLdGenerator;
use Tests\TestCase;

class SeoJsonLdGeneratorTest extends TestCase
{
    public function test_product_offers_use_tunisian_currency_and_market_copy(): void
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
        $this->assertStringContainsString('450 TND', $meta['meta_title']);
        $this->assertStringContainsString('Tunisie', $meta['meta_description']);
        $this->assertStringContainsString('Tunisie', $meta['meta_keywords']);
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
