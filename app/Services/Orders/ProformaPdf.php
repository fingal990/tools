<?php

namespace App\Services\Orders;

use App\Models\Address;
use App\Models\Order;
use App\Services\Pdf\PdfDecorations;
use App\Support\StoreSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Number;
use Illuminate\Support\Traits\Localizable;
use Symfony\Component\HttpFoundation\Response;

/**
 * The proforma invoice (形式发票, PI) of an order as an English A4 PDF, laid out like the quotation PDF
 * (same header, page counter and watermark). Number PI-{order number}; dated the day it is generated,
 * valid for the quotation validity days. Works for staff-created and checkout orders.
 */
class ProformaPdf
{
    use Localizable;

    public function __construct(private StoreSettings $store, private PdfDecorations $decorations) {}

    public function number(Order $order): string
    {
        return 'PI-'.$order->number;
    }

    public function filename(Order $order): string
    {
        return $this->number($order).'.pdf';
    }

    public function html(Order $order): string
    {
        $order->loadMissing(['items', 'user']);
        $days = (int) $this->store->get('quote_validity_days');

        // Admin requests run in Chinese; the PI is always English.
        return $this->withLocale('en', fn () => view('pdf.proforma', [
            'order' => $order,
            'store' => $this->store,
            'number' => $this->number($order),
            'issuedAt' => now(),
            'validUntil' => $days > 0 ? now()->addDays($days) : null,
            'depositPercent' => $this->depositPercent($order),
            'paymentTerm' => $order->payment_terms ?: $this->store->get('quote_payment_term'),
        ])->render());
    }

    public function output(Order $order): string
    {
        $pdf = Pdf::loadHTML($this->html($order))
            ->setPaper('a4')
            ->setOption(['enable_remote' => false, 'default_font' => PdfDecorations::FONT]);

        $pdf->render();
        $this->decorations->apply($pdf);

        return $pdf->output();
    }

    public function response(Order $order): Response
    {
        return response($this->output($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($order).'"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * The PDF as a mail attachment (CustomerReply::$file), rendered when the mail is built.
     */
    public function attachment(Order $order): Attachment
    {
        return Attachment::fromData(fn () => $this->output($order), $this->filename($order))->withMime('application/pdf');
    }

    /**
     * English subject and body prefilled in 「发给客户」 (the staff member can edit both). The mail adds the signature.
     *
     * @return array{subject: string, body: string}
     */
    public function coverMail(Order $order): array
    {
        $number = $this->number($order);
        $money = fn (int $cents) => Number::currency($cents / 100, in: $order->currency, locale: 'en');
        $name = $order->user?->name ?: (new Address($order->shipping_address ?? []))->fullName();

        $due = match (true) {
            $order->depositDue() > 0 => "Please pay the deposit of {$money($order->depositDue())} to start production. The balance of {$money($order->total - $order->deposit_amount)} is due before shipment.",
            $order->balanceDue() > 0 => "The amount due is {$money($order->balanceDue())}.",
            default => 'This order is fully paid; the invoice is for your records.',
        };
        $bank = $order->balanceDue() > 0 ? "\nOur bank details are on the invoice. Please write order #{$order->number} in the transfer reference." : '';

        return [
            'subject' => "Proforma invoice {$number} from ".($this->store->get('store_name') ?: config('app.name')),
            'body' => 'Dear '.($name ?: 'customer').",\n\nThank you for your order #{$order->number}. Please find attached our proforma invoice {$number}.\n\n{$due}{$bank}\n\nIf anything needs to change, just reply to this email.\n\nBest regards,",
        ];
    }

    /**
     * "30" for a 30% deposit, "33.3" when it is not a whole percent; null without a deposit.
     */
    private function depositPercent(Order $order): ?string
    {
        if (! $order->hasDeposit()) {
            return null;
        }

        return rtrim(rtrim(number_format($order->deposit_amount / $order->total * 100, 1, '.', ''), '0'), '.');
    }
}
