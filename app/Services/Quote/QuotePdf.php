<?php

namespace App\Services\Quote;

use App\Models\Quote;
use App\Support\StoreSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a saved quotation as an A4 PDF (dompdf, no remote resources).
 */
class QuotePdf
{
    public function __construct(private StoreSettings $store) {}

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
            ->setOption(['enable_remote' => false, 'default_font' => 'DejaVu Serif Condensed']);

        $pdf->render();

        // Drawn on every page after layout: the "1/4" counter in the header and a
        // diagonal watermark. Opacity is set for each, so one does not fade the other.
        $dompdf = $pdf->getDomPDF();
        $watermark = $this->store->get('store_name') ?: (string) config('app.name');
        $dompdf->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use ($watermark): void {
            $bold = $metrics->getFont('DejaVu Serif Condensed', 'bold');

            $canvas->set_opacity(1);
            $canvas->text($canvas->get_width() - 50, 24, "{$page}/{$pages}", $bold, 9, [0, 0, 0.533]);

            $size = 26;
            $half = $metrics->getTextWidth($watermark, $bold, $size) / 2 * M_SQRT1_2;
            $canvas->set_opacity(0.12);
            $canvas->text($canvas->get_width() / 2 - $half, $canvas->get_height() / 2 + $half, $watermark, $bold, $size, [0, 0, 0], 0, 0, -45);
            $canvas->set_opacity(1);
        });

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
