<?php

namespace Database\Seeders;

use App\Support\PagePresets;
use Illuminate\Database\Seeder;

/**
 * Starting texts for the common store pages (about, contact, shipping, returns,
 * payment methods, privacy policy, terms of service), in English and Chinese:
 *   php artisan db:seed --class=PageSeeder
 *
 * Existing pages are never overwritten, so it is safe to run again.
 * The texts are templates: edit the parts in [brackets] in the admin panel
 * (Content → Pages) and have the privacy policy and terms reviewed before going live.
 * The admin panel's "create missing pages" button does the same but saves drafts.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {
        PagePresets::create();
    }
}
