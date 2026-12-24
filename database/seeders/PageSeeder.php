<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Starting texts for the legal and help pages:
 *   php artisan db:seed --class=PageSeeder
 *
 * Existing pages are never overwritten, so it is safe to run again.
 * The texts are templates: edit them in the admin panel (Content → Pages)
 * and have the privacy policy and terms reviewed before going live.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            Page::PRIVACY => 'Privacy Policy',
            Page::TERMS => 'Terms of Service',
            'shipping-returns' => 'Shipping & Returns',
            'contact' => 'Contact Us',
        ];

        foreach (array_keys($pages) as $sort => $slug) {
            Page::query()->firstOrCreate(['slug' => $slug], [
                'title' => $pages[$slug],
                'content' => file_get_contents(__DIR__."/pages/{$slug}.html"),
                'is_published' => true,
                'show_in_footer' => true,
                'sort_order' => $sort,
            ]);
        }
    }
}
