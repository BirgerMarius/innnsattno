<!doctype html>
<html lang="nb">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $leagueName }} – kampoversikt | Innsatt.no</title>
    @include('partials.favicon')
    <style>
        /* Keeps a safe area for Chrome's optional header and footer. */
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { color: #111; font-family: Arial, sans-serif; font-size: 10pt; line-height: 1.2; margin: 0 auto; max-width: 186mm; }
        header { align-items: flex-end; border-bottom: 1.5px solid #111; display: flex; justify-content: space-between; margin-bottom: 3.5mm; padding-bottom: 2.5mm; }
        h1 { font-size: 17pt; margin: 0; }
        h2 { border-bottom: 1px solid #555; font-size: 12pt; margin: 0 0 1.5mm; padding-bottom: 1mm; }
        p { margin: 0; }
        .meta { font-size: 9pt; text-align: right; }
        .actions { margin: 10px auto; max-width: 186mm; }
        button { background: #176b36; border: 0; border-radius: 4px; color: #fff; cursor: pointer; font-weight: bold; padding: 8px 14px; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; }
        th, td { border-bottom: .5px solid #aaa; overflow-wrap: anywhere; padding: 1.15mm 1.5mm; text-align: left; }
        th { font-size: 8.5pt; text-transform: uppercase; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        .fixture-sections { display: grid; gap: 5mm; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .date { width: 29%; }
        .score { text-align: center; width: 12%; }
        .rank, .number { text-align: center; width: 9%; }
        .team { width: 55%; }
        .standing-table .rank { width: 6%; }
        .standing-table .number { width: 7%; }
        .standing-table .team { width: 50%; }
        .standing-table .placement { font-size: 7.5pt; line-height: 1.05; width: 23%; }
        .emblem { height: 4mm; margin-right: 1mm; object-fit: contain; vertical-align: middle; width: 4mm; }
        .empty, .warning { border: 1px solid #aaa; padding: 2.5mm; }
        .warning { margin-bottom: 3mm; }
        .football-tv-box { break-inside: avoid; border: 1px solid #777; margin: 0 0 3.5mm; padding: 2mm 2.5mm; page-break-inside: avoid; }
        .football-tv-box h2 { font-size: 10pt; margin-bottom: 0; }
        .football-tv-box__selection { font-size: 8pt; margin: .5mm 0 1mm; }
        .football-tv-box__match { border-top: .5px solid #aaa; padding: .5mm 0; }
        .football-tv-box__match span { display: block; font-size: 8.5pt; }
        .football-tv-box__status, .football-tv-box__note { font-size: 8.5pt; margin: 1mm 0 0; }
        .standings-section { margin-top: 3.5mm; }
        .football-standing-rules { font-size: 8.5pt; margin: 0 0 2mm; }
        .football-standing-rules__item { margin-right: 1.5mm; }
        .football-standing-rules__note { display: block; margin-top: .75mm; }
        h2 { break-after: avoid; page-break-after: avoid; }
        @media print {
            .no-print { display: none !important; }
            body { font-size: 9.5pt; max-width: 190mm; }
            header { margin-bottom: 3mm; padding-bottom: 2mm; }
            h1 { font-size: 16pt; }
            h2 { font-size: 11pt; margin-bottom: 1mm; padding-bottom: .75mm; }
            th, td { padding: .9mm 1.25mm; }
            .fixture-sections { gap: 4mm; }
            .standings-section { margin-top: 3mm; }

            /* Twenty-row league tables need a little more vertical room. */
            .competition-print--compact { font-size: 8.5pt; line-height: 1.1; }
            .competition-print--compact header { margin-bottom: 2mm; padding-bottom: 1.5mm; }
            .competition-print--compact h1 { font-size: 15pt; }
            .competition-print--compact h2 { font-size: 10pt; margin-bottom: .75mm; padding-bottom: .5mm; }
            .competition-print--compact th { font-size: 7.75pt; }
            .competition-print--compact th,
            .competition-print--compact td { padding: .6mm 1mm; }
            .competition-print--compact .fixture-sections { gap: 3mm; }
            .competition-print--compact .standings-section { margin-top: 2mm; }

            /* Keep source-provided placement text readable without taking room from teams and fixtures. */
            .competition-print--has-standing-rules .standing-table th,
            .competition-print--has-standing-rules .standing-table td { padding-bottom: .5mm; padding-top: .5mm; }
            .competition-print--has-standing-rules .standing-table .placement { font-size: 6.9pt; line-height: 1.02; padding-left: .8mm; padding-right: .8mm; }
            .competition-print--has-standing-rules .football-standing-rules { font-size: 7.75pt; line-height: 1.1; margin-bottom: 1.25mm; }
        }
    </style>
</head>
@php($hasStandingRules = collect($standings)->contains(fn (array $team) => !empty($team['rule']['name'])))
<body class="competition-print{{ in_array($leagueName, ['Premier League', 'La Liga'], true) ? ' competition-print--compact' : '' }}{{ $hasStandingRules ? ' competition-print--has-standing-rules' : '' }}">
    <div class="actions no-print"><button type="button" onclick="window.print()">Skriv ut</button></div>
    <header>
        <div><strong>Innsatt.no</strong><h1>{{ $leagueName }}@if($seasonName) {{ $seasonName }}@endif</h1></div>
        <div class="meta">
            Generert {{ $generatedAt->locale('nb')->translatedFormat('j. F Y \k\l. H.i') }}<br>
            Siste og neste 7 døgn
        </div>
    </header>

    @if($apiError)
        <p class="warning">Oppdaterte data kunne ikke lastes akkurat nå{{ $usingStaleData ? '. Viser sist lagrede data.' : '.' }}</p>
    @endif

    @isset($tvMatches)
        @include('football.partials.tv-matches-box', ['tvBoxContext' => 'competition-print'])
    @else
        @isset($tv3Plus)
            @php($tvMatches = $tv3Plus)
            @include('football.partials.tv-matches-box', ['tvBoxContext' => 'competition-print'])
        @endisset
    @endisset

@include('football.partials.live-matches', ['liveMatches' => $printLiveMatches ?? [], 'otherMatches' => $printOtherMatches ?? []])
    <div class="fixture-sections">
        <section>
            <h2>Resultater ({{ $resultsPeriod['start']->format('d.m.Y H.i') }}–{{ $resultsPeriod['end']->format('d.m.Y H.i') }})</h2>
            @if(count($printResults))
                <table><thead><tr><th class="date">Dato</th><th>Hjemmelag</th><th class="score">Resultat</th><th>Bortelag</th></tr></thead><tbody>
                @foreach($printResults as $match)
                    <tr><td>{{ $match['startsAt']->locale('nb')->translatedFormat('D j. M') }}</td><td>@if($match['homeEmblemUrl'])<img class="emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</td><td class="score">{{ $match['homeScore'] ?? '–' }}–{{ $match['awayScore'] ?? '–' }}</td><td>@if($match['awayEmblemUrl'])<img class="emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</td></tr>
                @endforeach
                </tbody></table>
            @else <p class="empty">Ingen ferdigspilte kamper de siste 7 døgnene.</p> @endif
        </section>

        <section>
            <h2>Kamper ({{ $fixturesPeriod['start']->format('d.m.Y H.i') }}–{{ $fixturesPeriod['end']->format('d.m.Y H.i') }})</h2>
            @if(count($printFixtures))
                <table><thead><tr><th class="date">Dato og tid</th><th>Hjemmelag</th><th>Bortelag</th></tr></thead><tbody>
                @foreach($printFixtures as $match)
                    <tr><td>{{ $match['startsAt']->locale('nb')->translatedFormat('D j. M \k\l. H.i') }}</td><td>@if($match['homeEmblemUrl'])<img class="emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</td><td>@if($match['awayEmblemUrl'])<img class="emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</td></tr>
                @endforeach
                </tbody></table>
            @else <p class="empty">Ingen kamper er satt opp de neste 7 døgnene.</p> @endif
        </section>
    </div>

    <section class="standings-section">
        <h2>Tabell</h2>
        @if($hasStandingRules)<p class="football-standing-rules">Gjelder tabellplass, ikke sikret utfall.</p>@endif
        @if(count($standings))
            <table class="standing-table"><thead><tr><th class="rank">Pl.</th><th class="team">Lag</th><th class="number">K</th><th class="number">MF</th><th class="number">P</th>@if($hasStandingRules)<th class="placement">Plassen gir</th>@endif</tr></thead><tbody>
            @foreach($standings as $row)
                <tr><td class="rank">{{ $row['rank'] ?? '–' }}</td><td>@if($row['emblemUrl'])<img class="emblem" src="{{ $row['emblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $row['teamName'] }}</td><td class="number">{{ $row['played'] ?? '–' }}</td><td class="number">{{ $row['goalDifference'] ?? '–' }}</td><td class="number"><strong>{{ $row['points'] ?? '–' }}</strong></td>@if($hasStandingRules)<td class="placement">{{ $row['rule']['name'] ?? '–' }}</td>@endif</tr>
            @endforeach
            </tbody></table>
        @else <p class="empty">Tabellen kunne ikke lastes akkurat nå.</p> @endif
    </section>

    @include('partials.print-redirect', ['fallbackUrl' => $returnUrl, 'autoPrint' => true])
</body>
</html>
