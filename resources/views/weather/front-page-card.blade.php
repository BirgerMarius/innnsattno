@php($point = $frontPageWeather['point'])
<p class="front-page-weather" aria-label="Værvarsel for {{ $prison['name'] }}">
    <a href="{{ route('prison.weather', $prison['slug'], false) }}" class="front-page-weather__link">
    <strong>{{ $frontPageWeather['location'] }}</strong>
    @if ($point)
        <span class="front-page-weather__period">· <span aria-hidden="true">{{ $point['icon'] ?? '🌦️' }}</span> {{ $point['description'] ?? 'Værvarsel' }} kl. {{ $point['time']->format('H:i') }} <strong>{{ $point['temperature'] }} °C</strong></span>
        @if (($point['precipitation_1h'] ?? null) !== null)
            <span class="front-page-weather__period">· Nedbør neste time: {{ number_format($point['precipitation_1h'], 1, ',', ' ') }} mm</span>
        @endif
    @endif
    @foreach ($frontPageWeather['days'] as $day)
        <span class="front-page-weather__period">· {{ ucfirst($day['date']->locale('nb')->translatedFormat('D')) }} <span aria-hidden="true">{{ $day['icon'] }}</span> <span class="sr-only">{{ $day['description'] ?? 'Værvarsel' }}</span> {{ $day['temperature_min'] }}–{{ $day['temperature_max'] }} °C</span>
    @endforeach
    @if ($frontPageWeather['stale'])
        <span>· Lagret varsel
            @if ($frontPageWeather['updated_at'])
                (oppdatert {{ \Illuminate\Support\Carbon::parse($frontPageWeather['updated_at'])->setTimezone('Europe/Oslo')->format('d.m.Y \k\l. H:i') }})
            @endif
        </span>
    @endif
    </a>
</p>
