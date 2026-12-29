<?php

namespace Database\Seeders;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Models\Quote;
use App\Models\StatDaily;
use App\Models\StatEvent;
use App\Models\StatOnlineVisitor;
use App\Support\Stats\Stats;
use App\Support\Stats\StatsAggregator;
use Illuminate\Database\Seeder;

/**
 * 演示用的访问统计（最近 60 天），只用于演示站和截图：
 *   php artisan db:seed --class=Database\\Seeders\\DemoStatsSeeder
 * 已有统计数据时会先询问是否清空；生产环境不运行。
 */
class DemoStatsSeeder extends Seeder
{
    private const DAYS = 60;

    /**
     * @var array<string, int> value => weight
     */
    private const COUNTRIES = [
        'US' => 22, 'DE' => 10, 'GB' => 8, 'AE' => 7, 'SA' => 6, 'AU' => 5, 'FR' => 5, 'NL' => 4, 'PL' => 4, 'BR' => 4,
        'MX' => 4, 'IN' => 4, 'ES' => 3, 'IT' => 3, 'FI' => 2, 'CA' => 3, 'TR' => 2, 'ZA' => 2, '' => 2,
    ];

    private const SOURCES = [
        ['direct', null, null, null, 34],
        ['search', 'Google', 'google.com', null, 28],
        ['search', 'Bing', 'bing.com', null, 4],
        ['search', 'Baidu', 'baidu.com', null, 2],
        ['search', 'DuckDuckGo', 'duckduckgo.com', null, 2],
        ['social', 'LinkedIn', 'linkedin.com', null, 6],
        ['social', 'Facebook', 'm.facebook.com', null, 4],
        ['social', 'YouTube', 'youtube.com', null, 3],
        ['social', 'WhatsApp', 'web.whatsapp.com', null, 2],
        ['referral', 'ledinside.com', 'ledinside.com', null, 3],
        ['referral', 'made-in-china.com', 'made-in-china.com', null, 3],
        ['campaign', 'newsletter', null, 'spring-rental', 5],
        ['campaign', 'google-ads', 'google.com', 'p3-indoor-rental', 4],
    ];

    private const TERMS = ['p3.91 rental', 'p2.6', 'outdoor led screen', 'stage led wall', 'p4.81', 'led cabinet 500x500', 'transparent led', 'mesh screen', 'flexible led', 'p1.9 indoor', 'church led wall'];

    private const ZERO_TERMS = ['oled', 'led floor dance', 'holographic fan'];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoStatsSeeder 不在生产环境运行。');

            return;
        }

        if ((StatEvent::query()->exists() || StatDaily::query()->exists())
            && ! $this->command?->confirm('已经有访问统计数据。清空后生成演示数据？', false)) {
            return;
        }

        StatEvent::query()->delete();
        StatDaily::query()->delete();
        StatOnlineVisitor::query()->delete();

        mt_srand(20270112);

        // id => path of the real storefront page
        $products = Product::query()->where('is_active', true)->orderBy('id')->pluck('slug', 'id')->map(fn ($slug) => '/product/'.$slug)->all();
        $cabinets = Product::query()->where('is_active', true)->whereHas('spec', fn ($q) => $q->where('pixel_pitch', '>', 0)->where('cabinet_width', '>', 0))->pluck('id')->all() ?: array_keys($products);
        $categories = Category::query()->where('is_active', true)->pluck('slug', 'id')->map(fn ($slug) => '/category/'.$slug)->all();
        $posts = BlogPost::query()->where('is_published', true)->orderByDesc('published_at')->pluck('slug', 'id')->map(fn ($slug) => '/blog/'.$slug)->all();
        $projects = ProjectCase::query()->where('is_active', true)->pluck('slug', 'id')->map(fn ($slug) => '/projects/'.$slug)->all();
        $pages = Page::query()->where('is_published', true)->pluck('slug', 'id')->map(fn ($slug) => '/pages/'.$slug)->all();
        $quotes = Quote::query()->pluck('product_id', 'id')->all();

        $today = Stats::today();
        $rows = [];

        for ($offset = self::DAYS - 1; $offset >= 0; $offset--) {
            $day = $today->subDays($offset);
            $weekday = (int) $day->dayOfWeekIso;
            // Growing traffic, quieter at weekends; today only up to now
            $visitors = (int) round((45 + (self::DAYS - $offset) * 0.9) * ($weekday >= 6 ? 0.6 : 1) * (0.85 + mt_rand(0, 30) / 100));

            if ($offset === 0) {
                $visitors = (int) round($visitors * max(0.15, now(Stats::timezone())->hour / 24));
            }

            for ($v = 0; $v < $visitors; $v++) {
                $visitor = substr(hash('sha256', "demo|{$day->toDateString()}|{$v}"), 0, 32);
                $country = $this->pick(self::COUNTRIES);
                $device = $this->pick(['desktop' => 62, 'mobile' => 32, 'tablet' => 6]);
                $browser = $device === 'desktop' ? $this->pick(['Chrome' => 62, 'Edge' => 14, 'Safari' => 12, 'Firefox' => 9, 'Opera' => 3]) : $this->pick(['Chrome' => 48, 'Safari' => 38, 'Samsung' => 8, 'WeChat' => 3, 'Other' => 3]);
                $source = $this->pickSource();
                $time = $day->setTime(mt_rand(0, $offset === 0 ? max(0, now(Stats::timezone())->hour) : 23), mt_rand(0, 59), mt_rand(0, 59));
                $visits = mt_rand(1, 100) <= 15 ? 2 : 1;
                // Like the real site: "calculated a quote" counts once per visitor and day
                $calculated = false;

                for ($visit = 0; $visit < $visits; $visit++) {
                    $entry = true;
                    $event = function (string $type, string $path, array $extra = []) use (&$rows, &$entry, &$time, $day, $visitor, $country, $device, $browser, $source): void {
                        $rows[] = [
                            'occurred_at' => $time->utc()->toDateTimeString(),
                            'day' => $day->toDateString(),
                            'visitor' => $visitor,
                            'is_entry' => $entry,
                            'type' => $type,
                            'path' => $path,
                            'route' => null,
                            'subject_type' => $extra['subject_type'] ?? null,
                            'subject_id' => $extra['subject_id'] ?? null,
                            'product_id' => $extra['product_id'] ?? null,
                            'source' => $source[0],
                            'source_name' => $source[1],
                            'referrer_host' => $entry ? $source[2] : null,
                            'campaign' => $entry ? $source[3] : null,
                            'country' => $country === '' ? null : $country,
                            'device' => $device,
                            'browser' => $browser,
                            'term' => $extra['term'] ?? null,
                            'results' => $extra['results'] ?? null,
                        ];
                        $entry = false;
                        $time = $time->addSeconds(mt_rand(15, 240));
                    };

                    $this->visit($event, $products, $cabinets, $categories, $posts, $projects, $pages, $quotes, $calculated);
                    $time = $time->addMinutes(mt_rand(45, 240));
                }

                if (count($rows) >= 1000) {
                    StatEvent::query()->insert($rows);
                    $rows = [];
                }
            }
        }

        if ($rows !== []) {
            StatEvent::query()->insert($rows);
        }

        $aggregator = app(StatsAggregator::class);

        for ($offset = self::DAYS - 1; $offset >= 1; $offset--) {
            $aggregator->rollup($today->subDays($offset)->toDateString());
        }

        $paths = ['/', '/products', '/quote', '/blog', '/projects', '/category/indoor-led-display'];

        for ($i = 0; $i < 7; $i++) {
            StatOnlineVisitor::query()->insert([
                'visitor' => substr(hash('sha256', "demo-online|{$i}"), 0, 32),
                'last_seen_at' => now()->subSeconds(mt_rand(5, 280))->toDateTimeString(),
                'path' => $paths[array_rand($paths)],
                'country' => array_rand(array_filter(self::COUNTRIES, fn ($w, $c) => $c !== '', ARRAY_FILTER_USE_BOTH)),
                'device' => $this->pick(['desktop' => 6, 'mobile' => 4]),
                'source' => 'search',
                'source_name' => 'Google',
            ]);
        }

        $this->command?->info('已生成 '.StatEvent::query()->count().' 条演示访问记录（最近 '.self::DAYS.' 天）。');
    }

    /**
     * One visit: a few pages, sometimes the online quotation.
     *
     * @param  array<int, string>  $products  id => path
     * @param  list<int>  $cabinets
     * @param  array<int, string>  $categories
     * @param  array<int, string>  $posts
     * @param  array<int, string>  $projects
     * @param  array<int, string>  $pages
     * @param  array<int, int|null>  $quotes
     */
    private function visit(callable $event, array $products, array $cabinets, array $categories, array $posts, array $projects, array $pages, array $quotes, bool &$calculated): void
    {
        $landing = $this->pick(['home' => 40, 'product' => 30, 'post' => 14, 'category' => 8, 'quote' => 4, 'project' => 4]);
        $pagesLeft = mt_rand(1, 6);
        // A few popular items get most of the views
        $popular = function (array $items, float $skew): int {
            $ids = array_keys($items);

            return $ids[min(count($ids) - 1, (int) floor((mt_rand(0, 1000) / 1001) ** $skew * count($ids)))];
        };
        $view = function (string $type, string $subject, array $items, float $skew) use ($event, $popular): void {
            $id = $popular($items, $skew);
            $event($type, $items[$id], ['subject_type' => $subject, 'subject_id' => $id, 'product_id' => $subject === 'product' ? $id : null]);
        };

        for ($i = 0; $i < $pagesLeft; $i++) {
            $kind = $i === 0 ? $landing : $this->pick(['product' => 38, 'category' => 16, 'home' => 10, 'search' => 10, 'post' => 10, 'project' => 6, 'page' => 5, 'listing' => 5]);

            match (true) {
                $kind === 'product' && $products !== [] => $view('product_view', 'product', $products, 2.0),
                $kind === 'category' && $categories !== [] => $view('category_view', 'category', $categories, 1.5),
                $kind === 'post' && $posts !== [] => $view('post_view', 'post', $posts, 1.6),
                $kind === 'project' && $projects !== [] => $view('project_view', 'project', $projects, 1.3),
                $kind === 'page' && $pages !== [] => $view('page_view', 'page', $pages, 1.2),
                $kind === 'search' => mt_rand(1, 100) <= 14
                    ? $event('search', '/search', ['term' => self::ZERO_TERMS[array_rand(self::ZERO_TERMS)], 'results' => 0])
                    : $event('search', '/search', ['term' => self::TERMS[(int) floor((mt_rand(0, 1000) / 1001) ** 1.5 * count(self::TERMS))], 'results' => mt_rand(1, 18)]),
                $kind === 'listing' => $event('page_view', '/products'),
                $kind === 'quote' => null,
                default => $event('page_view', '/'),
            };
        }

        if ($landing !== 'quote' && mt_rand(1, 100) > 24) {
            return;
        }

        $cabinet = $cabinets === [] ? null : $cabinets[min(count($cabinets) - 1, (int) floor((mt_rand(0, 1000) / 1001) ** 1.4 * count($cabinets)))];
        $event('quote_open', '/quote', ['product_id' => $cabinet]);

        if (mt_rand(1, 100) > 62) {
            return;
        }

        if (! $calculated) {
            $event('quote_calculate', '/quote/calculate', ['product_id' => $cabinet]);
            $calculated = true;
        }

        if (mt_rand(1, 100) > 48) {
            return;
        }

        $quote = $quotes !== [] ? array_rand($quotes) : null;
        $subject = ['subject_type' => 'quote', 'subject_id' => $quote, 'product_id' => $cabinet];
        $event('quote_create', '/quotes/{quote}', $subject);
        $event('page_view', '/quotes/{quote}', $subject);

        if (mt_rand(1, 100) <= 55) {
            $event('quote_pdf', '/quotes/{quote}/pdf', $subject);
        }

        if (mt_rand(1, 100) <= 26) {
            $event('quote_inquiry', '/quotes/{quote}/inquiry', $subject);
        } elseif (mt_rand(1, 100) <= 10) {
            $event('quote_cart', '/quotes/{quote}/cart', $subject);
        }
    }

    /**
     * @param  array<string, int>  $weights
     */
    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_first($weights);
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string, 3: ?string}
     */
    private function pickSource(): array
    {
        $roll = mt_rand(1, array_sum(array_column(self::SOURCES, 4)));

        foreach (self::SOURCES as $source) {
            $roll -= $source[4];

            if ($roll <= 0) {
                return [$source[0], $source[1], $source[2], $source[3]];
            }
        }

        return ['direct', null, null, null];
    }
}
