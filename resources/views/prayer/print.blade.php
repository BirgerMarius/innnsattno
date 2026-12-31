<!DOCTYPE html>
<html lang="no">
<head>
    <meta charset="UTF-8">
    <title>Bønnetider - {{ $prison['name'] }}</title>
    @include('partials.favicon')

    <style>
    @page {
    size: A4 portrait;
    margin: 8mm;
}

body {
    font-family: Arial, sans-serif;
    font-size: 11px;
    margin: 0;
}

h1 {
    margin: 0;
    font-size: 22px;
    text-align: center;
}

h2 {
    margin: 8px 0 12px 0;
    font-size: 16px;
    text-align: center;
    font-weight: normal;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th,
td {
    border: 1px solid #000;
    padding: 3px 5px;
    text-align: center;
    line-height: 1.2;
}

th {
    background: #eeeeee;
}

.footer {
    margin-top: 8px;
    text-align: center;
    font-size: 9px;
    color: #666;
}

.prayer-sheet + .prayer-sheet {
    break-before: page;
}
    </style>
</head>
<body>

@if (! $statuses || $missing)
    <h1>Bønnetider – {{ $prison['name'] }}</h1>
    @if (! $statuses)
        <p>Velg minst én måned for utskrift.</p>
    @else
        <h2>Disse månedene kan ikke skrives ut</h2>
        @foreach ($missing as $month => $status)
            <h3>{{ $monthNames[$month] }} {{ $year }}</h3>
            @include('prayer.status')
        @endforeach
        @if ($retryUrl)
            <p><a href="{{ $retryUrl }}">Skriv ut bare tilgjengelige måneder ({{ count($statuses) - count($missing) }})</a></p>
        @endif
    @endif
    <a href="{{ $returnUrl }}">Tilbake til bønnetidene</a>
@else
    @foreach ($statuses as $month => $status)
        <section class="prayer-sheet">
            <div style="text-align:center; margin-bottom:8px;">
                <img src="{{ asset('img/innsatt-logo-v2.png') }}" alt="Innsatt.no" style="height:60px;">
            </div>
            <h2>
                Bønnetider – {{ $prison['name'] }}<br>
                {{ $monthNames[$month] }} {{ $year }}
            </h2>
            @include('prayer.status')
            @include('prayer.table', ['days' => $status['days']])
            <div class="footer">
                innsatt.no{{ $prayerUrl($year, $month) }}
            </div>
        </section>
    @endforeach

    @include('partials.print-redirect', ['fixedPrintReturnUrl' => $returnUrl, 'autoPrint' => true])
@endif
</body>
</html>
