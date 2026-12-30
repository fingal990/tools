<?php

namespace App\Http\Middleware;

use App\Models\Quote;
use App\Support\Stats\StatsRecorder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * 工作台 → 访问统计: counts storefront page views and writes the actions controllers queued
 * with StatsRecorder::record(). Runs after the response has been sent, so a slow or broken
 * statistics database never delays or breaks a page.
 */
class RecordVisit
{
    /**
     * Storefront routes that are not pages people look at.
     */
    private const IGNORED_ROUTES = ['sitemap', 'robots', 'webhooks.*', 'payments.*', 'stats.ping'];

    /**
     * Route name → event type and the route parameter it is about.
     *
     * @var array<string, array{0: string, 1: ?string, 2: ?string}>
     */
    private const ROUTE_TYPES = [
        'products.show' => ['product_view', 'product', 'product'],
        'categories.show' => ['category_view', 'category', 'category'],
        'blog.show' => ['post_view', 'post', 'post'],
        'projects.show' => ['project_view', 'project', 'case'],
        'pages.show' => ['page_view', 'page', 'page'],
        'quote.create' => ['quote_open', null, null],
        'quotes.show' => ['page_view', 'quote', 'quote'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            app(StatsRecorder::class)->flush($request, $this->pageView($request, $response));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The page view of this request, or null when it is not a storefront page.
     *
     * @return array{type: string, subject_type?: ?string, subject_id?: ?int, product_id?: ?int, term?: ?string, results?: ?int}|null
     */
    private function pageView(Request $request, Response $response): ?array
    {
        $adminPath = trim((string) config('shop.admin_path', 'admin'), '/');
        $route = $request->route();
        $name = $route?->getName();

        if (! $request->isMethod('GET')
            || $request->ajax()
            || $request->expectsJson()
            || ! $response->isSuccessful()
            || ! str_starts_with(Str::lower((string) $response->headers->get('Content-Type')), 'text/html')
            || $request->is($adminPath, "{$adminPath}/*", 'up')
            || $route === null
            || ($name !== null && Str::is(['admin.*', ...self::IGNORED_ROUTES], $name))) {
            return null;
        }

        if ($name === 'search') {
            $term = trim((string) preg_replace('/\s+/u', ' ', mb_scrub((string) $request->query('q', ''), 'UTF-8')));

            // Later result pages of the same search are ordinary page views.
            if ($term !== '' && (int) $request->query('page', 1) <= 1) {
                $results = $request->attributes->get('stats.results');

                return ['type' => 'search', 'term' => Str::lower($term), 'results' => is_numeric($results) ? (int) $results : null];
            }

            return ['type' => 'page_view'];
        }

        [$type, $subjectType, $parameter] = self::ROUTE_TYPES[$name] ?? ['page_view', null, null];
        $subject = $parameter !== null ? $route->parameter($parameter) : null;
        $subjectId = $this->key($subject);
        $productId = match (true) {
            $subjectType === 'product' => $subjectId,
            $subject instanceof Quote => $subject->product_id,
            // e.g. the cabinet preselected on the quote calculator
            default => $request->attributes->get('stats.product_id'),
        };

        return [
            'type' => $type,
            'subject_type' => $subjectId !== null ? $subjectType : null,
            'subject_id' => $subjectId,
            'product_id' => is_numeric($productId) ? (int) $productId : null,
        ];
    }

    private function key(mixed $value): ?int
    {
        if ($value instanceof Model) {
            $value = $value->getKey();
        }

        return is_numeric($value) ? (int) $value : null;
    }
}
