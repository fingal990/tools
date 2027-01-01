<?php

namespace App\Services\Quote;

use App\Models\Quote;
use App\Services\Pdf\PdfDecorations;
use App\Support\StoreSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a saved quotation as an A4 PDF (dompdf, no remote resources).
 */
class QuotePdf
{
    public function __construct(private StoreSettings $store, private PdfDecorations $decorations) {}

    public function html(Quote $quote): string
    {
        return view('pdf.quote', [
            'quote' => $quote,
            'screen' => $quote->screen(),
            'store' => $this->store,
        ])->render();
    }

    public function output(Quote $quote): string
    {
        $pdf = Pdf::loadHTML($this->html($quote))
            ->setPaper('a4')
            ->setOption(['enable_remote' => false, 'default_font' => PdfDecorations::FONT]);

        $pdf->render();
        $this->decorations->apply($pdf);

        return $pdf->output();
    }

    public function filename(Quote $quote): string
    {
        return 'quotation-'.$quote->number.'.pdf';
    }

    /**
     * @param  bool  $inline  open in the browser instead of downloading
     */
    public function response(Quote $quote, bool $inline = false): Response
    {
        return response($this->output($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$this->filename($quote).'"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
