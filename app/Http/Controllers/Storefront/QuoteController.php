<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuoteCalculationRequest;
use App\Http\Requests\QuoteInquiryRequest;
use App\Mail\QuoteInquiryReceived;
use App\Models\Product;
use App\Models\Quote;
use App\Services\CartService;
use App\Services\Quote\QuoteCalculator;
use App\Services\Quote\QuotePdf;
use App\Services\Sales\LeadAssigner;
use App\Support\Notifications;
use App\Support\Stats\StatsRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Online quote calculator: pick a cabinet, enter the screen size, get a priced bill of materials.
 */
class QuoteController extends Controller
{
    public function create(Request $request): View
    {
        $cabinets = $this->cabinets();
        $selected = $cabinets->firstWhere('slug', (string) $request->query('product')) ?? $cabinets->first();
        // 工作台 → 访问统计：打开报价页时选中的箱体
        $request->attributes->set('stats.product_id', $selected?->id);

        return view('storefront.quote.create', [
            'cabinets' => $cabinets,
            'selected' => $selected,
        ]);
    }

    /**
     * Live preview while the customer types. Returns the rendered result table.
     */
    public function calculate(QuoteCalculationRequest $request, QuoteCalculator $calculator, StatsRecorder $stats): JsonResponse
    {
        $screen = $request->calculate($calculator);

        // 每位访客每天只算一次「算过报价」，改尺寸重新计算不重复计数
        $stats->record($request, 'quote_calculate', ['product_id' => $request->cabinet()->id], once: true);

        return response()->json([
            'html' => view('storefront.quote.partials.result', ['screen' => $screen, 'preview' => true])->render(),
            'total' => $screen->total,
        ]);
    }

    /**
     * Saves the quotation and opens its private page.
     */
    public function store(QuoteCalculationRequest $request, QuoteCalculator $calculator, StatsRecorder $stats): RedirectResponse
    {
        $quote = Quote::fromScreenQuote($request->calculate($calculator), $request->user('web'), $request->ip(), $request->userAgent());

        $stats->record($request, 'quote_create', ['subject_type' => 'quote', 'subject_id' => $quote->id, 'product_id' => $quote->product_id]);

        return redirect()->route('quotes.show', $quote)->with('status', 'Your quotation is ready. Bookmark this page or download the PDF.');
    }

    public function show(Quote $quote): View
    {
        return view('storefront.quote.show', [
            'quote' => $quote,
            'screen' => $quote->screen(),
            'product' => $quote->product,
        ]);
    }

    public function pdf(Request $request, Quote $quote, QuotePdf $pdf, StatsRecorder $stats): Response
    {
        $response = $pdf->response($quote);

        $stats->record($request, 'quote_pdf', ['subject_type' => 'quote', 'subject_id' => $quote->id, 'product_id' => $quote->product_id]);

        return $response;
    }

    /**
     * Puts the cabinets and every charged accessory in the cart at today's prices.
     */
    public function addToCart(Request $request, Quote $quote, CartService $cart, StatsRecorder $stats): RedirectResponse
    {
        $lines = $quote->screen()->cartLines();
        $products = Product::query()->whereKey(array_column($lines, 'product_id'))->get()->keyBy('id');
        $added = 0;
        $problems = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);

            try {
                if (! $product) {
                    throw ValidationException::withMessages(['quantity' => 'This product is no longer available.']);
                }

                $cart->add($product, null, $line['quantity']);
                $added++;
            } catch (ValidationException $e) {
                $problems[] = ($product->name ?? 'A product').': '.collect($e->errors())->flatten()->first();
            }
        }

        if ($added === 0) {
            return back()->withErrors(['cart' => $problems[0] ?? 'Nothing from this quotation can be added to the cart.']);
        }

        $stats->record($request, 'quote_cart', ['subject_type' => 'quote', 'subject_id' => $quote->id, 'product_id' => $quote->product_id]);

        $redirect = redirect()->route('cart.index')
            ->with('status', 'Added the quotation to your cart. The cart shows today’s prices.');

        return $problems === [] ? $redirect : $redirect->withErrors(['cart' => implode(' ', $problems)]);
    }

    /**
     * The customer sends the quotation with their contact details to the sales team.
     * 第一次提交、还没有负责人时，在接收新线索的员工之间轮流分配（LeadAssigner）；再次提交不重新分配，也不占次序。
     */
    public function inquiry(QuoteInquiryRequest $request, Quote $quote, StatsRecorder $stats, LeadAssigner $assigner): RedirectResponse
    {
        $back = redirect()->to(route('quotes.show', $quote).'#quote-inquiry')
            ->with('inquiry_sent', __('Thank you! Our sales team has received your quotation and will contact you soon.'));

        // 机器人看到的结果和真人一样，但不保存、不分配也不发信
        if ($request->looksAutomated()) {
            return $back;
        }

        $data = $request->validated();
        $first = ! $quote->isSubmitted();

        DB::transaction(function () use ($quote, $data, $request, $first, $assigner): void {
            $quote->update([
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'company' => filled($data['company'] ?? null) ? trim($data['company']) : null,
                'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
                'country' => $data['country'] ?? null,
                'message' => filled($data['message'] ?? null) ? trim($data['message']) : null,
                'user_id' => $quote->user_id ?? $request->user('web')?->id,
                'submitted_at' => $quote->submitted_at ?? now(),
                // 已在跟进中的报价单再次提交时保持原状态
                'status' => in_array($quote->status, [QuoteStatus::Generated, QuoteStatus::Closed], true) ? QuoteStatus::Submitted : $quote->status,
            ]);

            if ($first && $quote->assigned_admin_id === null) {
                $assigner->assign($quote);
            }
        });

        foreach (Notifications::leadRecipients() as $to) {
            Mail::to($to)->queue(new QuoteInquiryReceived($quote));
        }

        $stats->record($request, 'quote_inquiry', ['subject_type' => 'quote', 'subject_id' => $quote->id, 'product_id' => $quote->product_id]);

        return $back;
    }

    /**
     * Active products with a pixel pitch and cabinet size.
     *
     * @return Collection<int, Product>
     */
    private function cabinets(): Collection
    {
        return Product::query()
            ->active()
            ->whereHas('spec', fn (Builder $q) => $q->where('pixel_pitch', '>', 0)->where('cabinet_width', '>', 0)->where('cabinet_height', '>', 0))
            ->with('spec')
            ->orderBy('name')
            ->get();
    }
}
