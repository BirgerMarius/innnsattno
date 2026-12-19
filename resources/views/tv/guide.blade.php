@extends('layouts.app') 
@section('title', 'Innsatt.no') 
@section('body-class', !empty($theme) ? 'front-page-theme front-page-theme--'.$theme['id'] : '')

@push('styles')
<style>
    .front-page-date-row {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem 1.5rem;
        align-items: center;
        justify-content: center;
    }

    .front-page-date-item {
        white-space: nowrap;
    }

    .front-page-flag-link {
        color: inherit;
        text-decoration: underline;
        text-decoration-color: transparent;
        text-underline-offset: .15em;
        transition: text-decoration-color .15s ease;
    }

    .front-page-flag-link:hover,
    .front-page-flag-link:focus-visible {
        color: inherit;
        text-decoration-color: currentColor;
    }

    .front-page-flag-link:focus-visible {
        outline: 2px solid currentColor;
        outline-offset: 2px;
        border-radius: 2px;
    }

    .front-page-flag-today {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .35rem;
        padding: .2rem .45rem;
        border-radius: .3rem;
        white-space: normal;
        animation: front-page-flag-today-highlight 1.2s ease-in-out 3;
    }

    .front-page-flag-icon {
        width: 1.5em;
        height: auto;
        flex: 0 0 auto;
    }

    .front-page-mourning-flagging {
        width: 100%;
        box-sizing: border-box;
        margin: 0 0 1.25rem;
        padding: 1.35rem 1.5rem;
        color: #fff;
        text-align: left;
        background: #171717;
        border: 1px solid #3d3d3d;
        border-left: .4rem solid #a6a6a6;
        border-radius: .3rem;
        box-shadow: 0 .25rem .75rem rgba(0, 0, 0, .24);
        animation: front-page-mourning-attention 2s ease-in-out 4;
    }

    .front-page-mourning-heading {
        display: block;
        font-size: clamp(1.3rem, 3vw, 1.5rem);
        line-height: 1.25;
        letter-spacing: .01em;
    }

    .front-page-mourning-message {
        margin: .65rem 0 0;
        font-size: 1.05rem;
        line-height: 1.6;
    }

    .front-page-mourning-source {
        display: inline-block;
        margin-top: .8rem;
        color: #fff;
        font-size: .9rem;
        opacity: .82;
        text-underline-offset: .18em;
    }

    .front-page-mourning-source:hover,
    .front-page-mourning-source:focus-visible {
        color: #fff;
        opacity: 1;
    }

    @keyframes front-page-mourning-attention {
        50% {
            background-color: #252525;
            box-shadow: 0 .25rem 1.1rem rgba(0, 0, 0, .42);
        }
    }

    @keyframes front-page-flag-today-highlight {
        50% {
            background-color: rgba(0, 32, 91, .08);
            box-shadow: 0 0 .6rem rgba(186, 12, 47, .18);
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .front-page-flag-today,
        .front-page-mourning-flagging {
            animation: none;
        }
    }

    .front-page-upcoming-flag-days {
        display: inline-flex;
        flex-wrap: wrap;
        justify-content: center;
    }

    .front-page-upcoming-flag-day {
        white-space: nowrap;
    }

    .front-page-upcoming-flag-day-separator {
        margin: 0 .45em;
        white-space: nowrap;
    }

    @media (max-width: 575.98px) {
        .front-page-mourning-flagging {
            padding: 1.1rem;
        }

        .front-page-mourning-message {
            font-size: 1rem;
        }

        .front-page-upcoming-flag-days {
            display: flex;
            flex-direction: column;
        }

        .front-page-upcoming-flag-day {
            white-space: normal;
        }

        .front-page-upcoming-flag-day-separator {
            display: none;
        }
    }
</style>
@endpush

@section('content')

@include('tv.partials.theme-art')

<div class="container my-5">

    <nav class="small text-center mb-3" aria-label="Velg fengsel">
        <strong>Du er på: {{ $prison['name'] }}</strong>
        @foreach ($prisons as $slug => $otherPrison)
            @if ($slug !== $prison['slug']) · <a href="/{{ $slug }}">{{ $otherPrison['name'] }}</a>@endif
        @endforeach
    </nav>

    @include('tv.partials.theme-preview')

    @php
$todayText = now()->locale('nb')->translatedFormat('l j. F Y');
$weekNumber = now('Europe/Oslo')->isoWeek;
$nextFlagDay = $flagDayOverview['next'];
$flagDayName = fn (array $flagDay) => $flagDay['name'].(isset($flagDay['age']) ? ' ('.$flagDay['age'].' år)' : '');
@endphp

@php
$isEvenWeek = $weekNumber % 2 === 0;
@endphp

<div class="alert alert-light text-center py-2 mb-3">
    @if ($flagDayOverview['mourning_flagging'])
        @php
            $mourningFlagging = $flagDayOverview['mourning_flagging'];
        @endphp
        <section class="front-page-mourning-flagging" aria-label="{{ $mourningFlagging['title'] }}">
            <strong class="front-page-mourning-heading">{{ $mourningFlagging['title'] }}</strong>
            @if ($mourningFlagging['message'])
                <p class="front-page-mourning-message">{{ $mourningFlagging['message'] }}</p>
            @endif
            @if ($mourningFlagging['source_url'])
                <a class="front-page-mourning-source"
                   href="{{ $mourningFlagging['source_url'] }}"
                   target="_blank"
                   rel="noopener noreferrer">Offisiell informasjon: {{ $mourningFlagging['source_name'] }}</a>
            @endif
        </section>
    @endif

    <div class="front-page-date-row">
        <a class="front-page-date-item front-page-date-link" href="{{ $prisonUrl(route('today.show')) }}">
            <strong>📅 Dato:</strong>
            {{ ucfirst(now()->locale('nb')->translatedFormat('l')) }}
            {{ now()->locale('nb')->translatedFormat('j. F Y') }}
            @if (!empty($todayNamedays))
                <span class="front-page-namedays">– {{ implode(', ', $todayNamedays) }}</span>
            @endif
        </a>

        <a class="front-page-date-item front-page-date-link" href="{{ route('prison.calendar', ['prison' => $prison['slug']]) }}" aria-label="Åpne kalender, uke {{ $weekNumber }}">
            <strong>📆 Ukenummer:</strong>
            UKE {{ $weekNumber }}
            <span class="text-muted">({{ $isEvenWeek ? 'Partallsuke' : 'Oddetallsuke' }})</span>
        </a>

        @if ($flagDayOverview['is_flag_day'])
            <span class="front-page-date-item front-page-flag-today">
                <img class="front-page-flag-icon" src="{{ asset('img/norwegian-flag.svg') }}" alt="" aria-hidden="true">
                <strong>Det er flaggdag i dag:</strong>
                @if ($nextFlagDay['information_url'])
                    <a class="front-page-flag-link"
                       href="{{ $nextFlagDay['information_url'] }}"
                       target="_blank"
                       rel="noopener noreferrer">{{ $flagDayName($nextFlagDay) }}</a>
                @else
                    <span>{{ $flagDayName($nextFlagDay) }}</span>
                @endif
                <img class="front-page-flag-icon" src="{{ asset('img/norwegian-flag.svg') }}" alt="" aria-hidden="true">
            </span>
        @else
            <span class="front-page-date-item">
                <strong><a class="front-page-flag-link"
                           href="{{ $flagDayOverview['official_overview_url'] }}"
                           target="_blank"
                           rel="noopener noreferrer">Neste flaggdag:</a></strong>
                {{ $nextFlagDay['date']->locale('nb')->translatedFormat('j. F') }} –
                @if ($nextFlagDay['information_url'])
                    <a class="front-page-flag-link"
                       href="{{ $nextFlagDay['information_url'] }}"
                       target="_blank"
                       rel="noopener noreferrer">{{ $flagDayName($nextFlagDay) }}</a>
                @else
                    <span>{{ $flagDayName($nextFlagDay) }}</span>
                @endif
            </span>
        @endif
    </div>

    <small class="text-muted d-block mt-1">
        Kommende flaggdager:
        <span class="front-page-upcoming-flag-days">
            @foreach ($flagDayOverview['upcoming'] as $upcomingFlagDay)
                @if (! $loop->first)<span class="front-page-upcoming-flag-day-separator" aria-hidden="true">|</span>@endif
                <span class="front-page-upcoming-flag-day">
                    <strong>{{ $upcomingFlagDay['date']->locale('nb')->translatedFormat('j. M. Y') }}</strong>:
                    @if ($upcomingFlagDay['information_url'])
                        <a class="front-page-flag-link"
                           href="{{ $upcomingFlagDay['information_url'] }}"
                           target="_blank"
                           rel="noopener noreferrer">{{ $flagDayName($upcomingFlagDay) }}</a>
                    @else
                        <span>{{ $flagDayName($upcomingFlagDay) }}</span>
                    @endif
                </span>
            @endforeach
        </span>
    </small>
</div>

@include('partials.header')

<div class="front-page-actions">
    @if ($showTrustRecommendation)
        <article class="podcast-recommendation-card trust-recommendation-card" aria-labelledby="trust-recommendation-title">
            <div class="podcast-recommendation-card__content">
                <span class="podcast-recommendation-card__label">Anbefales</span>
                <h2 id="trust-recommendation-title">Tillit er beredskap</h2>
                <p class="podcast-recommendation-card__publisher">Av Bente Holm · RomForAlle</p>
                <p>En god og tankevekkende artikkel om betydningen av tillit, trygghet og tilhørighet i møte med andre mennesker. Bente Holm setter ord på hvordan våre små, daglige handlinger kan bidra til å bygge gode relasjoner, motvirke utenforskap og styrke fellesskapet. Et viktig og relevant perspektiv også i kriminalomsorgen.</p>
                <div class="podcast-recommendation-card__links">
                    <a class="podcast-recommendation-card__link" href="https://benteholm.com/2026/12/19/tillit-er-beredskap/" target="_blank" rel="noopener noreferrer">Les artikkelen ↗</a>
                </div>
            </div>
        </article>
    @endif

    @if ($showPodcastRecommendation)
        <article class="podcast-recommendation-card" aria-labelledby="podcast-recommendation-title">
            <img class="podcast-recommendation-card__image"
                 src="{{ asset('img/podcast/betjenten-og-psyken.png') }}"
                 alt="To hoder med en nøkkel i midten, illustrasjon fra podkasten Betjenten og psyken"
                 width="1200"
                 height="628"
                 decoding="async">
            <div class="podcast-recommendation-card__content">
                <span class="podcast-recommendation-card__label">Anbefales</span>
                <h2 id="podcast-recommendation-title">Betjenten og psyken</h2>
                <p>Samtaler om psykisk helse i fengsel med ansatte i kriminalomsorgen og terapeuter.</p>
                <p class="podcast-recommendation-card__publisher">En podkast fra Sykehuset Innlandet</p>
                <div class="podcast-recommendation-card__links">
                    <a class="podcast-recommendation-card__link" href="{{ route('podcast-recommendation.read-more', [], false) }}" target="_blank" rel="noopener noreferrer">Les mer ↗</a>
                    <a class="podcast-recommendation-card__link" href="{{ route('podcast-recommendation.listen', [], false) }}" target="_blank" rel="noopener noreferrer">Hør ↗</a>
                </div>
            </div>
        </article>
    @endif

    <section class="prison-actions prison-actions--with-task-wheel" aria-label="Tjenester for {{ $prison['name'] }}">
        @if ($prison['features']['tv'] ?? false)
        <div class="prison-actions-column prison-actions-column--{{ $prison['slug'] }}">
            <a href="/{{ $prison['slug'] }}/tv-utskrift" class="btn btn-primary btn-lg front-page-btn" role="button"><i class="far fa-print" aria-hidden="true"></i> Skriv ut TV-guide – {{ $prison['name'] }}</a>
            @if ($prison['features']['prayer'] ?? false)
            <a href="/{{ $prison['slug'] }}/bonnetider" class="btn btn-primary btn-lg front-page-btn" role="button">🕌 Bønnetider – {{ $prison['name'] }}</a>
            @endif
            @if ($prison['features']['weather'] ?? false)
            <a href="/{{ $prison['slug'] }}/vaer" class="btn btn-primary btn-lg front-page-btn" role="button">🌦️ Værmelding – {{ $prison['name'] }}</a>
            @endif
            @if ($prison['features']['visitation'] ?? false)
            <a href="{{ route('prison.visitation', $prison['slug']) }}" class="btn btn-primary btn-lg front-page-btn" role="button">
                <svg class="front-page-wheel-icon" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="13" r="8"></circle>
                    <path d="M12 5v16M4 13h16M6.34 7.34l11.32 11.32M17.66 7.34 6.34 18.66M10 2h4l-2 3z"></path>
                </svg>
                Visitasjonsrullett – {{ $prison['name'] }}
            </a>
            @endif
            @if (!empty($prison['official_url']))
            <a href="{{ $prison['official_url'] }}" target="_blank" rel="noopener" class="btn btn-primary btn-lg front-page-btn" role="button">ℹ️ {{ $prison['name'] }}</a>
            @endif
        </div>
        @else
        <div class="prison-actions-column">
            @if (!empty($prison['tv_pending_message']))
            <span class="btn btn-secondary btn-lg front-page-btn">{{ $prison['tv_pending_message'] }}</span>
            @endif
            @if ($prison['features']['prayer'] ?? false)
            <a href="/{{ $prison['slug'] }}/bonnetider" class="btn btn-primary btn-lg front-page-btn" role="button">🕌 Bønnetider – {{ $prison['name'] }}</a>
            @endif
            @if ($prison['features']['weather'] ?? false)
            <a href="/{{ $prison['slug'] }}/vaer" class="btn btn-primary btn-lg front-page-btn" role="button">🌦️ Værmelding – {{ $prison['name'] }}</a>
            @endif
            @if ($prison['features']['visitation'] ?? false)
            <a href="{{ route('prison.visitation', $prison['slug']) }}" class="btn btn-primary btn-lg front-page-btn" role="button">
                <svg class="front-page-wheel-icon" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <circle cx="12" cy="13" r="8"></circle>
                    <path d="M12 5v16M4 13h16M6.34 7.34l11.32 11.32M17.66 7.34 6.34 18.66M10 2h4l-2 3z"></path>
                </svg>
                Visitasjonsrullett – {{ $prison['name'] }}
            </a>
            @endif
        </div>
        @endif

        <a href="{{ $prisonUrl('/oppdrag') }}" class="btn btn-lg front-page-btn front-page-btn--task-wheel">
            <span>🎲</span>
            <span>Spinn hjulet</span>
            <small>Hvem får oppdraget?</small>
        </a>

    </section>

    <section class="shared-actions" aria-label="Sport, tidsfordriv og utskrift">
        <div class="front-page-grid">
        @if ($promoteCalendar)
            @include('tv.calendar-button')
        @endif
        <a href="{{ $prisonUrl(route('fangenytt.index')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--fangenytt front-page-btn--wide" role="button">
            <span class="front-page-btn-title"><i class="far fa-newspaper" aria-hidden="true"></i> Fangenytt @if($showFangenyttNewBadge)<span class="front-page-new-badge front-page-new-badge--fangenytt" aria-label="Ny utgave">Ny utgave</span>@endif</span>
            <small>Magasin for innsatte – klar til utskrift</small>
        </a>

        @if ($prison['features']['tv'] ?? false)
        <a href="/{{ $prison['slug'] }}/ukens-fotball-pa-tv" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            <span class="front-page-btn-title">⚽ Fotball på TV @if($showWeeklyFootballTvNewBadge)<span class="front-page-new-badge" aria-label="Nyhet">Nyhet</span>@endif</span>
            <small>Ukeoversikt og plakat</small>
        </a>
        @endif

        <a href="{{ route('prison.handball-euro', $prison['slug']) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--handball" role="button">🤾 Håndball-EM <small>Kamper, resultater og tabeller</small></a>

        <a href="/{{ $prison['slug'] }}/premier-league" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Premier League {{ $sportsNextSeasonLabels['premier_league'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/carabao-cup" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">⚽ Carabao Cup</a>

        <a href="/{{ $prison['slug'] }}/eliteserien" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Eliteserien {{ $sportsNextSeasonLabels['eliteserien'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/obos-ligaen" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ OBOS-ligaen {{ $sportsNextSeasonLabels['obos_ligaen'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/la-liga" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ La Liga {{ $sportsNextSeasonLabels['la_liga'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/bundesliga" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Bundesliga {{ $sportsNextSeasonLabels['bundesliga'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/champions-league" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Champions League {{ $sportsNextSeasonLabels['champions_league'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/europa-league" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Europa League {{ $sportsNextSeasonLabels['europa_league'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/conference-league" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Conference League {{ $sportsNextSeasonLabels['conference_league'] }}
        </a>

        <a href="/{{ $prison['slug'] }}/nations-league" class="btn btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--football" role="button">
            ⚽ Nations League {{ $sportsNextSeasonLabels['nations_league'] }}
            @if($showNationsLeagueNewBadge)<span class="front-page-new-badge" aria-label="Ny tjeneste">NY</span>@endif
        </a>

        <div class="front-page-grid__pastimes">
            <a href="{{ $prisonUrl('/tidsfordriv') }}" class="btn btn-warning btn-lg btn-block front-page-btn front-page-btn--shared front-page-btn--pastimes front-page-btn--wide" role="button">
                <span class="front-page-btn-title">🧩 Tidsfordriv @if($showTidsfordrivNewBadge)<span class="front-page-new-badge" aria-label="Nyhet">Nyhet</span>@endif</span>
                <small class="front-page-btn-description">Spill og oppgaver – på skjerm og papir</small>
            </a>
        </div>

        @unless ($promoteCalendar)
            @include('tv.calendar-button')
        @endunless

        <a href="{{ $prisonUrl(route('quiz.create')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--test" role="button">
            ❓ Lag en quiz
            <span class="front-page-quiz-badges" aria-label="Under utvikling"><span>Under utvikling</span></span>
        </a>

        <a href="{{ $prisonUrl(route('learning.index')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--test" role="button">
            <i class="fas fa-car" aria-hidden="true"></i> Lær noe nytt
        </a>

        <a href="{{ $prisonUrl(route('recipes.index')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--test" role="button">
            🍲 Mat/oppskrifter
        </a>
        </div>

    </section>

    @if (($prison['features']['local_news'] ?? false) || !empty($correctionalNews['national']))
        <section class="local-news-section" aria-labelledby="local-news-heading">
            <header class="local-news-section-header">
                <h2 id="local-news-heading">Lokale nyheter om {{ $prison['name'] }}</h2>
                @if ($prison['features']['local_news'] ?? false)
                    <p>{{ $localNewsSource['description'] ?? 'Lokale nyheter om '.$prison['name'].' fra '.$localNewsSource['source_name'] }}</p>
                @endif
            </header>
            @if (($prison['features']['local_news'] ?? false) && $localNewsStatus === 'unavailable')
                <p class="data-status-notice" role="status">Lokale nyheter er ikke tilgjengelige akkurat nå.</p>
            @elseif (($prison['features']['local_news'] ?? false) && $localNewsStatus === 'empty')
                <p class="data-status-notice" role="status">Ingen lokale nyheter funnet akkurat nå.</p>
            @endif
            @if (!empty($localNews))
                <h3 class="front-page-news-group-heading">Lokalt</h3>
                <div class="local-news-grid">
                    @foreach ($localNews as $article)
                        <article class="local-news-card local-news-card--image">
                            @if (!empty($article['image_url']))
                                <img class="local-news-card-image"
                                     src="{{ $article['image_url'] }}"
                                     alt=""
                                     loading="lazy"
                                     decoding="async">
                            @endif
                            <div class="local-news-card-content">
                                @if (!empty($article['published_at']) || !empty($article['is_subscription']))
                                    <div class="local-news-meta">
                                        <span>{{ $localNewsSource['source_name'] }}</span>
                                        @if (!empty($article['published_at']))
                                            <time>{{ $article['published_at'] }}</time>
                                        @endif
                                        @if (!empty($article['is_subscription']))
                                            <span class="local-news-subscription">Abonnement</span>
                                        @endif
                                    </div>
                                @endif
                                <h3>
                                    <a href="{{ $article['url'] }}"
                                       target="_blank"
                                       rel="noopener noreferrer">{{ $article['title'] }}</a>
                                </h3>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
            @if (!empty($correctionalNews['national']))
                <h3 class="front-page-news-group-heading">Nasjonalt</h3>
                <div class="local-news-grid local-news-grid--text">
                    @foreach ($correctionalNews['national'] as $article)
                        <article class="local-news-card local-news-card--text">
                            <div class="local-news-card-content">
                                @if (!empty($article['published_at']) || !empty($article['is_subscription']) || !empty($article['source']))
                                    <div class="local-news-meta">
                                        @if (!empty($article['source']))
                                            <span>{{ $article['source'] }}</span>
                                        @endif
                                        @if (!empty($article['published_at']))
                                            <time>{{ $article['published_at'] }}</time>
                                        @endif
                                        @if (!empty($article['is_subscription']))
                                            <span class="local-news-subscription">Abonnement</span>
                                        @endif
                                        @if (($article['source_count'] ?? 1) > 1)
                                            <span>Omtalt av {{ $article['source_count'] }} kilder</span>
                                        @endif
                                    </div>
                                @endif
                                <h3>
                                    <a href="{{ $article['url'] }}"
                                       target="_blank"
                                       rel="noopener noreferrer">{{ $article['title'] }}</a>
                                </h3>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
            @if (!empty($localNews))
                <div @class(['local-news-more-list' => count($localNewsSource['sources']) > 1])>
                    @foreach ($localNewsSource['sources'] as $source)
                        <a class="local-news-more" href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer">{{ $source['more_label'] ?? 'Se flere lokale nyheter hos '.$localNewsSource['source_name'] }}</a>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if (!empty($correctionalNews['union']))
        <section class="union-news-section" aria-labelledby="union-news-heading">
            <h2 id="union-news-heading">Fra fagforeningene</h2>
            <ul class="union-news-list">
                @foreach ($correctionalNews['union'] as $article)
                    <li><span class="union-news-source">{{ $article['label'] }}:</span> <a href="{{ $article['url'] }}" target="_blank" rel="noopener noreferrer">{{ $article['title'] }}</a>@if (!empty($article['published_at'])) <time> · {{ $article['published_at'] }}</time>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="front-page-grid front-page-content-actions" aria-label="Faglig innhold">
        <a href="{{ $prisonUrl(route('professional-resources.index')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--professional front-page-btn--wide" role="button">
            <span class="front-page-btn-title"><i class="far fa-book-open"></i> Anbefalt fagstoff</span>
            <small>Utvalgte ressurser for ansatte og andre interesserte</small>
        </a>

        <a href="{{ $prisonUrl(route('news.index')) }}" class="btn btn-lg btn-block front-page-btn front-page-btn--professional front-page-btn--wide" role="button">
            <span class="front-page-btn-title"><i class="far fa-newspaper"></i> Fagnyheter</span>
            <small>Nyheter fra kriminalomsorgen og beslektede fagområder</small>
        </a>
    </section>
<div class="front-page-feedback">
    <a href="{{ $prisonUrl(route('feedback.create')) }}" class="btn btn-lg front-page-btn front-page-btn--feedback" role="button">
        <span class="front-page-btn-title"><i class="far fa-comment-alt"></i> Har du en idé?</span>
        <small>Har du en idé eller har du oppdaget en feil?</small>
    </a>
</div>
</div>

{{-- <iframe src="https://www.tvkampen.com/widget/638bd1bc1f1c1?heading=Sport&border_color=blue&autoscroll=0" frameborder="0" style="width: 600px; height: 500px; border: none"></iframe> --}}


@if ($changeHistory['updated_at'])
    <p class="text-center text-muted mt-4">
        <a href="{{ $prisonUrl(route('change-history.index')) }}" class="front-page-change-history-link text-muted">
            Siden er sist oppdatert: {{ $changeHistory['updated_at']->format('d.m.Y') }}
        </a>
    </p>
@endif

@include('partials.footer')

<p class="front-page-admin-link text-center small mb-0 mt-3">
    <a href="{{ route('admin.index') }}" class="text-muted">Administrasjon</a>
</p>


    </div>





@endsection
