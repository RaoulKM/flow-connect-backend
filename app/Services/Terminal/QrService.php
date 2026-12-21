<?php

namespace App\Services\Terminal;

use App\Services\Company\BillingService;
use App\Support\Api;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Logo\Logo;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class QrService
{
    public function payload(object $s): string
    {
        if ($s->mode === 'DYNAMIC') {
            app(BillingService::class)->entitled($s->org_id, 'dynamic');
        }
        $epoch = $s->mode === 'DYNAMIC' ? intdiv(time(), 30) : 0;

        return 'FCQR.'.$s->id.'.'.$epoch.'.'.hash_hmac('sha256', $s->id.'.'.$epoch, Crypt::decryptString($s->secret_seed));
    }

    public function verify(string $payload): object
    {
        $parts = explode('.', $payload);
        if (count($parts) !== 4 || $parts[0] !== 'FCQR' || ! Str::isUuid($parts[1])) {
            Api::fail('qr_invalid');
        }
        $s = DB::table('qr_stations')->where('id', $parts[1])->where('status', 'ACTIVE')->first();
        if (! $s || ! hash_equals($this->payload($s), $payload)) {
            Api::fail('qr_invalid');
        }

        return $s;
    }

    /** Logo de l'entreprise, sans les marges vides du fichier : elles le rendraient illisible en petit. */
    public function logo(string $org): ?\GdImage
    {
        $path = DB::table('organizations')->where('id', $org)->value('logo_path');
        $bytes = $path ? Storage::disk('local')->get($path) : null;
        $im = $bytes ? imagecreatefromstring($bytes) : false;
        if (! $im) {
            return null;
        }
        imagepalettetotruecolor($im);

        return imagecropauto($im, IMG_CROP_THRESHOLD, 0.05, imagecolorat($im, 0, 0)) ?: $im;
    }

    public function png(object $s, int $size = 600): string
    {
        $qr = QrCode::create($this->payload($s))->setSize($size)->setMargin(intdiv($size, 24))->setErrorCorrectionLevel(ErrorCorrectionLevel::High);
        $logo = null;
        $im = $this->logo($s->org_id);
        if ($im) {
            $canvas = imagecreatetruecolor(320, 320);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $clear = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
            imagefill($canvas, 0, 0, $clear);
            imagealphablending($canvas, true);
            imagefilledellipse($canvas, 160, 160, 316, 316, imagecolorallocate($canvas, 255, 255, 255));
            $scale = min(220 / imagesx($im), 220 / imagesy($im));
            $w = (int) (imagesx($im) * $scale);
            $h = (int) (imagesy($im) * $scale);
            imagecopyresampled($canvas, $im, intdiv(320 - $w, 2), intdiv(320 - $h, 2), 0, 0, $w, $h, imagesx($im), imagesy($im));
            ob_start();
            imagepng($canvas);
            $logoBytes = ob_get_clean();
            $logo = Logo::create('data:image/png;base64,'.base64_encode($logoBytes))->setResizeToWidth(intdiv($size, 4));
        }

        return (new PngWriter)->write($qr, $logo)->getString();
    }
}
