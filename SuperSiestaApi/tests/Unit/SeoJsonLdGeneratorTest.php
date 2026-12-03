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
            'opening_days' => [],
        ];

        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd($showroom, 'LocalBusiness', 'showrooms');

        $this->assertSame('TN', $jsonLd['address']['addressCountry']);
    }

    public function test_faq_schema_is_not_generated_without_visible_faq_content(): void
    {
        $jsonLd = (new SeoJsonLdGenerator())->generateJsonLd((object) ['name' => 'FAQ'], 'FAQPage', 'faq');

        $this->assertSame([], $jsonLd);
    }
}
