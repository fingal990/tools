<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\MediaFile;
use App\Models\Product;
use App\Models\ProjectCase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Demo homepage banners and project cases with generated placeholder pictures
 * (replace them with real photos in the admin). Run after DemoLedSeeder:
 *
 *   php artisan db:seed --class=DemoLedContentSeeder
 */
class DemoLedContentSeeder extends Seeder
{
    public function run(): void
    {
        $banners = [
            ['Rental LED Screens for Stages & Events', 'Die-casting 500 × 500 mm cabinets from P2.6 to P4.81, front or rear service.', 'Get an instant quote', '/quote', [14, 30, 70]],
            ['Outdoor LED Displays, 5000 cd/sqm', 'IP65 cabinets for festivals, stadiums and advertising.', 'View outdoor screens', '/category/outdoor-rental-led-display', [8, 60, 90]],
            ['Factory Direct, Shipped Worldwide', 'Receiving cards, power supplies and flight cases included in the cabinet price.', 'See our projects', '/projects', [40, 20, 80]],
        ];

        foreach ($banners as $index => [$title, $subtitle, $button, $link, $rgb]) {
            Banner::query()->updateOrCreate(['title' => $title], [
                'subtitle' => $subtitle,
                'button_text' => $button,
                'link' => $link,
                'image' => $this->picture("demo/banner-{$index}.jpg", 1920, 640, $rgb),
                'image_alt' => $title,
                'sort_order' => $index,
                'is_active' => true,
            ]);
        }

        $cabinets = Product::query()->whereIn('sku', ['ISR-P4.81-500x500', 'ISR-P2.6-500x500-GOB', 'OSR-P3.91-500x1000'])->get()->keyBy('sku');

        $cases = [
            ['Concert Stage Backdrop, 48 sqm', 'Stage & Events', 'Madrid', 'ES', 2026, 'P3.91 outdoor rental, 12 m × 4 m', 'OSR-P3.91-500x1000', [20, 40, 90]],
            ['Exhibition Booth Video Wall', 'Conference & Corporate', 'Dubai', 'AE', 2026, 'P2.6 GOB indoor rental, 6 m × 3 m', 'ISR-P2.6-500x500-GOB', [60, 30, 90]],
            ['Church Worship Screen', 'Church & Worship', 'Houston', 'US', 2025, 'P4.81 indoor rental, 5 m × 3 m', 'ISR-P4.81-500x500', [10, 70, 80]],
        ];

        foreach ($cases as $index => [$title, $application, $location, $country, $year, $spec, $sku, $rgb]) {
            $images = [
                $this->picture("demo/project-{$index}-1.jpg", 1200, 750, $rgb),
                $this->picture("demo/project-{$index}-2.jpg", 1200, 750, array_map(fn ($c) => min(255, $c + 30), $rgb)),
            ];

            $case = ProjectCase::query()->updateOrCreate(['title' => $title], [
                'application' => $application,
                'location' => $location,
                'country' => $country,
                'year' => $year,
                'screen_spec' => $spec,
                'images' => $images,
                'image_alts' => [$title, $title.' during installation'],
                'summary' => "{$spec} installed in {$location}. Delivered in flight cases and set up by the customer's crew in one day.",
                'content' => '<p>The customer needed a bright, lightweight screen that a small crew could set up quickly. We supplied pre-configured cabinets with receiving cards and power supplies installed, plus the sending box and cables.</p><h2>Result</h2><p>The screen ran for the whole event without a single failed module.</p>',
                'is_active' => true,
                'is_featured' => true,
                'sort_order' => $index,
            ]);

            if ($product = $cabinets->get($sku)) {
                $case->products()->sync([$product->id => ['sort_order' => 0]]);
            }
        }
    }

    /**
     * A dark gradient placeholder with an LED dot pattern, saved on the media disk and listed in the file manager.
     *
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function picture(string $path, int $width, int $height, array $rgb): string
    {
        $disk = Storage::disk(MediaFile::DISK);

        if (! $disk->exists($path)) {
            $image = imagecreatetruecolor($width, $height);

            for ($x = 0; $x < $width; $x += 4) {
                $t = $x / $width;
                $color = imagecolorallocate($image, (int) ($rgb[0] * (1 - $t)), (int) ($rgb[1] * (1 - $t / 2)), (int) min(255, $rgb[2] + 60 * $t));
                imagefilledrectangle($image, $x, 0, $x + 3, $height, $color);
            }

            $dot = imagecolorallocatealpha($image, 255, 255, 255, 110);

            for ($y = 12; $y < $height; $y += 24) {
                for ($x = (int) ($width * 0.55); $x < $width; $x += 24) {
                    imagefilledellipse($image, $x, $y, 6, 6, $dot);
                }
            }

            ob_start();
            imagejpeg($image, null, 82);
            $disk->put($path, (string) ob_get_clean());
            imagedestroy($image);
        }

        MediaFile::query()->firstOrCreate(['path' => $path], [
            'name' => basename($path),
            'mime_type' => 'image/jpeg',
            'size' => $disk->size($path),
            'width' => $width,
            'height' => $height,
        ]);

        return $path;
    }
}
