<?php

namespace App\Support\Stats;

use App\Models\Admin;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProjectCase;
use App\Models\Quote;
use App\Models\StatEvent;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The tabs of 工作台 → 访问统计: turns StatsReport numbers into rows, cards and charts for the
 * page and the CSV export.
 */
class StatisticsPage
{
    /**
     * Tab => [label, icon]. "settings" is only shown with settings.view.
     */
    public const TABS = [
        'overview' => ['总览', 'chart'],
        'visitors' => ['访客与来源', 'globe'],
        'products' => ['商品与搜索', 'bag'],
        'content' => ['文章与内容', 'doc'],
        'quotes' => ['在线报价', 'receipt'],
        'pdf' => ['PDF 下载', 'download'],
        'settings' => ['设置', 'cog'],
    ];

    public const SOURCES = [
        TrafficSource::DIRECT => '直接访问',
        TrafficSource::SEARCH => '搜索引擎',
        TrafficSource::SOCIAL => '社交媒体',
        TrafficSource::REFERRAL => '其他网站',
        TrafficSource::CAMPAIGN => '推广活动',
    ];

    public const DEVICES = ['desktop' => '电脑', 'mobile' => '手机', 'tablet' => '平板'];

    /**
     * Steps of the online quotation, in order (the funnel).
     */
    public const QUOTE_STEPS = [
        'quote_open' => '打开报价页',
        'quote_calculate' => '计算过报价',
        'quote_create' => '生成报价单',
        'quote_pdf' => '下载 PDF',
        'quote_inquiry' => '提交询盘',
    ];

    private const SUBJECT_MODELS = [
        'product' => Product::class,
        'category' => Category::class,
        'post' => BlogPost::class,
        'project' => ProjectCase::class,
        'page' => Page::class,
    ];

    private const EDIT_ROUTES = [
        'product' => 'admin.products.edit',
        'category' => 'admin.categories.edit',
        'post' => 'admin.blog-posts.edit',
        'project' => 'admin.project-cases.edit',
        'page' => 'admin.pages.edit',
    ];

    /**
     * Whose page it is: decides which names link to the edit pages.
     */
    private ?Admin $admin = null;

    public function __construct(private readonly StatsReport $report) {}

    public function forAdmin(Admin $admin): self
    {
        $page = clone $this;
        $page->admin = $admin;

        return $page;
    }

    public function report(): StatsReport
    {
        return $this->report;
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(StatsPeriod $period): array
    {
        $previous = $period->previous();
        $card = function (string $metric, string $field, string $label, string $icon, string $tint, ?string $hint = null) use ($period, $previous): array {
            $value = $this->report->total($period, $metric)[$field];
            $before = $this->report->total($previous, $metric)[$field];

            return ['label' => $label, 'value' => $value, 'previous' => $before, 'change' => StatsReport::change($value, $before), 'icon' => $icon, 'tint' => $tint, 'hint' => $hint];
        };

        $buckets = $period->buckets();
        $series = $this->report->series($period, ['traffic', 'visits', ...array_keys(self::QUOTE_STEPS)]);
        $data = fn (string $metric, string $field = 'count') => array_values(array_map(fn (array $row) => $row[$field], $series[$metric]));

        $sources = $this->sourceRows($period);

        return [
            'cards' => [
                $card('traffic', 'visitors', '访客', 'users', 'bg-sky-50 text-sky-600 ring-sky-100', '每天去重后相加'),
                $card('visits', 'count', '访问次数', 'bolt', 'bg-indigo-50 text-indigo-600 ring-indigo-100', '30 分钟无操作算新的一次'),
                $card('traffic', 'count', '浏览量', 'eye', 'bg-emerald-50 text-emerald-600 ring-emerald-100', '打开的页面数'),
            ],
            'online' => $this->report->onlineCount(),
            'activity' => [
                $card('product_view', 'count', '商品浏览', 'bag', 'bg-sky-50 text-sky-600 ring-sky-100'),
                $card('post_view', 'count', '文章阅读', 'doc', 'bg-violet-50 text-violet-600 ring-violet-100'),
                $card('quote_calculate', 'visitors', '用过报价计算器', 'receipt', 'bg-amber-50 text-amber-600 ring-amber-100', '人数，每人每天算一次'),
                $card('quote_create', 'count', '生成报价单', 'receipt', 'bg-orange-50 text-orange-600 ring-orange-100'),
                $card('quote_pdf', 'count', '下载报价 PDF', 'download', 'bg-rose-50 text-rose-600 ring-rose-100'),
                $card('quote_inquiry', 'count', '报价询盘', 'mail', 'bg-emerald-50 text-emerald-600 ring-emerald-100'),
            ],
            'trafficChart' => [
                'labels' => array_column($buckets, 'label'),
                'datasets' => [
                    ['label' => '浏览量', 'data' => $data('traffic'), 'color' => '#0ea5e9', 'fill' => true],
                    ['label' => '访客', 'data' => $data('traffic', 'visitors'), 'color' => '#6366f1'],
                    ['label' => '访问次数', 'data' => $data('visits'), 'color' => '#10b981', 'hidden' => true],
                ],
            ],
            'quoteChart' => [
                'labels' => array_column($buckets, 'label'),
                'datasets' => [
                    ['label' => '计算过报价', 'data' => $data('quote_calculate', 'visitors'), 'color' => '#f59e0b'],
                    ['label' => '生成报价单', 'data' => $data('quote_create'), 'color' => '#f97316'],
                    ['label' => '下载 PDF', 'data' => $data('quote_pdf'), 'color' => '#f43f5e'],
                    ['label' => '询盘', 'data' => $data('quote_inquiry'), 'color' => '#10b981'],
                ],
            ],
            'topProducts' => $this->subjectRows($period, 'product_view', 'product', 5),
            'sources' => $sources,
            'countries' => $this->countryRows($period, 5),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function visitors(StatsPeriod $period): array
    {
        $devices = $this->shareRows($this->report->top($period, 'traffic', 'device', 10), 'visitors', fn (string $key) => self::DEVICES[$key] ?? $key);

        return [
            'sources' => $this->sourceRows($period),
            'referrers' => array_map(function (array $row) {
                [$source, $name] = array_pad(explode('|', $row['key'], 2), 2, '');
                $source = self::SOURCES[$source] ?? $source;

                return $row + ['source' => $source, 'name' => $name, 'label' => $name.'（'.$source.'）'];
            }, $this->report->top($period, 'visits', 'source_name', 20)),
            'campaigns' => $this->keyLabels($this->report->top($period, 'visits', 'campaign', 20)),
            'countries' => $this->countryRows($period, 30),
            'devices' => $devices,
            'deviceChart' => ['labels' => array_column($devices, 'label'), 'datasets' => [['label' => '访客', 'data' => array_column($devices, 'visitors')]]],
            'browsers' => $this->shareRows($this->report->top($period, 'traffic', 'browser', 10), 'visitors', fn (string $key) => $key),
            'pages' => $this->report->top($period, 'traffic', 'path', 20),
            'entries' => $this->report->top($period, 'visits', 'entry', 20),
            'online' => $this->onlineRows(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function products(StatsPeriod $period): array
    {
        $products = $this->subjectRows($period, 'product_view', 'product', 30);
        $ids = array_column($products, 'key');
        $actions = [];

        foreach (['quote_open', 'quote_create', 'quote_pdf', 'quote_inquiry'] as $type) {
            foreach ($this->report->top($period, $type, 'product', keys: $ids) as $row) {
                $actions[$row['key']][$type] = $row['count'];
            }
        }

        $inquiries = $this->between(ContactMessage::query(), 'created_at', $period)
            ->where('source', ContactMessage::SOURCE_PRODUCT)
            ->whereIn('product_id', $ids)
            ->selectRaw('product_id, count(*) as c')
            ->groupBy('product_id')
            ->pluck('c', 'product_id');

        foreach ($products as &$row) {
            $row['quote_open'] = $actions[$row['key']]['quote_open'] ?? 0;
            $row['quote_create'] = $actions[$row['key']]['quote_create'] ?? 0;
            $row['quote_pdf'] = $actions[$row['key']]['quote_pdf'] ?? 0;
            $row['quote_inquiry'] = $actions[$row['key']]['quote_inquiry'] ?? 0;
            $row['inquiries'] = (int) ($inquiries[(int) $row['key']] ?? 0);
        }
        unset($row);

        $searches = $this->report->total($period, 'search');

        return [
            'products' => $products,
            'categories' => $this->subjectRows($period, 'category_view', 'category', 20),
            'searches' => $searches,
            'terms' => $this->keyLabels($this->report->top($period, 'search', 'term', 30)),
            'zeroTerms' => $this->keyLabels($this->report->top($period, 'search', 'zero', 30)),
            'zeroTotal' => array_sum(array_column($this->report->top($period, 'search', 'zero', 1000), 'count')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function content(StatsPeriod $period): array
    {
        $posts = $this->subjectRows($period, 'post_view', 'post', 30);
        $models = BlogPost::query()->whereKey(array_column($posts, 'key'))->with('category')->get()->keyBy('id');

        foreach ($posts as &$row) {
            $post = $models->get((int) $row['key']);
            $row['lifetime'] = $post?->view_count;
            $row['published_at'] = $post?->published_at;
            $row['category'] = $post?->category ? ($post->category->name_zh ?: $post->category->name) : null;
        }
        unset($row);

        // Views per blog category: every post viewed in the period, not only the top list.
        $allPosts = $this->report->top($period, 'post_view', 'subject', 5000);
        $categoryOf = BlogPost::query()->whereKey(array_column($allPosts, 'key'))->pluck('blog_category_id', 'id');
        $byCategory = [];

        foreach ($allPosts as $row) {
            $category = $categoryOf[(int) $row['key']] ?? null;
            $byCategory[$category ?? 0] ??= ['key' => (string) ($category ?? 0), 'count' => 0, 'visitors' => 0, 'posts' => 0];
            $byCategory[$category ?? 0]['count'] += $row['count'];
            $byCategory[$category ?? 0]['visitors'] += $row['visitors'];
            $byCategory[$category ?? 0]['posts']++;
        }

        $categoryNames = BlogCategory::query()->whereKey(array_keys($byCategory))->get()->mapWithKeys(fn (BlogCategory $c) => [$c->id => $c->name_zh ?: $c->name]);
        $byCategory = collect($byCategory)
            ->map(fn (array $row) => $row + [
                'label' => $row['key'] === '0' ? '未分类 / 已删除' : ($categoryNames[(int) $row['key']] ?? '已删除的分类'),
                'hint' => $row['posts'].' 篇',
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        $published = $this->between(BlogPost::query(), 'published_at', $period)
            ->where('is_published', true)
            ->orderByDesc('published_at')
            ->limit(30)
            ->get();
        $publishedViews = collect($this->report->top($period, 'post_view', 'subject', keys: $published->pluck('id')->all()))->keyBy('key');

        return [
            'postViews' => $this->report->total($period, 'post_view'),
            'posts' => $posts,
            'byCategory' => $byCategory,
            'published' => $published->map(fn (BlogPost $post) => [
                'label' => $post->title_zh ?: $post->title,
                'url' => $this->editUrl('post', $post),
                'published_at' => $post->published_at,
                'count' => $publishedViews[(string) $post->id]['count'] ?? 0,
                'visitors' => $publishedViews[(string) $post->id]['visitors'] ?? 0,
                'lifetime' => $post->view_count,
            ])->all(),
            'projects' => $this->subjectRows($period, 'project_view', 'project', 10),
            'pages' => $this->subjectRows($period, 'page_view', 'page', 10),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quotes(StatsPeriod $period): array
    {
        $steps = [];
        $first = null;

        foreach (self::QUOTE_STEPS as $type => $label) {
            $total = $this->report->total($period, $type);
            $first ??= $total['visitors'];
            $steps[] = [
                'type' => $type,
                'label' => $label,
                'count' => $total['count'],
                'visitors' => $total['visitors'],
                'rate' => $first > 0 ? round($total['visitors'] / $first * 100, 1) : null,
            ];
        }

        $buckets = $period->buckets();
        $series = $this->report->series($period, array_keys(self::QUOTE_STEPS));

        // Per cabinet: every product that appears in any step.
        $perProduct = [];

        foreach ([...array_keys(self::QUOTE_STEPS), 'quote_cart'] as $type) {
            foreach ($this->report->top($period, $type, 'product', 200) as $row) {
                $perProduct[$row['key']][$type] = $type === 'quote_calculate' ? $row['visitors'] : $row['count'];
            }
        }

        // Quotation records (报价单 list, including ones from robots) for the amounts.
        $saved = $this->between(Quote::query(), 'created_at', $period)
            ->whereNotNull('product_id')
            ->selectRaw('product_id, count(*) as c, avg(total) as average')
            ->groupBy('product_id')
            ->toBase()
            ->get();

        foreach ($saved as $row) {
            $key = (string) $row->product_id;
            $perProduct[$key]['saved'] = (int) $row->c;
            $perProduct[$key]['average'] = Money::format((int) round((float) $row->average));
        }

        $names = $this->labels('product', array_keys($perProduct));
        $cabinets = collect($perProduct)
            ->map(fn (array $row, $key) => $row + ['key' => (string) $key] + $names[(string) $key])
            ->sortByDesc(fn (array $row) => [$row['quote_create'] ?? 0, $row['quote_open'] ?? 0])
            ->values()
            ->all();

        $countries = config('countries');
        $inquiryCountries = $this->between(Quote::query(), 'submitted_at', $period)
            ->selectRaw('country, count(*) as c')
            ->groupBy('country')
            ->orderByDesc('c')
            ->limit(20)
            ->toBase()
            ->get()
            ->map(fn (object $row) => ['key' => (string) $row->country, 'label' => $row->country ? ($countries[$row->country] ?? $row->country) : '未填写', 'count' => (int) $row->c])
            ->all();

        return [
            'steps' => $steps,
            'chart' => [
                'labels' => array_column($buckets, 'label'),
                'datasets' => [
                    ['label' => '打开报价页（人）', 'data' => array_values(array_column($series['quote_open'], 'visitors')), 'color' => '#94a3b8'],
                    ['label' => '计算过报价（人）', 'data' => array_values(array_column($series['quote_calculate'], 'visitors')), 'color' => '#f59e0b'],
                    ['label' => '生成报价单', 'data' => array_values(array_column($series['quote_create'], 'count')), 'color' => '#f97316'],
                    ['label' => '询盘', 'data' => array_values(array_column($series['quote_inquiry'], 'count')), 'color' => '#10b981'],
                ],
            ],
            'cabinets' => $cabinets,
            'inquiryCountries' => $inquiryCountries,
            'savedTotal' => (int) $saved->sum('c'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pdf(StatsPeriod $period): array
    {
        $buckets = $period->buckets();
        $series = $this->report->series($period, ['quote_pdf']);
        $total = $this->report->total($period, 'quote_pdf');
        $previous = $this->report->total($period->previous(), 'quote_pdf');

        $recent = StatEvent::query()
            ->where('type', 'quote_pdf')
            ->whereBetween('day', [$period->fromDay(), $period->toDay()])
            ->latest('occurred_at')
            ->latest('id')
            ->limit(50)
            ->get();
        $quotes = Quote::query()->whereKey($recent->pluck('subject_id')->filter()->unique()->all())->get(['id', 'number', 'product_id', 'total', 'currency'])->keyBy('id');
        $products = $this->labels('product', $recent->pluck('product_id')->filter()->unique()->all());
        $countries = config('countries');
        $canViewQuotes = $this->admin?->can('viewAny', Quote::class) ?? false;

        return [
            'total' => $total,
            'previous' => $previous['count'],
            'change' => StatsReport::change($total['count'], $previous['count']),
            'chart' => [
                'labels' => array_column($buckets, 'label'),
                'datasets' => [
                    ['label' => '下载次数', 'data' => array_values(array_column($series['quote_pdf'], 'count')), 'color' => '#f43f5e', 'fill' => true],
                    ['label' => '下载人数', 'data' => array_values(array_column($series['quote_pdf'], 'visitors')), 'color' => '#6366f1'],
                ],
            ],
            'products' => array_map(fn (array $row) => $row + $this->labels('product', [$row['key']])[$row['key']], $this->report->top($period, 'quote_pdf', 'product', 20)),
            'countries' => array_map(fn (array $row) => $row + ['label' => $row['key'] === '' ? '未知' : ($countries[$row['key']] ?? $row['key'])], $this->report->top($period, 'quote_pdf', 'country', 20)),
            'recent' => $recent->map(function (StatEvent $event) use ($quotes, $products, $countries, $canViewQuotes) {
                $quote = $quotes->get((int) $event->subject_id);

                return [
                    'at' => $event->occurred_at->copy()->setTimezone(Stats::timezone()),
                    'quote' => $quote?->number ?? ($event->subject_id ? '已删除' : '—'),
                    'quote_url' => $quote && $canViewQuotes ? route('admin.quotes.show', $quote) : null,
                    'total' => $quote ? Money::format($quote->total) : null,
                    'product' => $event->product_id ? ($products[(string) $event->product_id]['label'] ?? '已删除') : '—',
                    'country' => $event->country ? ($countries[$event->country] ?? $event->country) : '未知',
                    'device' => self::DEVICES[$event->device] ?? $event->device,
                ];
            })->all(),
            'keepsDetails' => $period->from->gte(Stats::today()->subDays(Stats::KEEP_DAYS)),
        ];
    }

    /**
     * Rows of the CSV export of a tab.
     *
     * @return array{name: string, header: list<string>, rows: list<list<string|int|float|null>>, numeric: list<int>}
     */
    public function csv(string $tab, StatsPeriod $period): array
    {
        $rows = [];
        $add = function (string $section, string $item, ...$values) use (&$rows): void {
            $rows[] = [$section, $item, ...$values];
        };

        switch ($tab) {
            case 'visitors':
                $data = $this->visitors($period);
                foreach ($data['sources'] as $row) {
                    $add('访问来源', $row['label'], $row['count'], $row['visitors']);
                }
                foreach ($data['referrers'] as $row) {
                    $add('来源网站', $row['source'].' · '.$row['name'], $row['count'], $row['visitors']);
                }
                foreach ($data['campaigns'] as $row) {
                    $add('推广活动 (utm_campaign)', $row['key'], $row['count'], $row['visitors']);
                }
                foreach ($data['countries'] as $row) {
                    $add('国家/地区', $row['label'], $row['count'], $row['visitors']);
                }
                foreach ($data['devices'] as $row) {
                    $add('设备', $row['label'], $row['count'], $row['visitors']);
                }
                foreach ($data['browsers'] as $row) {
                    $add('浏览器', $row['label'], $row['count'], $row['visitors']);
                }
                foreach ($data['pages'] as $row) {
                    $add('热门页面', $row['key'], $row['count'], $row['visitors']);
                }
                foreach ($data['entries'] as $row) {
                    $add('着陆页（访问的第一页）', $row['key'], $row['count'], $row['visitors']);
                }
                $header = ['类别', '项目', '次数（来源和着陆页为访问次数，其余为浏览量）', '访客（每天去重后相加）'];
                break;

            case 'products':
                $data = $this->products($period);
                foreach ($data['products'] as $row) {
                    $add('商品', $row['label'], $row['count'], $row['visitors'], $row['quote_open'], $row['quote_create'], $row['quote_pdf'], $row['quote_inquiry'], $row['inquiries']);
                }
                foreach ($data['categories'] as $row) {
                    $add('分类', $row['label'], $row['count'], $row['visitors']);
                }
                foreach ($data['terms'] as $row) {
                    $add('搜索词', $row['key'], $row['count'], $row['visitors']);
                }
                foreach ($data['zeroTerms'] as $row) {
                    $add('没有结果的搜索词', $row['key'], $row['count'], $row['visitors']);
                }
                $header = ['类别', '项目', '浏览 / 搜索次数', '访客（每天去重后相加）', '打开报价页', '生成报价单', '下载 PDF', '报价询盘', '商品询盘'];
                break;

            case 'content':
                $data = $this->content($period);
                foreach ($data['posts'] as $row) {
                    $add('文章', $row['label'], $row['count'], $row['visitors'], $row['lifetime'], $row['category'], $row['published_at']?->format('Y-m-d'));
                }
                foreach ($data['byCategory'] as $row) {
                    $add('博客分类', $row['label'], $row['count'], $row['visitors'], null, null, null);
                }
                foreach ($data['projects'] as $row) {
                    $add('工程案例', $row['label'], $row['count'], $row['visitors'], null, null, null);
                }
                foreach ($data['pages'] as $row) {
                    $add('页面', $row['label'], $row['count'], $row['visitors'], null, null, null);
                }
                $header = ['类别', '项目', '本期阅读', '访客（每天去重后相加）', '累计阅读', '分类', '发布日期'];
                break;

            case 'quotes':
                $data = $this->quotes($period);
                foreach ($data['steps'] as $row) {
                    $add('报价步骤', $row['label'], $row['count'], $row['visitors'], $row['rate'], null, null);
                }
                foreach ($data['cabinets'] as $row) {
                    $add('箱体', $row['label'], $row['quote_open'] ?? 0, $row['quote_calculate'] ?? 0, $row['quote_create'] ?? 0, $row['quote_pdf'] ?? 0, $row['quote_inquiry'] ?? 0);
                }
                foreach ($data['inquiryCountries'] as $row) {
                    $add('询盘国家/地区', $row['label'], $row['count'], null, null, null, null);
                }
                $header = ['类别', '项目', '次数 / 打开报价页', '人数 / 计算过报价（人）', '占打开报价页的比例 % / 生成报价单', '下载 PDF', '询盘'];
                break;

            case 'pdf':
                $data = $this->pdf($period);
                foreach ($data['products'] as $row) {
                    $add('按箱体', $row['label'], $row['count'], $row['visitors'], null, null);
                }
                foreach ($data['countries'] as $row) {
                    $add('按国家/地区', $row['label'], $row['count'], $row['visitors'], null, null);
                }
                foreach ($data['recent'] as $row) {
                    $add('最近下载', $row['at']->format('Y-m-d H:i'), null, null, $row['quote'], $row['product'].' · '.$row['country']);
                }
                $header = ['类别', '项目', '下载次数', '下载人数（每天去重后相加）', '报价单', '箱体 · 国家'];
                break;

            default:
                $tab = 'overview';
                $series = $this->report->series($period, ['traffic', 'visits', 'product_view', 'post_view', ...array_keys(self::QUOTE_STEPS)]);
                foreach ($period->buckets() as $bucket) {
                    $value = fn (string $metric, string $field = 'count') => $series[$metric][$bucket['key']][$field];
                    $rows[] = [
                        $bucket['from'], $bucket['to'], $value('traffic', 'visitors'), $value('visits'), $value('traffic'),
                        $value('product_view'), $value('post_view'), $value('quote_open', 'visitors'), $value('quote_calculate', 'visitors'),
                        $value('quote_create'), $value('quote_pdf'), $value('quote_inquiry'),
                    ];
                }
                $header = ['开始日期', '结束日期', '访客（每天去重后相加）', '访问次数', '浏览量', '商品浏览', '文章阅读', '打开报价页（人）', '计算过报价（人）', '生成报价单', '下载 PDF', '报价询盘'];
        }

        $numeric = [];

        foreach ($header as $index => $column) {
            if ($index >= 2) {
                $numeric[] = $index;
            }
        }

        return ['name' => $tab, 'header' => $header, 'rows' => $rows, 'numeric' => $tab === 'overview' ? array_keys($header) : $numeric];
    }

    /**
     * Visitors seen in the last few minutes, for the live list.
     *
     * @return list<array{path: string, country: string, device: string, source: string, seen: string}>
     */
    public function onlineRows(): array
    {
        $countries = config('countries');

        return $this->report->online()->map(fn ($visitor) => [
            'path' => (string) $visitor->path,
            'country' => $visitor->country ? ($countries[$visitor->country] ?? $visitor->country) : '未知',
            'device' => self::DEVICES[$visitor->device] ?? (string) $visitor->device,
            'source' => (self::SOURCES[$visitor->source] ?? $visitor->source).($visitor->source_name ? ' · '.$visitor->source_name : ''),
            'seen' => $visitor->last_seen_at->diffForHumans(),
        ])->all();
    }

    /**
     * Visits per traffic source, all five even when empty.
     *
     * @return list<array{key: string, label: string, count: int, visitors: int, share: float}>
     */
    private function sourceRows(StatsPeriod $period): array
    {
        $found = collect($this->report->top($period, 'visits', 'source', 10))->keyBy('key');
        $rows = [];

        foreach (self::SOURCES as $key => $label) {
            $rows[] = ['key' => $key, 'label' => $label, 'count' => $found[$key]['count'] ?? 0, 'visitors' => $found[$key]['visitors'] ?? 0];
        }

        return $this->withShare($rows, 'count');
    }

    /**
     * @return list<array{key: string, label: string, count: int, visitors: int, share: float}>
     */
    private function countryRows(StatsPeriod $period, int $limit): array
    {
        $countries = config('countries');

        return $this->withShare(array_map(
            fn (array $row) => $row + ['label' => $row['key'] === '' ? '未知' : ($countries[$row['key']] ?? $row['key'])],
            $this->sortByVisitors($this->report->top($period, 'traffic', 'country', 300), $limit),
        ), 'visitors', $this->report->total($period, 'traffic')['visitors']);
    }

    /**
     * @param  list<array{key: string, count: int, visitors: int}>  $rows
     * @return list<array{key: string, count: int, visitors: int, label: string, share: float}>
     */
    private function shareRows(array $rows, string $field, callable $label): array
    {
        return $this->withShare(array_map(fn (array $row) => $row + ['label' => $label($row['key'])], $this->sortByVisitors($rows, count($rows))), $field);
    }

    /**
     * @param  list<array{key: string, count: int, visitors: int}>  $rows
     * @return list<array{key: string, count: int, visitors: int}>
     */
    private function sortByVisitors(array $rows, int $limit): array
    {
        usort($rows, fn (array $a, array $b) => [$b['visitors'], $b['count'], $a['key']] <=> [$a['visitors'], $a['count'], $b['key']]);

        return array_slice($rows, 0, $limit);
    }

    /**
     * @template T of array
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    private function withShare(array $rows, string $field, ?int $total = null): array
    {
        $total ??= array_sum(array_column($rows, $field));

        return array_map(function (array $row) use ($field, $total) {
            $share = $total > 0 ? round($row[$field] / $total * 100, 1) : 0.0;

            return $row + ['share' => $share, 'hint' => $share.'%'];
        }, $rows);
    }

    /**
     * Rows whose key is what is shown (search terms, campaigns).
     *
     * @param  list<array{key: string, count: int, visitors: int}>  $rows
     * @return list<array{key: string, count: int, visitors: int, label: string}>
     */
    private function keyLabels(array $rows): array
    {
        return array_map(fn (array $row) => $row + ['label' => $row['key']], $rows);
    }

    /**
     * Top subjects (products, categories, posts...) with their names.
     *
     * @return list<array{key: string, count: int, visitors: int, label: string, url: ?string, deleted: bool}>
     */
    private function subjectRows(StatsPeriod $period, string $metric, string $type, int $limit): array
    {
        $rows = $this->report->top($period, $metric, 'subject', $limit);
        $labels = $this->labels($type, array_column($rows, 'key'));

        return array_map(fn (array $row) => $row + $labels[$row['key']], $rows);
    }

    /**
     * Display names of products, posts... by ID; deleted ones are marked.
     *
     * @param  list<string|int>  $ids
     * @return array<string, array{label: string, url: ?string, deleted: bool}>
     */
    private function labels(string $type, array $ids): array
    {
        $class = self::SUBJECT_MODELS[$type];
        $models = $class::query()->whereKey(array_filter(array_map('intval', $ids)))->get()->keyBy(fn (Model $model) => (string) $model->getKey());
        $labels = [];

        foreach ($ids as $id) {
            $id = (string) $id;
            $model = $models->get($id);
            $labels[$id] = $model === null
                ? ['label' => $id === '' ? '—' : '已删除（ID '.$id.'）', 'url' => null, 'deleted' => true]
                : ['label' => $this->name($model), 'url' => $this->editUrl($type, $model), 'deleted' => false];
        }

        return $labels;
    }

    private function name(Model $model): string
    {
        $zh = $model->getAttribute('name_zh') ?: $model->getAttribute('title_zh');
        $name = $model->getAttribute('name') ?: $model->getAttribute('title');

        return (string) ($zh ?: $name ?: '#'.$model->getKey());
    }

    private function editUrl(string $type, Model $model): ?string
    {
        return $this->admin?->can('update', $model) ? route(self::EDIT_ROUTES[$type], $model->getKey()) : null;
    }

    /**
     * Rows whose timestamp falls on the period's statistics days.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function between(Builder $query, string $column, StatsPeriod $period): Builder
    {
        return $query
            ->where($column, '>=', Stats::startOf($period->fromDay()))
            ->where($column, '<', Stats::startOf($period->to->addDay()->toDateString()));
    }
}
