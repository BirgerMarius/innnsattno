@include('partials.tv-print-head', ['title' => 'TV-guide – Ilseng fengsel | Innsatt.no'])

@php
    $now = \Carbon\Carbon::now('Europe/Oslo');
@endphp




<h2 style="text-align:center; margin-bottom:10px;">
    TV-guide Ilseng fengsel
</h2>

<p style="text-align:center; margin-top:0; margin-bottom:20px;">
    {{ $printDate->copy()->locale('nb_NO')->dayName }}
    {{ $printDate->format('d.m.Y') }}
</p>
@if (! $tvAvailable)
    <p role="status">TV-programmet er ikke tilgjengelig eller er ennå ikke publisert.</p>
@elseif ($tvLastUpdated)
    <p>Sist oppdatert: {{ $tvLastUpdated->format('d.m.Y H:i') }}</p>
@endif
    
    
<br />





<style>
    /* Keep programme text within its newspaper column on the standalone print view. */
    .ilseng-tv-print {
        column-count: 4;
        column-width: auto;
        column-fill: auto;
        column-gap: 0.6em;
        font-size: 11pt;
        line-height: 1.2;
    }

    .ilseng-tv-print__channel {
        box-sizing: border-box;
        display: block;
        width: 100%;
        max-width: 100%;
        min-width: 0;
        overflow: hidden;
    }

    .ilseng-tv-print__channel-name {
        display: block;
        max-width: 100%;
        width: 100%;
        break-after: avoid;
        margin: 0.45em 0 0.1em;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .ilseng-tv-print__listing {
        /* A block keeps the time and title together, while continuation lines can
           use the full column width. A two-track grid reserved the time gutter on
           every line and made otherwise ordinary titles needlessly tall. */
        display: block;
        box-sizing: border-box;
        break-inside: avoid;
        page-break-inside: avoid;
        max-width: 100%;
        min-width: 0;
        width: 100%;
        overflow: hidden;
    }

    .ilseng-tv-print__time {
        white-space: nowrap;
    }

    .ilseng-tv-print__listing--live-premier-league {
        font-weight: bold;
    }

    .ilseng-tv-print__title {
        overflow-wrap: anywhere;
        word-break: break-word;
    }
</style>

<div class="ilseng-tv-print">



    

    @foreach ($channels as $channel)
        <section class="ilseng-tv-print__channel">
            <strong class="ilseng-tv-print__channel-name">{{ $channel['channel']['name'] }}</strong>
            @php
                $listings = $channel['listings'] ?? [];
                $visibleListings = collect($listings)->filter(fn (array $listing) => $isSelectedDate
                    || \Carbon\Carbon::parse($listing['startsAt'])->setTimezone('Europe/Oslo')->greaterThanOrEqualTo($now));
            @endphp
            @if ($listings === [])
                <p>Programdata mangler.</p>
            @elseif ($visibleListings->isEmpty())
                <p>Alle dagens programmer er allerede sendt.</p>
            @else
                @foreach ($visibleListings as $listing)
                    @php($startsAt = \Carbon\Carbon::parse($listing['startsAt'])->setTimezone('Europe/Oslo'))
                    <div class="ilseng-tv-print__listing{{ !empty($listing['highlightLivePremierLeague']) ? ' ilseng-tv-print__listing--live-premier-league' : '' }}">
                        <span class="ilseng-tv-print__time">{{ $startsAt->format('H:i') }}</span>
                        <span class="ilseng-tv-print__title">{{ $listing['norwayMensMatchLabel'] ?? $listing['displayTitle'] ?? $listing['title']['title'] }}</span>
                    </div>
                @endforeach
            @endif
        </section>
    @endforeach


</div>

@include('partials.print-redirect', ['fallbackUrl' => route('prison.home', 'ilseng', false), 'autoPrint' => true])
</body>
</html>
