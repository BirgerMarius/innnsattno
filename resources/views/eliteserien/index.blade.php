@extends('layouts.app')

@section('title', 'Eliteserien '.$seasonLabel.' | INNSATT.NO')

@push('styles')
<style>
    .es-page {
        background: #f6f7f9;
        min-height: 100vh;
    }

    .es-hero,
    .es-section {
        background: #fff;
        border: 1px solid #dde2e8;
        border-radius: 6px;
    }

    .es-muted {
        color: #667085;
    }

    .es-title-row {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
    }

    .es-table th {
        background: #eef2f6;
        color: #2d3748;
        font-size: .82rem;
        white-space: nowrap;
    }

    .es-table td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .es-team {
        align-items: center;
        display: flex;
        gap: .5rem;
        min-width: 170px;
        white-space: normal;
    }

    .es-team-link { color: inherit; text-decoration: underline; text-decoration-thickness: 1px; text-underline-offset: 2px; }
    .es-team-link:hover, .es-team-link:focus { color: #0056b3; }
    .es-team-help { background: #eef6ff; border-left: 4px solid #173f72; color: #334155; margin-bottom: 1rem; padding: .75rem 1rem; }

    .es-emblem {
        height: 24px;
        object-fit: contain;
        width: 24px;
    }

    .es-match {
        border-top: 1px solid #e6eaf0;
        padding: .65rem 0;
    }

    .es-match:first-child {
        border-top: 0;
    }

    .es-match-teams {
        display: grid;
        gap: .35rem;
    }

    .es-match-team { align-items: center; display: inline-flex; gap: .4rem; width: fit-content; }
    .es-match-emblem { flex: 0 0 auto; height: 18px; object-fit: contain; width: 18px; }

    .es-score {
        font-weight: 700;
        min-width: 3.75rem;
        text-align: right;
    }

    .es-status {
        color: #667085;
        font-size: .875rem;
    }

    .es-match-row {
        display: flex;
        justify-content: space-between;
    }

    .es-match-row > * + * {
        margin-left: 1rem;
    }

    .es-empty {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 6px;
        color: #536173;
        margin-bottom: 0;
        padding: 1rem;
    }

    @media (max-width: 575.98px) {
        .es-hero,
        .es-section {
            border-left: 0;
            border-right: 0;
            border-radius: 0;
        }
    }
</style>
@endpush

@section('content')
<div class="es-page">
    <div class="container py-4 py-md-5">
        @include('partials.header')

        <section class="es-hero p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap align-items-start justify-content-between">
                <div>
                    <div class="es-title-row mb-2">
                        <h1 class="h2 mb-0">Eliteserien {{ $seasonLabel }}</h1>
                    </div>
                    <p class="lead mb-2">
                        Kampoversikt, siste resultater og tabell hentet fra Schibsted/VG sitt sports-API.
                    </p>
                    @if($lastUpdated)
                        <p class="es-muted mb-0">Sist oppdatert: {{ $lastUpdated->format('d.m.Y H:i') }}</p>
                    @endif
                </div>
                <a href="/{{ $prison }}/eliteserien/utskrift" class="btn btn-success mt-2 mt-md-0">
                    <i class="far fa-print" aria-hidden="true"></i> Skriv ut ukeoversikt
                </a>
            </div>

            @if(!$apiConfigured)
                <p class="es-empty mt-3">
                    Eliteserien-sesongen er ikke koblet til en sikker Schibsted-sesong-ID ennå. Siden er klar til å vise data når riktig ID er satt.
                </p>
            @elseif($apiError && !$usingStaleData)
                <p class="es-empty mt-3">
                    Vi klarer ikke hente oppdaterte Eliteserien-data akkurat nå. Prøv igjen senere.
                </p>
            @elseif($apiError && $usingStaleData)
                <p class="es-empty mt-3">
                    Nye data kunne ikke hentes akkurat nå. Viser sist lagrede data.
                </p>
            @endif
        </section>

        @include('football.partials.tv-matches-box', ['tvBoxContext' => 'eliteserien-overview'])

        <section class="es-section p-3 p-md-4 mb-3">
            <h2 class="h4 mb-3">Tabell</h2>
            <p class="es-team-help mb-3"><strong>Se alle kampene til et lag:</strong> Trykk på lagnavnet for å se hele sesongens kamper, resultater og kommende oppgjør. Kampoversikten kan også skrives ut på én A4-side.</p>
            @php($hasStandingRules = collect($standings)->contains(fn (array $team) => !empty($team['rule']['name'])))
            @include('football.partials.standing-rules-legend')

            @if(count($standings) > 0)
                <div class="table-responsive">
                    <table class="table table-sm table-bordered es-table mb-0">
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
                                        <span class="es-team">
                                            @if(!empty($team['emblemUrl']))
                                                <img class="es-emblem" src="{{ $team['emblemUrl'] }}" alt="" onerror="this.remove()">
                                            @endif
                                            <a class="es-team-link" href="/{{ $prison }}/eliteserien/lag/{{ $team['teamId'] }}">{{ $team['teamName'] }}</a>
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
                <p class="es-empty">Tabellen er ikke publisert i datagrunnlaget ennå.</p>
            @endif
        </section>

@include('football.partials.live-matches')
        <div class="row">
            <div class="col-lg-6 mb-3">
                <section class="es-section p-3 p-md-4 h-100">
                    <h2 class="h4 mb-3">Kommende kamper</h2>

                    @if(count($upcomingFixtures) > 0)
                        @foreach($upcomingFixturesByDate as $date => $matches)
                            <h3 class="h6 mt-3 mb-2">{{ $date }}</h3>
                            @foreach($matches as $match)
                                <div class="es-match">
                                    <div class="es-match-row">
                                        <div>
                                            <div class="es-status">
                                                {{ $match['timeLabel'] }}
                                                @if($match['round'])
                                                    · {{ $match['round'] }}
                                                @endif
                                            </div>
                                            <div class="es-match-teams">
                                                <a class="es-team-link es-match-team" href="/{{ $prison }}/eliteserien/lag/{{ $match['homeTeamId'] }}">@if($match['homeEmblemUrl'])<img class="es-match-emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</a>
                                                <a class="es-team-link es-match-team" href="/{{ $prison }}/eliteserien/lag/{{ $match['awayTeamId'] }}">@if($match['awayEmblemUrl'])<img class="es-match-emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</a>
                                            </div>
                                        </div>
                                        <div class="es-status text-right">{{ $match['statusLabel'] }}</div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    @else
                        <p class="es-empty">Terminlisten er ikke publisert i datagrunnlaget ennå.</p>
                    @endif
                </section>
            </div>

            <div class="col-lg-6 mb-3">
                <section class="es-section p-3 p-md-4 h-100">
                    <h2 class="h4 mb-3">Siste resultater</h2>

                    @if(count($recentResults) > 0)
                        @foreach($recentResultsByDate as $date => $matches)
                            <h3 class="h6 mt-3 mb-2">{{ $date }}</h3>
                            @foreach($matches as $match)
                                <div class="es-match">
                                    <div class="es-match-row">
                                        <div>
                                            <div class="es-status">
                                                @if($match['round'])
                                                    {{ $match['round'] }}
                                                @else
                                                    Ferdigspilt
                                                @endif
                                            </div>
                                            <div class="es-match-teams">
                                                <a class="es-team-link es-match-team" href="/{{ $prison }}/eliteserien/lag/{{ $match['homeTeamId'] }}">@if($match['homeEmblemUrl'])<img class="es-match-emblem" src="{{ $match['homeEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['homeTeam'] }}</a>
                                                <a class="es-team-link es-match-team" href="/{{ $prison }}/eliteserien/lag/{{ $match['awayTeamId'] }}">@if($match['awayEmblemUrl'])<img class="es-match-emblem" src="{{ $match['awayEmblemUrl'] }}" alt="" onerror="this.remove()">@endif{{ $match['awayTeam'] }}</a>
                                            </div>
                                        </div>
                                        <div class="es-score">
                                            {{ $match['homeScore'] ?? '-' }} - {{ $match['awayScore'] ?? '-' }}
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    @else
                        <p class="es-empty">Det finnes ingen ferdigspilte Eliteserien-kamper i datagrunnlaget ennå.</p>
                    @endif
                </section>
            </div>
        </div>

        <p class="es-muted small mb-3">Kilde: Schibsted/VG SportsNext-data.</p>

        @include('partials.footer')
    </div>
</div>
@endsection
