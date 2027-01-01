<?php

namespace App\Services\Pdf;

use App\Support\StoreSettings;
use Barryvdh\DomPDF\PDF;
use Dompdf\Canvas;
use Dompdf\FontMetrics;

/**
 * What the quotation and the proforma invoice draw on every page after layout: the "1/4" counter in the
 * header and a diagonal watermark with the store name. Opacity is set for each, so one does not fade the other.
 */
class PdfDecorations
{
    /**
     * The only font family of the PDFs (dompdf ships it; it covers English and the symbols in LED specs).
     */
    public const FONT = 'DejaVu Serif Condensed';

    public function __construct(private StoreSettings $store) {}

    /**
     * Call after render(): the page count is known only then.
     */
    public function apply(PDF $pdf): void
    {
        $watermark = $this->store->get('store_name') ?: (string) config('app.name');

        $pdf->getDomPDF()->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use ($watermark): void {
            $bold = $metrics->getFont(self::FONT, 'bold');

            $canvas->set_opacity(1);
            $canvas->text($canvas->get_width() - 50, 24, "{$page}/{$pages}", $bold, 9, [0, 0, 0.533]);

            $size = 26;
            $half = $metrics->getTextWidth($watermark, $bold, $size) / 2 * M_SQRT1_2;
            $canvas->set_opacity(0.12);
            $canvas->text($canvas->get_width() / 2 - $half, $canvas->get_height() / 2 + $half, $watermark, $bold, $size, [0, 0, 0], 0, 0, -45);
            $canvas->set_opacity(1);
        });
    }
}
