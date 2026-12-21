<?php

namespace App\Services\Terminal;

use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;

class PosterService
{
    public function __construct(private QrService $qr) {}

    /** Affiche A4 prête à imprimer, au format PDF. */
    public function pdf(object $station): string
    {
        $company = DB::table('organizations')->where('id', $station->org_id)->value('name');
        $site = DB::table('sites')->where('id', $station->site_id)->value('name');
        $html = view('qr.poster', [
            'company' => $company,
            'site' => $site,
            'font' => $this->font($company.$site),
            'qr' => 'data:image/png;base64,'.base64_encode($this->qr->png($station, 1200)),
            'logo' => $this->logo($station->org_id),
            'dial' => 'data:image/svg+xml;base64,'.base64_encode($this->dial()),
        ])->render();
        $pdf = new Dompdf;
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }

    /** Logo et sa largeur en millimètres, pour tenir dans 55 x 34 mm sans déformation. */
    private function logo(string $org): ?array
    {
        $im = $this->qr->logo($org);
        if (! $im) {
            return null;
        }
        $width = min(55, 34 * imagesx($im) / imagesy($im));
        if (imagesx($im) > 800) {
            $im = imagescale($im, 800);
        }
        imagesavealpha($im, true);
        ob_start();
        imagepng($im);

        return ['src' => 'data:image/png;base64,'.base64_encode(ob_get_clean()), 'width' => round($width, 1)];
    }

    /** Helvetica ne couvre que l'alphabet latin ; DejaVu prend le relais pour les autres noms. */
    private function font(string $text): string
    {
        $latin = mb_convert_encoding(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252');

        return $latin === $text ? 'Helvetica' : 'DejaVu Sans';
    }

    /** Cadran de 60 traits autour du QR, repris de l'écran du terminal. */
    private function dial(): string
    {
        $ticks = '';
        for ($i = 0; $i < 60; $i++) {
            $angle = deg2rad($i * 6);
            $inner = $i % 5 ? 142 : 138;
            $ticks .= sprintf(
                '<line x1="%.2F" y1="%.2F" x2="%.2F" y2="%.2F" stroke="#000" stroke-width="%s"/>',
                150 + $inner * sin($angle), 150 - $inner * cos($angle),
                150 + 148 * sin($angle), 150 - 148 * cos($angle),
                $i % 5 ? '1' : '2.6',
            );
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300" viewBox="0 0 300 300">'.$ticks.'</svg>';
    }
}
