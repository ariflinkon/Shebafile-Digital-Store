<?php

namespace App\Services\Invoices;

use App\Models\Order;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Invoice / receipt PDF for an order (mPDF: pure PHP, runs on shared hosting, shapes Bangla text).
 * Paid orders get an invoice marked PAID; unpaid ones a pro-forma invoice.
 */
class InvoiceService
{
    public function number(Order $order): string
    {
        return (string) setting('invoice.prefix', 'INV-').$order->number;
    }

    public function filename(Order $order): string
    {
        return 'ShebaFile-'.$this->number($order).'.pdf';
    }

    /** VAT inside the total when prices include VAT (Bangladesh: shown on the invoice, totals unchanged). */
    public function vat(Order $order): ?array
    {
        $rate = (float) setting('invoice.vat_rate', 0);
        if ($rate <= 0) {
            return null;
        }
        $paid = (float) $order->total;

        return ['rate' => $rate, 'amount' => round($paid - $paid / (1 + $rate / 100), 2)];
    }

    public function html(Order $order, ?string $locale = null): string
    {
        $order->loadMissing('items');
        $locale ??= $order->locale ?: config('app.locale');

        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return view('pdf.invoice', [
                'order' => $order,
                'number' => $this->number($order),
                'vat' => $this->vat($order),
                'seller' => [
                    'name' => setting('invoice.company_name') ?: t(setting('general.site_name')),
                    'address' => setting('invoice.address') ?: setting('general.address'),
                    'email' => setting('general.support_email'),
                    'phone' => setting('general.support_phone'),
                    'bin' => setting('invoice.bin'),
                ],
                'logo' => $this->logoPath(),
                'footer' => t(setting('invoice.footer')),
                'locale' => $locale,
            ])->render();
        } finally {
            app()->setLocale($previous);
        }
    }

    public function pdf(Order $order, ?string $locale = null): string
    {
        $mpdf = $this->mpdf();
        $mpdf->SetTitle($this->number($order));
        $mpdf->SetAuthor('ShebaFile');
        $mpdf->WriteHTML($this->html($order, $locale));

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    protected function mpdf(): Mpdf
    {
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];
        // Bangla text uses FreeSerif; only its regular face has Bengali glyphs, so bold/italic fall back to it.
        $fontData['freeserif'] = ['R' => 'FreeSerif.ttf', 'B' => 'FreeSerif.ttf', 'I' => 'FreeSerif.ttf', 'BI' => 'FreeSerif.ttf', 'useOTL' => 0xFF, 'useKashida' => 75];
        $tmp = storage_path('framework/cache/mpdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0775, true);
        }

        return new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 16,
            'tempDir' => $tmp,
            'fontDir' => $fontDirs,
            'fontdata' => $fontData,
            'default_font' => 'freesans',
            'autoScriptToLang' => true,   // Bangla runs get a Bengali-capable font with proper shaping
            'autoLangToFont' => true,
        ]);
    }

    protected function logoPath(): ?string
    {
        $logo = setting('invoice.logo') ?: setting('general.logo');
        if ($logo && Storage::disk('uploads')->exists($logo)) {
            return Storage::disk('uploads')->path($logo);
        }
        $fallback = public_path('brand/shebafile-logo.png');

        return is_file($fallback) ? $fallback : null;
    }
}
