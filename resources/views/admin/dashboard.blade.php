@extends('layouts.app')

@section('title', 'Administrasjon')

@section('content')
<div class="container page-container admin-area py-4">
    @include('admin.partials.nav')

    <header class="admin-hero mb-4">
        <p class="admin-eyebrow mb-2">Innsatt.no</p>
        <h1 class="h2 mb-2">Administrasjon</h1>
        <p class="mb-0">Oversikt, oppfølging og driftsverktøy samlet på ett sted.</p>
    </header>

    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <section class="mb-4" aria-labelledby="oppfolging-title">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-2 mb-3">
            <div>
                <h2 class="h4 mb-1" id="oppfolging-title">Trenger oppfølging</h2>
                <p class="text-muted mb-0">Gå direkte til sakene som venter.</p>
            </div>
            <span class="admin-total-badge">{{ $draftCount + $pendingNewsCount + $newFeedbackCount + $newsSourceErrorCount }} åpne punkter</span>
        </div>
        <div class="admin-follow-up-grid">
            <a class="admin-follow-up-item" href="{{ route('admin.professional-resources.index', ['status' => 'draft']) }}">
                <span><strong>Fagstoff til ferdigstilling</strong><small>Kladder som ikke er publisert</small></span>
                <span class="admin-count">{{ $draftCount }}</span>
            </a>
            <a class="admin-follow-up-item" href="{{ route('admin.news.index', ['status' => 'pending']) }}">
                <span><strong>Nye artikler</strong><small>Venter på redaksjonell vurdering</small></span>
                <span class="admin-count">{{ $pendingNewsCount }}</span>
            </a>
            <a class="admin-follow-up-item" href="{{ route('admin.feedback.index', ['status' => 'new']) }}">
                <span><strong>Nye henvendelser</strong><small>Forslag og tilbakemeldinger</small></span>
                <span class="admin-count">{{ $newFeedbackCount }}</span>
            </a>
            <a class="admin-follow-up-item {{ $newsSourceErrorCount ? 'admin-follow-up-item--warning' : '' }}" href="{{ route('admin.news-sources.index') }}">
                <span><strong>Feil ved nyhetshenting</strong><small>Aktive kilder med registrert feil</small></span>
                <span class="admin-count">{{ $newsSourceErrorCount }}</span>
            </a>
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="fangenytt-status-title"><div class="card-body">
        <h2 class="h4" id="fangenytt-status-title">Fangenytt</h2>
        @if($fangenyttStatus['announcement'])
            <p>Ny utgave av Fangenytt er tilgjengelig: <a href="{{ route('fangenytt.pdf', ['number' => $fangenyttStatus['announcement']->number]) }}">Fangenytt nr. {{ $fangenyttStatus['announcement']->number }}</a>. Lastet opp {{ $fangenyttStatus['announcement']->published_locally_at->copy()->setTimezone('Europe/Oslo')->format('d.m.Y H:i') }}.</p>
        @endif
        <p>Siste vellykkede kontroll: {{ optional($fangenyttStatus['success'])->copy()?->setTimezone('Europe/Oslo')->format('d.m.Y H:i') ?? 'Aldri' }}<br>
        Neste kontroll: {{ optional($fangenyttStatus['next'])->copy()?->setTimezone('Europe/Oslo')->format('d.m.Y H:i') ?? 'Ved neste planlagte kjøring' }}<br>
        Siste publiserte utgave: {{ $fangenyttStatus['latest'] ? 'Fangenytt nr. '.$fangenyttStatus['latest']->number : 'Ingen' }}<br>
        @if($fangenyttStatus['error']) Kontrollfeil: {{ $fangenyttStatus['error'] }}<br> @endif
        <a href="https://www.fangeforeningen.no/nyhetsbrev">Kildeside</a>
        @if($fangenyttStatus['latest']) · <a href="{{ route('fangenytt.pdf', ['number' => $fangenyttStatus['latest']->number]) }}">Lokal PDF</a> @endif</p>
        <form method="post" action="{{ route('admin.fangenytt.check') }}">@csrf<button class="btn btn-sm btn-outline-primary">Kontroller nå</button></form>
    </div></section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="tv-guide-status-title">
            <div class="card-body p-lg-4">
                <p class="admin-card-label mb-1">Driftsstatus</p>
                <h2 class="h4 mb-2" id="tv-guide-status-title">TV-program fra VG og reserver</h2>
                <p class="text-muted mb-3">VG er hovedkilden. Når VG mangler programmer, forsøker vi reservekilder. Varselet står åpent til VG leverer igjen, selv om programmene er tilgjengelige fra en reserve.</p>

                <h3 class="h5 mb-2">Dagens TV-program</h3>
                @if ($tvGuideChannelHealth['todaySummary']['channelCount'])
                    @if ($tvGuideChannelHealth['todaySummary']['missingCount'] === 0)
                        <p class="alert alert-success">VG mangler programdata for {{ $tvGuideChannelHealth['todaySummary']['channelCount'] }} {{ $tvGuideChannelHealth['todaySummary']['channelCount'] === 1 ? 'kanal' : 'kanaler' }}. Reserveløsningen leverer programmer for alle disse. Berørte fengsler: {{ implode(', ', $tvGuideChannelHealth['todaySummary']['prisons']) }}.</p>
                    @else
                        <p class="alert alert-danger">{{ $tvGuideChannelHealth['todaySummary']['missingCount'] }} {{ $tvGuideChannelHealth['todaySummary']['missingCount'] === 1 ? 'kanal mangler' : 'kanaler mangler' }} programdata også etter forsøk på reserve. Berørte fengsler: {{ implode(', ', $tvGuideChannelHealth['todaySummary']['prisons']) }}.</p>
                    @endif
                    @include('admin.partials.tv-guide-health-table', ['issues' => $tvGuideChannelHealth['today']])
                @else
                    <p class="alert alert-success mb-0">Ingen åpne VG-avvik for dagens TV-program.</p>
                @endif

                @if (count($tvGuideChannelHealth['upcoming']))
                    <h3 class="h5 mt-4 mb-2">Kommende programdatoer</h3>
                    <p class="text-muted small">Vises bare når det finnes relevante hendelser. Upubliserte fremtidige datoer er ikke datafeil.</p>
                    @include('admin.partials.tv-guide-health-table', ['issues' => $tvGuideChannelHealth['upcoming']])
                @endif

                @if (count($tvGuideChannelHealth['previous']))
                    <details class="mt-4">
                        <summary><strong>Tidligere programdatoer ({{ count($tvGuideChannelHealth['previous']) }} {{ count($tvGuideChannelHealth['previous']) === 1 ? 'hendelse' : 'hendelser' }})</strong> <span class="text-muted">Historiske hendelser</span></summary>
                        <p class="text-muted small mt-2">Historiske hendelser er beholdt. De gjelder ikke dagens TV-program.</p>
                        @include('admin.partials.tv-guide-health-table', ['issues' => $tvGuideChannelHealth['previous'], 'historical' => true])
                    </details>
                @endif
            </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="external-data-status-title">
        <div class="card-body p-lg-4">
            <p class="admin-card-label mb-1">Automatiske dataoppdateringer</p>
            <h2 class="h4 mb-2" id="external-data-status-title">Kildekontroller og brukbare data</h2>
            <p class="text-muted mb-3">Viser lagret status fra planlagte jobber. En vellykket kontroll betyr at kilden svarte, ikke nødvendigvis at innholdet er endret. TV-programavvik vises separat over.</p>
            @include('admin.partials.external-data-status-table')
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="server-maintenance-title">
        <div class="card-body p-lg-4">
            <p class="admin-card-label mb-1">Servervedlikehold</p>
            <h2 class="h4 mb-2" id="server-maintenance-title">Tilgjengelige pakkeoppdateringer</h2>
            @php($serverState = $serverMaintenanceStatus['state'])
            @if ($serverState === 'updates')
                <p class="alert alert-warning">{{ count($serverMaintenanceStatus['packages']) }} oppdateringer er tilgjengelige. Ingen pakker installeres automatisk.</p>
            @elseif ($serverState === 'current')
                <p class="alert alert-success">0 oppdateringer er tilgjengelige ved siste vellykkede kontroll.</p>
            @elseif ($serverState === 'missing')
                <p class="alert alert-secondary">Kontrolloppsettet mangler eller er ikke aktivert.</p>
            @elseif ($serverState === 'stale')
                <p class="alert alert-warning">Siste vellykkede kontroll er foreldet. Siste gode pakkeliste vises nedenfor.</p>
            @else
                <p class="alert alert-danger">Kontrollen feilet. Dette betyr ikke at serveren er oppdatert. Siste gode pakkeliste beholdes nedenfor.</p>
            @endif
            <p class="text-muted small mb-2">
                Sist kontrollert: {{ !empty($serverMaintenanceStatus['checked_at']) ? $serverMaintenanceStatus['checked_at']->timezone('Europe/Oslo')->format('d.m.Y H:i T') : 'ikke registrert' }}
                · Sist vellykket: {{ !empty($serverMaintenanceStatus['last_success_at']) ? $serverMaintenanceStatus['last_success_at']->timezone('Europe/Oslo')->format('d.m.Y H:i T') : 'ikke registrert' }}
                @if (!empty($serverMaintenanceStatus['reboot_required']))
                    · Omstart kreves
                @endif
            </p>
            @if (!empty($serverMaintenanceStatus['detail']))
                <p class="text-muted small">{{ $serverMaintenanceStatus['detail'] }}</p>
            @endif
            @if (count($serverMaintenanceStatus['packages']))
                <details>
                    <summary><strong>Vis pakkeliste ({{ count($serverMaintenanceStatus['packages']) }})</strong></summary>
                    <div class="table-responsive mt-2">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Pakke</th><th>Installert</th><th>Tilgjengelig</th><th>Lås</th></tr></thead>
                            <tbody>
                            @foreach ($serverMaintenanceStatus['packages'] as $package)
                                <tr><td>{{ $package['name'] }}</td><td>{{ $package['installed_version'] }}</td><td>{{ $package['candidate_version'] }}</td><td>{{ $package['held'] ? 'På hold' : '–' }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="sportsnext-season-title">
        <div class="card-body p-lg-4">
            <p class="admin-card-label mb-1">SportsNext</p>
            <h2 class="h4 mb-2" id="sportsnext-season-title">Sesongvalg for fotball</h2>
            <p class="text-muted mb-3">Automatikk er avslått som standard. UEFA-turneringene og Nations League krever alltid manuell godkjenning.</p>
            @if(session('sportsnext_season_message'))<p class="alert alert-info">{{ session('sportsnext_season_message') }}</p>@endif
            <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Turnering</th><th>Effektiv sesong</th><th>API / kandidat</th><th>Kontroll</th><th>Handling</th></tr></thead><tbody>
            @foreach($sportsNextSeasons as $item) @php($row=$item['row'])
                <tr><td><strong>{{ $item['definition']['name'] }}</strong><br><small>{{ ($item['definition']['automatic_supported'] ?? false) ? 'Kan automatiseres etter kontroll' : 'Krever manuell godkjenning' }}</small></td>
                <td>{{ $item['effectiveLabel'] ?? 'Sesongmetadata mangler' }}<br><small>Sesong-ID: {{ $item['effective'] }}@if($row?->effective_start_date) · {{ $row->effective_start_date }}–{{ $row->effective_end_date }}@endif</small></td>
                <td>@if($row?->api_current_season_id){{ $row->api_current_season_name ?: 'Sesongmetadata mangler' }}<br><small>Sesong-ID: {{ $row->api_current_season_id }}</small>@else Ikke kontrollert @endif @if($row?->candidate_season_id)<br><small>Kommende kandidat: {{ $row->candidate_name ?: 'Sesongmetadata mangler' }} · Sesong-ID: {{ $row->candidate_season_id }} · {{ $row->candidate_observations }}/2 observasjoner</small>@endif</td>
                <td>{{ $row?->status ?? 'Ikke kontrollert' }}<br><small>{{ $row?->status_reason ?? 'Ingen kontroll er kjørt ennå.' }}@if($row?->last_success_at)<br>Sist vellykket: {{ \Carbon\Carbon::parse($row->last_success_at)->timezone('Europe/Oslo')->format('d.m.Y H:i') }}@endif</small></td>
                <td class="d-flex flex-wrap gap-1"><form method="post" action="{{ route('admin.sportsnext-seasons.check',$item['key']) }}">@csrf<button class="btn btn-sm btn-outline-primary">Kontroller</button></form>
                    @if($item['definition']['automatic_supported'] ?? false)<form method="post" action="{{ route('admin.sportsnext-seasons.automatic',$item['key']) }}">@csrf @method('PATCH')<input type="hidden" name="automatic_enabled" value="{{ $row?->automatic_enabled ? '0' : '1' }}"><button class="btn btn-sm btn-outline-secondary">{{ $row?->automatic_enabled ? 'Slå av automatikk' : 'Slå på automatikk' }}</button></form>@endif
                    @if($row?->status === 'Klar for manuell godkjenning')<form method="post" action="{{ route('admin.sportsnext-seasons.approve',$item['key']) }}">@csrf<button class="btn btn-sm btn-success">Godkjenn kandidat</button></form>@endif
                    @if($row?->status === 'Byttet' && ! $row?->notice_read_at)<form method="post" action="{{ route('admin.sportsnext-seasons.read',$item['key']) }}">@csrf<button class="btn btn-sm btn-outline-secondary">Marker bytte som lest</button></form>@endif
                    @foreach($item['history'] as $change) @if($change->from_season_id)<form method="post" action="{{ route('admin.sportsnext-seasons.rollback',$item['key']) }}">@csrf<input type="hidden" name="season_id" value="{{ $change->from_season_id }}"><button class="btn btn-sm btn-outline-danger">Gå tilbake til {{ $change->from_season_id }}</button></form>@break @endif @endforeach
                </td></tr>
            @endforeach</tbody></table></div>
        </div>
    </section>

    <section class="mb-4" aria-labelledby="innhold-title">
        <h2 class="h4 mb-3" id="innhold-title">Innhold og handlinger</h2>
        <div class="admin-action-grid">
            <article class="card admin-dashboard-section h-100"><div class="card-body d-flex flex-column">
                <p class="admin-card-label">Fagstoff</p><div class="admin-card-metrics"><strong>{{ $publishedCount }}</strong> publisert <span>·</span> <strong>{{ $draftCount }}</strong> kladd <span>·</span> <strong>{{ $activeCategoryCount }}</strong> kategorier</div>
                <div class="d-flex flex-wrap gap-2 mt-auto pt-3"><a href="{{ route('admin.professional-resources.index') }}" class="btn btn-primary">Se fagstoff</a><a href="{{ route('admin.professional-resources.create') }}" class="btn btn-outline-primary">Ny ressurs</a></div>
            </div></article>
            <article class="card admin-dashboard-section h-100"><div class="card-body d-flex flex-column">
                <p class="admin-card-label">Nyheter</p><div class="admin-card-metrics"><strong>{{ $pendingNewsCount }}</strong> til vurdering <span>·</span> <strong>{{ $activeNewsSourceCount }}</strong> aktive kilder</div>
                <div class="d-flex flex-wrap gap-2 mt-auto pt-3"><a href="{{ route('admin.news.index') }}" class="btn btn-primary">Se artikler</a><a href="{{ route('admin.news-sources.index') }}" class="btn btn-outline-primary">Administrer kilder</a></div>
            </div></article>
            <article class="card admin-dashboard-section h-100"><div class="card-body d-flex flex-column">
                <p class="admin-card-label">Forslag og henvendelser</p><div class="admin-card-metrics"><strong>{{ $newFeedbackCount }}</strong> nye innspill venter på oppfølging</div>
                <div class="mt-auto pt-3"><a href="{{ route('admin.feedback.index') }}" class="btn btn-primary">Se alle henvendelser</a></div>
            </div></article>
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="tv-print-title">
        <div class="card-body p-lg-4">
            <p class="admin-card-label mb-1">Testverktøy</p>
            <h2 class="h4 mb-1" id="tv-print-title">TV-utskrift</h2>
            <p class="text-muted mb-3">Åpne TV-guiden for en dato innenfor VGs tilgjengelige datovindu.</p>
            <form method="get" action="{{ route('admin.tv-print') }}" class="d-flex flex-wrap align-items-end gap-3" target="_blank">
                <div><label for="tv_print_date" class="form-label">Dato</label><input type="date" id="tv_print_date" name="date" value="{{ $tvPrintDefaultDate }}" class="form-control" required></div>
                <div><label for="tv_print_prison" class="form-label">Fengsel</label><select id="tv_print_prison" name="prison" class="form-select" required>@foreach ($tvPrintPrisons as $tvPrintPrison)<option value="{{ $tvPrintPrison['slug'] }}">{{ $tvPrintPrison['name'] }}</option>@endforeach</select></div>
                <button type="submit" class="btn btn-primary">Åpne TV-utskrift</button>
            </form>
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="planned-changes-title">
        <div class="card-body p-lg-4">
            <div class="mb-3">
                <p class="admin-card-label mb-1">Automatikk</p>
                <h2 class="h4 mb-1" id="planned-changes-title">Planlagte endringer</h2>
                <p class="text-muted mb-0">Kommende automatiske, synlige endringer på nettstedet.</p>
            </div>
            @if ($manualTheme)
                <div class="alert alert-info mb-3" role="status">Automatisk temabytte er satt på pause – manuelt tema: {{ $manualTheme['name'] }}</div>
            @endif
            @if (count($plannedChanges))
                <ol class="admin-planned-changes list-unstyled mb-0">
                    @foreach ($plannedChanges as $change)
                        @php($now = now('Europe/Oslo'))
                        @php($daysUntil = $change['date']->startOfDay()->diffInDays($now->copy()->startOfDay()))
                        <li class="admin-planned-change">
                            <time class="admin-planned-change__time" datetime="{{ $change['date']->toIso8601String() }}">{{ $change['date']->setTimezone('Europe/Oslo')->format('d.m.Y H:i') }}</time>
                            <div class="admin-planned-change__details"><strong>{{ $change['title'] }}</strong>@if (($change['type'] ?? null) === 'daily-word')<a class="admin-planned-change__daily-word" href="{{ route('daily-word.print', ['word' => $change['word_id']]) }}">{{ $change['description'] }}</a>@else<span>{{ $change['description'] }}</span>@endif<small>{{ $daysUntil === 0 ? 'I dag' : ($daysUntil === 1 ? 'I morgen' : 'Om '.$daysUntil.' dager') }}</small></div>
                            @if (!empty($change['preview']))@include('admin.partials.planned-change-preview')@endif
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="alert alert-light border mb-3" role="status">Ingen planlagte endringer de neste 100 dagene.</div>
            @endif
            @if ($hasMorePlannedChanges)
                @if ($showMorePlannedChanges)
                    <a href="{{ route('admin.index', request()->except('planned_changes_display')) }}#planned-changes-title" class="btn btn-outline-secondary btn-sm mt-3">Vis færre</a>
                @else
                    <a href="{{ route('admin.index', array_merge(request()->query(), ['planned_changes_display' => 'all'])) }}#planned-changes-title" class="btn btn-outline-secondary btn-sm mt-3">Vis flere planlagte endringer</a>
                @endif
            @endif
            @if ($showAllPlannedChanges)
                <a href="{{ route('admin.index', request()->except('planned_changes')) }}#planned-changes-title" class="btn btn-outline-secondary btn-sm mt-3">Vis kun neste 100 dager</a>
            @elseif ($hasLaterPlannedChanges)
                <a href="{{ route('admin.index', array_merge(request()->query(), ['planned_changes' => 'all'])) }}#planned-changes-title" class="btn btn-outline-secondary btn-sm mt-3">Vis alle planlagte endringer</a>
            @endif
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="daily-words-title">
        <div class="card-body p-lg-4">
            <p class="admin-card-label mb-1">Automatikk</p>
            <h2 class="h4 mb-1" id="daily-words-title">Dagens ord</h2>
            <p class="text-muted">Kommende datoer bruker samme aktive rotasjon som forsiden. Deaktivering gjelder umiddelbart for alle fengsler.</p>

            @if (count($upcomingDailyWords))
                <ol class="list-group list-group-numbered mb-3">
                    @foreach ($upcomingDailyWords as $dailyWord)
                        <li class="list-group-item d-flex flex-column flex-md-row gap-2 justify-content-between align-items-md-center">
                            <div><strong>{{ $dailyWord['date']->setTimezone('Europe/Oslo')->format('d.m.Y') }}</strong><br>{{ $dailyWord['description'] }}</div>
                            <form method="post" action="{{ route('admin.daily-words.deactivate', ['word' => $dailyWord['word_id']]) }}">
                                @csrf
                                <button class="btn btn-outline-danger btn-sm" type="submit">Deaktiver</button>
                            </form>
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="alert alert-light border mb-3" role="status">Ingen aktive Dagens ord er tilgjengelig. Forsidemeldingen er skjult til minst én tekst aktiveres igjen.</div>
            @endif

            @if (count($inactiveDailyWords))
                <details>
                    <summary><strong>Deaktiverte tekster ({{ count($inactiveDailyWords) }})</strong></summary>
                    <ul class="list-group mt-3">
                        @foreach ($inactiveDailyWords as $dailyWord)
                            <li class="list-group-item d-flex flex-column flex-md-row gap-2 justify-content-between align-items-md-center">
                                <span>{{ $dailyWord['text'] }}</span>
                                <form method="post" action="{{ route('admin.daily-words.activate', ['word' => $dailyWord['id']]) }}">
                                    @csrf
                                    <button class="btn btn-outline-success btn-sm" type="submit">Aktiver igjen</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </section>

    <section class="card admin-dashboard-section mb-4" aria-labelledby="statistics-title">
        <div class="card-body p-lg-4">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2 mb-3">
                <div><p class="admin-card-label mb-1">Ekstern trafikk</p><h2 class="h4 mb-1" id="statistics-title">Statistikk</h2><p class="text-muted mb-0">Nøkkeltall fra serverens trafikkhistorikk.</p></div>
                @if ($statistics && $statistics['test_data'])<span class="badge bg-warning text-dark">TESTDATA – ikke produksjonstall</span>@endif
            </div>
            @if ($statistics)
                @if ($statistics['human_traffic'])
                    @php($selectedPeriod = $trafficDate ? (($statistics['daily'] ?? [])[$trafficDate] ?? null) : $statistics['periods'][$trafficPeriod])
                    <nav class="admin-period-nav mb-3" aria-label="Periode for trafikkstatistikk">
                        @foreach (['1' => 'I dag', '7' => 'Siste 7 dager', '30' => 'Siste 30 dager'] as $days => $label)
                            <a href="{{ route('admin.index', ['traffic_period' => $days]) }}#statistics-title" class="btn btn-sm {{ $trafficPeriod === (string) $days ? 'btn-primary' : 'btn-outline-secondary' }}" @if($trafficPeriod === (string) $days) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </nav>
                    <form method="get" action="{{ route('admin.index') }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
                        <div><label for="traffic_date" class="form-label small mb-1">Velg spesifikk dato</label><input type="date" id="traffic_date" name="traffic_date" value="{{ $trafficDate }}" class="form-control form-control-sm"></div>
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Velg dato</button>
                        @if ($trafficDate)<a href="{{ route('admin.index', ['traffic_period' => '1']) }}#statistics-title" class="btn btn-sm btn-link">Vis i dag</a>@endif
                    </form>
                    @if ($trafficDateInvalid)
                        <div class="alert alert-warning" role="alert">Ugyldig dato. Velg en gyldig kalenderdato.</div>
                    @endif
                    @if ($trafficDate && $selectedPeriod === null)
                        <div class="alert alert-light border mb-0" role="status"><strong>Ingen data for {{ \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $trafficDate)->format('d.m.Y') }}.</strong><br><span class="text-muted">Datoen er gyldig, men finnes ikke i det lagrede statistikksammendraget.</span></div>
                    @else
                    @php($frontPage = collect($selectedPeriod['features'] ?? [])->firstWhere('name', 'Forside'))
                    <div class="admin-stat-grid">
                        @if ($statistics['current_methodology'])<div><span>Forsidevisninger</span><strong>{{ number_format($frontPage['pageviews'] ?? 0, 0, ',', ' ') }}</strong></div>@endif
                        <div><span>Antatt menneskelig trafikk</span><strong>{{ number_format($selectedPeriod['suspected_human_pageviews'], 0, ',', ' ') }}</strong></div>
                        <div><span>Anslåtte menneskelige besøksøkter</span><strong>{{ number_format($selectedPeriod['sessions'], 0, ',', ' ') }}</strong></div>
                        <div><span>Unike besøksnettverk</span><strong>{{ number_format($selectedPeriod['suspected_visitors'], 0, ',', ' ') }}</strong></div>
                        <div><span>Åpninger av utskriftssider</span><strong>{{ number_format($selectedPeriod['print_pageviews'], 0, ',', ' ') }}</strong></div>
                        <div class="admin-stat-wide"><span>Kjent automatisert/teknisk trafikk</span><strong>{{ number_format($selectedPeriod['traffic_quality']['known_automated_technical_requests'], 0, ',', ' ') }}</strong><small>Boter {{ number_format($selectedPeriod['traffic_quality']['known_bot'], 0, ',', ' ') }} · overvåking {{ number_format($selectedPeriod['traffic_quality']['monitoring'], 0, ',', ' ') }} · skanning {{ number_format($selectedPeriod['traffic_quality']['scanner'], 0, ',', ' ') }} · eksplisitt ekskludert {{ number_format($selectedPeriod['traffic_quality']['excluded'], 0, ',', ' ') }}</small></div>
                        <div class="admin-stat-wide"><span>Uklassifisert trafikk</span><strong>{{ number_format($selectedPeriod['traffic_quality']['other'], 0, ',', ' ') }}</strong><small>{{ number_format($selectedPeriod['traffic_quality']['single_page_candidates'], 0, ',', ' ') }} enkeltstående sidekandidater kan være legitime besøk.</small></div>
                    </div>
                    @if ($statistics['current_methodology'])
                        <div class="admin-ranking mt-4 pt-3 border-top">
                            <h3 class="h5 mb-2">Funksjoner og utskrifter</h3>
                            <div class="table-responsive"><table class="table admin-ranking-table align-middle mb-2"><thead><tr><th>Funksjon</th><th class="text-end">Sidevisninger</th><th class="text-end">Unike nettverk</th><th class="text-end">Utskriftsvisninger</th></tr></thead><tbody>
                            @foreach ($selectedPeriod['features'] as $feature)<tr><td>{{ $feature['name'] }}</td><td class="text-end">{{ number_format($feature['pageviews'], 0, ',', ' ') }}</td><td class="text-end">{{ number_format($feature['unique_networks'], 0, ',', ' ') }}</td><td class="text-end">{{ number_format($feature['print_pageviews'], 0, ',', ' ') }}</td></tr>@endforeach
                            </tbody></table></div>
                            <p class="small text-muted mb-0">En utskriftsvisning betyr at utskriftssiden ble åpnet; den garanterer ikke at en fysisk utskrift ble gjennomført.</p>
                        </div>
                        @if ($selectedPeriod['comparison'])<p class="small text-muted mt-3 mb-0">Sammenlignet med {{ $selectedPeriod['comparison']['from']->format('d.m.Y') }}–{{ $selectedPeriod['comparison']['to']->format('d.m.Y') }}: {{ number_format($selectedPeriod['comparison']['pageviews'], 0, ',', ' ') }} filtrerte sidevisninger og {{ number_format($selectedPeriod['comparison']['sessions'], 0, ',', ' ') }} økter.</p>@endif
                        <div class="admin-ranking mt-3"><h3 class="h5 mb-2">Trafikkutvikling per dag</h3><div class="table-responsive"><table class="table admin-ranking-table mb-0"><thead><tr><th>Dato</th><th class="text-end">Sidevisninger</th><th class="text-end">Økter</th></tr></thead><tbody>@foreach (array_slice($statistics['daily'] ?? [], -7, null, true) as $date => $day)<tr><td>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $date)->format('d.m.Y') }}</td><td class="text-end">{{ number_format($day['suspected_human_pageviews'], 0, ',', ' ') }}</td><td class="text-end">{{ number_format($day['sessions'], 0, ',', ' ') }}</td></tr>@endforeach</tbody></table></div></div>
                    @endif
                    <p class="small text-muted mt-3 mb-0"><strong>Datakvalitet{{ $statistics['current_methodology'] ? '' : ': under innkjøring' }}</strong> · Antatt menneskelig trafikk er vellykkede offentlige HTML-sider fra økter med minst to ulike sider; enkeltstående besøk kan derfor ligge i uklassifisert trafikk. Unike besøksnettverk er IP-adresser, ikke personer eller bekreftet fysisk fengsel. · @if($trafficDate)Dato {{ $selectedPeriod['from']->format('d.m.Y') }}@else Periode {{ $selectedPeriod['from']->format('d.m.Y') }}–{{ $selectedPeriod['to']->format('d.m.Y') }}@endif · @if($statistics['current_methodology']){{ $selectedPeriod['coverage']['covered_days'] }} av {{ $selectedPeriod['coverage']['expected_days'] }} dager med faktisk logggrunnlag{{ $selectedPeriod['coverage']['complete'] ? ' (fullstendig)' : ' (delvis)' }} · @endif{{ number_format($selectedPeriod['traffic_quality']['raw_requests'], 0, ',', ' ') }} rå forespørsler · Sist oppdatert {{ $statistics['generated_at']->copy()->timezone('Europe/Oslo')->format('d.m.Y H:i') }}</p>
                    @endif
                @else
                    <div class="admin-stat-grid">
                        <div><span>Sidevisninger {{ $statistics['latest_day']['date']->format('d.m.Y') }}</span><strong>{{ number_format($statistics['latest_day']['pageviews'], 0, ',', ' ') }}</strong></div>
                        <div><span>Unike besøkende {{ $statistics['latest_day']['date']->format('d.m.Y') }}</span><strong>{{ number_format($statistics['latest_day']['unique_visitors'], 0, ',', ' ') }}</strong></div>
                        <div><span>Sidevisninger siste 7 dager</span><strong>{{ number_format($statistics['last_7_days']['pageviews'], 0, ',', ' ') }}</strong></div>
                        <div><span>Forespørsler siste 7 dager</span><strong>{{ number_format($statistics['last_7_days']['requests'], 0, ',', ' ') }}</strong></div>
                        <div class="admin-stat-wide"><span>Mest besøkte side siste 7 dager</span><strong class="admin-stat-page">{{ $statistics['last_7_days']['top_page']['path'] }}</strong><small>{{ number_format($statistics['last_7_days']['top_page']['pageviews'], 0, ',', ' ') }} sidevisninger</small></div>
                    </div>
                    <p class="small text-muted mt-3 mb-0">Periode {{ $statistics['last_7_days']['from']->format('d.m.Y') }}–{{ $statistics['last_7_days']['to']->format('d.m.Y') }} · Sist oppdatert {{ $statistics['generated_at']->format('d.m.Y H:i') }}</p>
                @endif

                <div class="admin-ranking mt-4 pt-4 border-top">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-3">
                        <div><h3 class="h5 mb-1">Mest brukte faktiske sider og funksjoner</h3><p class="text-muted small mb-0">Registrerte ordinære HTML-sider, sortert etter antatt menneskelig bruk.</p></div>
                        @if (! $trafficDate)<nav class="admin-period-nav" aria-label="Periode for mest brukte sider">
                            @foreach (['1' => 'I dag', '7' => 'Siste 7 dager', '30' => 'Siste 30 dager'] as $days => $label)
                                <a href="{{ route('admin.index', ['traffic_period' => $days]) }}#mest-brukte-sider" class="btn btn-sm {{ $trafficPeriod === (string) $days ? 'btn-primary' : 'btn-outline-secondary' }}" @if($trafficPeriod === (string) $days) aria-current="true" @endif>{{ $label }}</a>
                            @endforeach
                        </nav>@endif
                    </div>
                    <div id="mest-brukte-sider">
                    @if ($trafficDate && $selectedPeriod !== null)
                        @php($ranking = ['from' => $selectedPeriod['from'], 'to' => $selectedPeriod['to'], 'pages' => $selectedPeriod['pages']])
                    @elseif (! $trafficDate && $statistics['top_pages'] !== null)
                        @php($ranking = $statistics['top_pages'][$trafficPeriod])
                    @endif
                    @if (($trafficDate && $selectedPeriod !== null) || (! $trafficDate && $statistics['top_pages'] !== null))
                        @if (count($ranking['pages']))
                            <div class="table-responsive admin-ranking-scroll"><table class="table admin-ranking-table align-middle mb-2">
                                <thead><tr><th scope="col">Side</th><th scope="col">URL</th><th scope="col" class="text-end">Sidevisninger</th><th scope="col" class="text-end">Unike besøksnettverk</th></tr></thead>
                                <tbody>@foreach ($ranking['pages'] as $page)<tr>
                                    <td><a href="{{ url($page['path']) }}" target="_blank" rel="noopener noreferrer">{{ $page['name'] }}</a></td>
                                    <td><code>{{ $page['path'] }}</code></td>
                                    <td class="text-end">{{ number_format($page['pageviews'], 0, ',', ' ') }}</td>
                                    <td class="text-end">{{ number_format($page['unique_visitors'], 0, ',', ' ') }}</td>
                                </tr>@endforeach</tbody>
                            </table></div>
                            <p class="small text-muted mb-0">Periode {{ $ranking['from']->format('d.m.Y') }}–{{ $ranking['to']->format('d.m.Y') }}. Unike besøksnettverk måles som unike IP-er; flere brukere kan dele samme offentlige IP.</p>
                        @else
                            <p class="text-muted mb-0">Ingen offentlige sidevisninger er registrert i denne perioden.</p>
                        @endif
                    @else
                        <div class="alert alert-light border mb-0" role="status">Alle sider er ikke tilgjengelige ennå. Sidefordelt besøksstatistikk må først samles inn.</div>
                    @endif
                    </div>
                </div>
            @else
                <div class="alert alert-light border mb-0" role="status"><strong>Statistikk er ikke tilgjengelig akkurat nå.</strong><br><span class="text-muted">Oppsummeringsfilen mangler eller kunne ikke leses. Prøv igjen etter neste statistikkoppdatering.</span></div>
            @endif
        </div>
    </section>

    <section aria-labelledby="tools-title">
        <h2 class="h4 mb-3" id="tools-title">Driftsverktøy</h2>
        <div class="admin-tools-grid">
            <a href="{{ route('tv') }}" target="_blank" rel="noopener noreferrer"><strong>Offentlig forside</strong><span>Åpne innsatt.no slik besøkende ser siden</span></a>
            <a href="{{ route('change-history.index') }}" target="_blank" rel="noopener noreferrer"><strong>Endringshistorikk</strong><span>Se publiserte endringer på nettstedet</span></a>
            <a href="{{ config('admin.goaccess_report_url') }}" target="_blank" rel="noopener noreferrer"><strong>Full GoAccess-rapport</strong><span>Detaljert trafikk- og serverloggrapport</span></a>
        </div>
    </section>
</div>
@endsection
