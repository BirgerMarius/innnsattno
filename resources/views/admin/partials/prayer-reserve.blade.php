@php($cert = $year['cert'])
<div class="mt-2">
    <strong>Gyldige reservefiler 2027 · {{ $year['days'] }} av 365 dager ({{ round(100 * $year['days'] / 365, 1) }} %)</strong>
    @if ($item['suppressed'])
        <p class="mb-1">IRN-påminnelser undertrykt for {{ $item['suppressed'] }} datokontroller. Lokal Mihrab-reserve dekker disse datoene. IRN kontrolleres fortsatt.</p>
    @else
        <br>Ingen IRN-påminnelser er undertrykt av Mihrab.
    @endif
    @if ($cert['error'])
        <div class="alert alert-warning">{{ $cert['error'] }}</div>
    @endif
    @foreach ($year['months'] as $entry)
        @if ($entry['conflict'] || $entry['invalidMarker'] || ($entry['active'] && (! $entry['valid'] || ! $entry['approved'])))
            <div class="alert alert-danger">{{ $entry['period'] }} · {{ $entry['comparison'] ?? $entry['reserve'] }}</div>
        @endif
    @endforeach
    <details>
        <summary>Mihrab Methods · verifikasjon og månedsdekning</summary>
        <p class="my-2">
            Versjon {{ config('prayer_reserve.version') }} · metoderevisjon {{ config('prayer_reserve.norway.revision') }}.
            Korreksjonsliste SHA-256 <code class="text-break">{{ config('prayer_reserve.norway.corrections.sha256') }}</code>.
            <br>Siste kontroll av Mihrab {{ $cert['attempt'] ? now('Europe/Oslo')->setTimestamp($cert['attempt'])->format('d.m.Y H:i') : 'ikke registrert' }}.
            Siste samsvar {{ $cert['success'] ? now('Europe/Oslo')->setTimestamp($cert['success'])->format('d.m.Y H:i') : 'ikke registrert' }}.
            Mihrabs kontrolldato {{ $cert['checkedAt'] ?? 'ukjent' }}.
            <br>Januar utløper {{ $year['january']->format('d.m.Y H:i') }}. Årsreserven utløper {{ $year['expires']->format('d.m.Y H:i') }} norsk tid.
        </p>
        @foreach ($year['months'] as $entry)
            <div class="border-top py-1">
                <strong>{{ $entry['period'] }} · {{ $entry['valid'] ? $entry['total'] : 0 }}/{{ $entry['total'] }} dager</strong>
                {{ $entry['reserve'] ?? 'Stedet er ikke godkjent.' }}
                @if ($entry['comparison']) {{ $entry['comparison'] }} @endif
                @foreach ($entry['differences'] as $difference)
                    <br>{{ $difference }}
                @endforeach
            </div>
        @endforeach
    </details>
</div>
