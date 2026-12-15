@extends('layouts.app')

@section('title', 'Premier League '.($seasonName ?? 'Sesong-ID: '.$seasonId).' | INNSATT.NO')

@push('styles')
<style>
    .pl-page {
        background: #f6f7f9;
        min-height: 100vh;
    }

    .pl-hero,
    .pl-section {
        background: #fff;
        border: 1px solid #dde2e8;
        border-radius: 6px;
    }

    .pl-muted {
        color: #667085;
    }

    .pl-title-row {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
    }

    .pl-table th {
        background: #eef2f6;
        color: #2d3748;
        font-size: .82rem;
        white-space: nowrap;
    }

    .pl-table td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .pl-team {
        align-items: center;
        display: flex;
        gap: .5rem;
        min-width: 170px;
        white-space: normal;
    }

    .pl-team-link { color: inherit; text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 2px; }
    .pl-team-link:hover, .pl-team-link:focus { color: #0056b3; }
    .pl-team-help { background: #eef6ff; border-left: 4px solid #173f72; color: #334155; margin-bottom: 1rem; padding: .75rem 1rem; }

    .pl-emblem {
        height: 24px;
        object-fit: contain;
        width: 24px;
    }

    .pl-match {
        border-top: 1px solid #e6eaf0;
        padding: .65rem 0;
    }

    .pl-match:first-child {
        border-top: 0;
    }

    .pl-match-teams {
        display: grid;
        gap: .35rem;
    }

    .pl-match-team { align-items: center; display: inline-flex; gap: .4rem; width: fit-content; }
    .pl-match-emblem { flex: 0 0 auto; height: 18px; object-fit: contain; width: 18px; }

    .pl-score {
        font-weight: 700;
        min-width: 3.75rem;
        text-align: right;
    }

    .pl-status {
        color: #667085;
        font-size: .875rem;
    }

    .pl-match-row {
        display: flex;
        justify-content: space-between;
    }

    .pl-match-row > * + * {
        margin-left: 1rem;
    }

    .pl-empty {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 6px;
        color: #536173;
        margin-bottom: 0;
        padding: 1rem;
    }

    .pl-tv3-plus-list {
        margin: 0;
        padding: 0;
    }

    .pl-tv3-plus-match {
        align-items: baseline;
        border-top: 1px solid #e6eaf0;
        display: flex;
        gap: 1rem;
        justify-content: space-between;
        padding: .7rem 0;
    }

    .pl-tv3-plus-match:first-child { border-top: 0; padding-top: 0; }
    .pl-tv3-plus-match:last-child { padding-bottom: 0; }
    .pl-tv3-plus-match strong { color: #1d2731; }
    .pl-tv3-plus-meta { color: #667085; font-size: .9rem; text-align: right; }
    .pl-tv3-plus-note { color: #667085; font-size: .9rem; margin: .75rem 0 0; }

    @media (max-width: 575.98px) {
        .pl-hero,
        .pl-section {
            border-left: 0;
            border-right: 0;
            border-radius: 0;
        }

        .pl-tv3-plus-match { align-items: flex-start; flex-direction: column; gap: .2rem; }
        .pl-tv3-plus-meta { text-align: left; }
    }
</style>
@endpush

@section('content')
<div class="pl-page">
    <div class="container py-4 py-md-5">
        @include('partials.header')

        <section class="pl-hero p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap align-items-start justify-content-between">
                <div>
                    <div class="pl-title-row mb-2">
                        <h1 class="h2 mb-0">Premier League {{ $seasonName ?? 'Sesong-ID: '.$seasonId }}</h1>
                    </div>
                    <p class="lead mb-2">
                        Kampoversikt, siste resultater og tabell hentet fra VG/Schibsted sitt sports-API.
                    </p>
                    @if($lastUpdated)
                        <p class="pl-muted mb-0">Sist oppdatert: {{ $lastUpdated->format('d.m.Y H:i') }}</p>
                    @endif
                </div>
                <a href="/{{ $prison }}/premier-league/utskrift?visning={{ request('visning') === 'repriser' ? 'repriser' : 'direkte' }}" class="btn btn-success mt-2 mt-md-0">
                    <i class="far fa-print" aria-hidden="true"></i> Skriv ut ukeoversikt
                </a>
            </div>

            @if(!$apiConfigured)
                <p class="pl-empty mt-3">
                    Premier League-sesongen er ikke koblet til en sikker Schibsted-sesong-ID ennå. Siden er klar til å vise data når riktig ID er satt.
                </p>
            @elseif($apiError && !$usingStaleData)
                <p class="pl-empty mt-3">
                    Vi klarer ikke hente oppdaterte Premier League-data akkurat nå. Prøv igjen senere.
                </p>
            @elseif($apiError && $usingStaleData)
                <p class="pl-empty mt-3">
                    Nye data kunne ikke hentes akkurat nå. Viser sist lagrede data.
                </p>
            @endif
        </section>

        <section class="pl-section p-3 p-md-4 mb-3" aria-labelledby="pl-tv3-plus-heading">
            <h2 id="pl-tv3-plus-heading" class="h4 mb-3">Premier League på TV</h2>
            <nav class="football-broadcast-choices" aria-label="Velg visning"><a class="{{ request('visning') !== 'repriser' ? 'active' : '' }}" href="?visning=direkte" @if(request('visning') !== 'repriser') aria-current="page" @endif>Direkte og uavklarte</a><a class="{{ request('visning') === 'repriser' ? 'active' : '' }}" href="?visning=repriser" @if(request('visning') === 'repriser') aria-current="page" @endif>Inkluder repriser</a></nav>
            <p class="pl-tv3-plus-note mt-n2 mb-3">Kanalutvalg: {{ $tv3Plus['channelSelection'] }}</p>
            @if(count($tv3Plus['matches']))
                <div class="pl-tv3-plus-list">
                    @foreach($tv3Plus['matches'] as $match)
                        <article class="pl-tv3-plus-match">
                            <strong>{{ $match['name'] }}</strong>
                            <span class="pl-tv3-plus-meta">{{ $match['startsAt']->locale('nb')->translatedFormat('D j. F') }} · Sendestart {{ $match['startsAt']->format('H.i') }} · {{ $match['channel'] }} · {{ $match['broadcastType'] }}</span>
                        </article>
                    @endforeach
                </div>
            @elseif($tv3Plus['missingMatchNames'])
                <p class="pl-empty">Direktesendt Premier League er oppført, men kampnavn mangler.</p>
            @elseif($tv3Plus['hasSourceFailure'])
                <p class="pl-empty">Lokale TV-data mangler for deler av perioden. Listen kan være ufullstendig.</p>
            @elseif($tv3Plus['unpublishedDates'])
                <p class="pl-empty">TV-programmet er foreløpig ikke publisert for deler av perioden.</p>
            @else
                <p class="pl-empty">Ingen Premier League-kamp er oppført på fengselets kanaler fram til og med {{ $tv3Plus['periodEnd']->locale('nb')->translatedFormat('D j. F') }}.</p>
            @endif
            @foreach($tv3Plus['unresolved'] ?? [] as $broadcast)
                <article class="pl-tv3-plus-match"><div><strong>Kamp ikke bekreftet</strong>
                    @include('football.partials.unresolved-candidates', ['candidates' => $broadcast['candidates'] ?? [], 'channel' => $broadcast['channel']])
                </div><span class="pl-tv3-plus-meta">{{ $broadcast['startsAt']->locale('nb')->translatedFormat('D j. F') }} · Sendestart {{ $broadcast['startsAt']->format('H.i') }} · {{ $broadcast['channel'] }} · Direkte</span></article>
            @endforeach
            @if($tv3Plus['hasSourceFailure'] && (count($tv3Plus['matches']) || $tv3Plus['missingMatchNames']))
                <p class="pl-tv3-plus-note">TV-oversikten kan være ufullstendig{{ $tv3Plus['usingStaleData'] ? '; sist lagrede data vises der det finnes.' : '.' }}</p>
            @elseif($tv3Plus['usingStaleData'])
                <p class="pl-tv3-plus-note">Viser sist lagrede TV-data. Oppdateringen kan være forsinket.</p>
            @endif
            @if($tv3Plus['unpublishedDates'])<p class="pl-tv3-plus-note">TV-programmet er foreløpig ikke publisert for {{ count($tv3Plus['unpublishedDates']) }} {{ count($tv3Plus['unpublishedDates']) === 1 ? 'dato' : 'datoer' }}.</p>@endif
        </section>

        <section class="pl-section p-3 p-md-4 mb-3">
            <h2 class="h4 mb-3">Tabell</h2>
            <p class="pl-team-help mb-3"><strong>Se alle kampene til et lag:</strong> Trykk på lagnavnet for å se hele sesongens kamper, resultater og kommende oppgjør. Kampoversikten kan også skrives ut på én A4-side.</p>
            @php($hasStandingRules = collect($standings)->contains(fn (array $team) => !empty($team['rule']['name'])))
            @include('football.partials.standing-rules-legend')

            @if(count($standings) > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-bordered pl-table mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Lag</th>
                                <th class="text-center">S</th>
                                <th class="text-center">V</th>
                                <th class="text-center">U</th>
                                <th class="text-center">T</th>
                                <th class="text-center">Målf.</th>
                                <th class="text-center">P</th>
                                @if($hasStandingRules)<th>Plassen gir</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($standings as $team)
                                <tr>
                                    <td>{{ $team['rank'] ?? '-' }}</td>
                                    <td>
                                        <span class="pl-team">
                                            @if(!empty($team['emblemUrl']))
                                                <img class="pl-emblem" src="{{ $team['emblemUrl'] }}" alt="" onerror="this.remove()">
                                            @endif
                                            <a class="pl-team-link" href="/{{ $prison }}/premier-league/lag/{{ $team['teamId'] }}">{{ $team['teamName'] }}</a>
                                        </span>
                                    </td>
                                    <td class="text-center">{{ $team['played'] ?? '-' }}</td>
                                    <td class="text-center">{{ $team['wins'] ?? '-' }}</td>
                                    <td class="text-center">{{ $team['draws'] ?? '-' }}</td>
                                    <td class="text-center">{{ $team['losses'] ?? '-' }}</td>
                                    <td class="text-center">{{ $team['goalDifference'] ?? '-' }}</td>
                                    <td class="text-center font-weight-bold">{{ $team['points'] ?? '-' }}</td>
                                    @if($hasStandingRules)<td>{{ $team['rule']['name'] ?? '–' }}</td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="pl-empty">Tabellen er ikke publisert i datagrunnlaget ennå.</p>
            @endif
        </section>

@include('football.partials.live-matches')
        <div class="row">
            <div class="col-lg-6 mb-3">
                <section class="pl-section p-3 p-md-4 h-100">
                    <h2 class="h4 mb-3">Kommende kamper</h2>

                    @if(count($upcomingFixtures) > 0)
                        @foreach($upcomingFixturesByDate as $date => $matches)
                            <h3 class="h6 mt-3 mb-2">{{ $date }}</h3>
                            @foreach($matches as $match)
                                <div class="pl-match">
                                    <div class="pl-match-row">
                                        <div>
                                            <div class="pl-status">
                                                {{ $match['timeLabel'] }}
                                                @if($match['round'])
                                                    · {{ $match['round'] }}
                                                @endif
                                            </div>
                                            <div class="pl-match-teams">
                                                <a class="pl-team-link pl-match-team" href="/{{ $prison }}/premier-league/lag/{{ $match['homeTeamId'] }}">@if($match['homeEmblemUrl'])<img class="pl-match-emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</a>
                                                <a class="pl-team-link pl-match-team" href="/{{ $prison }}/premier-league/lag/{{ $match['awayTeamId'] }}">@if($match['awayEmblemUrl'])<img class="pl-match-emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</a>
                                            </div>
                                        </div>
                                        <div class="pl-status text-right">{{ $match['statusLabel'] }}</div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    @else
                        <p class="pl-empty">Terminlisten er ikke publisert i datagrunnlaget ennå.</p>
                    @endif
                </section>
            </div>

            <div class="col-lg-6 mb-3">
                <section class="pl-section p-3 p-md-4 h-100">
                    <h2 class="h4 mb-3">Siste resultater</h2>

                    @if(count($recentResults) > 0)
                        @foreach($recentResultsByDate as $date => $matches)
                            <h3 class="h6 mt-3 mb-2">{{ $date }}</h3>
                            @foreach($matches as $match)
                                <div class="pl-match">
                                    <div class="pl-match-row">
                                        <div>
                                            <div class="pl-status">
                                                @if($match['round'])
                                                    {{ $match['round'] }}
                                                @else
                                                    Ferdigspilt
                                                @endif
                                            </div>
                                            <div class="pl-match-teams">
                                                <a class="pl-team-link pl-match-team" href="/{{ $prison }}/premier-league/lag/{{ $match['homeTeamId'] }}">@if($match['homeEmblemUrl'])<img class="pl-match-emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</a>
                                                <a class="pl-team-link pl-match-team" href="/{{ $prison }}/premier-league/lag/{{ $match['awayTeamId'] }}">@if($match['awayEmblemUrl'])<img class="pl-match-emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</a>
                                            </div>
                                        </div>
                                        <div class="pl-score">
                                            {{ $match['homeScore'] ?? '-' }} - {{ $match['awayScore'] ?? '-' }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    @else
                        <p class="pl-empty">Det finnes ingen ferdigspilte Premier League-kamper i datagrunnlaget ennå.</p>
                    @endif
                </section>
            </div>
        </div>

        @include('partials.footer')
    </div>
</div>
@endsection
