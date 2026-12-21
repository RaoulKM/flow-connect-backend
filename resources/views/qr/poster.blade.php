{{-- Affiche A4 d'un QR statique. Rendu par Dompdf : positions en millimètres, pas de flex ni de grille. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="UTF-8">
<title>{{ $site }}</title>
<style>
    @page { margin: 0; size: A4 portrait; }
    body { margin: 0; font-family: {{ $font }}; color: #000; }
    div, img { position: absolute; }
    .company { left: 10mm; top: 15mm; width: 125mm; font-size: 16pt; font-weight: bold; }
    .logo { right: 10mm; top: 15mm; }
    .title { left: 9.2mm; top: 30mm; width: 190mm; font-size: 47pt; line-height: 0.98; font-weight: bold; letter-spacing: -1.6pt; }
    .site { left: 10mm; top: 70mm; width: 190mm; font-size: 16pt; }
    .dial { left: 30mm; top: 97mm; width: 150mm; height: 150mm; }
    .qr { left: 54mm; top: 121mm; width: 102mm; height: 102mm; }
    .step { top: 257mm; width: 58mm; border-top: 0.5mm solid #000; padding-top: 3mm; font-size: 12pt; line-height: 1.3; }
    .step b { font-size: 15pt; }
</style>
</head>
<body>
    <div class="company">{{ Str::limit($company, 60) }}</div>
    @if ($logo)
        <img class="logo" src="{{ $logo['src'] }}" style="width: {{ $logo['width'] }}mm" alt="">
    @endif
    <div class="title">{{ __('messages.poster.title')[0] }}<br>{{ __('messages.poster.title')[1] }}</div>
    <div class="site">{{ Str::limit($site, 70) }}</div>
    <img class="dial" src="{{ $dial }}" alt="">
    <img class="qr" src="{{ $qr }}" alt="">
    @foreach (__('messages.poster.steps') as $i => $step)
        <div class="step" style="left: {{ 10 + $i * 66 }}mm"><b>{{ $i + 1 }}</b><br>{{ $step }}</div>
    @endforeach
</body>
</html>
