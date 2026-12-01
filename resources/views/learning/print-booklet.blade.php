<!doctype html>
<html lang="no">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @include('partials.favicon')
    <link href="{{ asset('css/custom/app.css') }}?v={{ filemtime(public_path('css/custom/app.css')) }}" rel="stylesheet">
    <style>@page { size: A4; margin: 0; }</style>
</head>
<body class="learning-booklet-print">
    @php($returnUrl = $prisonUrl(route('learning.driving-theory', [], false)))
    <div class="learning-booklet-actions no-print">
        <button type="button" onclick="window.print()">Skriv ut</button>
        <a href="{{ $returnUrl }}">Tilbake til teoriprøven</a>
    </div>
    <main aria-label="{{ $title }}">
        @for ($page = 1; $page <= $pages; $page++)
            <img class="learning-booklet-page" src="{{ asset('images/learning/'.$booklet.'/side-'.$page.'.svg') }}" alt="{{ $title }}, side {{ $page }} av {{ $pages }}">
        @endfor
    </main>
    @include('partials.print-redirect', ['fallbackUrl' => $returnUrl, 'fixedPrintReturnUrl' => $returnUrl, 'autoPrint' => true])
</body>
</html>
