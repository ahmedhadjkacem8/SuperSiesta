<?php

namespace Database\Seeders;

use App\Models\SeoBlock;
use App\Models\SeoFaq;
use App\Models\SeoFlag;
use App\Models\SeoPage;
use Illuminate\Database\Seeder;

class HomeSeoContentSeeder extends Seeder
{
    public function run(): void
    {
        $config = config('home_seo');

        SeoPage::firstOrCreate(
            ['page_key' => 'home'],
            [
                'meta_title' => $config['meta']['title'],
                'meta_description' => $config['meta']['description'],
                'faq_title' => $config['blocks']['faq_title'],
                'medico_product_slug' => $config['medico_product_slug'] ?? 'ortho-medical',
                'published_at' => now(),
            ]
        );

        foreach ($config['blocks'] as $position => $block) {
            $blockKey = $position;
            if ($blockKey === 'faq_title' || !is_array($block)) {
                continue;
            }

            SeoBlock::firstOrCreate(
                ['page_key' => 'home', 'block_key' => $blockKey],
                [
                    'position' => (array_search($blockKey, array_keys($config['blocks']), true) + 1) * 10,
                    'title' => $block['title'],
                    'body' => $block['body'],
                    'cta_label' => $block['cta_label'],
                    'cta_url' => $block['cta_url'],
                    'enabled' => true,
                    'requires_variables' => [],
                    'published_at' => now(),
                ]
            );
        }

        foreach (array_values($config['faq']) as $position => $faq) {
            SeoFaq::firstOrCreate(
                ['page_key' => 'home', 'faq_key' => sprintf('faq-%02d', $position + 1)],
                [
                    'position' => ($position + 1) * 10,
                    'question' => $faq['question'],
                    'answer' => $faq['answer'],
                    'enabled' => true,
                    'requires_variables' => $faq['requires'] ?? [],
                    'published_at' => now(),
                ]
            );
        }

        SeoFlag::firstOrCreate(
            ['page_key' => 'home', 'key' => 'delivery_claim_confirmed'],
            ['value' => (bool) ($config['delivery_claim_confirmed'] ?? false)]
        );
    }
}
