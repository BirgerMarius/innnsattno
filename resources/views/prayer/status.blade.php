<p role="status">
    <strong>{{ $status['state'] }}</strong> · {{ $status['covered'] }} av {{ $status['total'] }} dager med alle fem tider.
    @if ($status['checked'])
        Beregnet med Mihrab Methods {{ config('prayer_reserve.version') }} – lokal reserve basert på IRNs beregningsmetode.
        Kontrollert {{ $status['checked'] }}.
    @elseif ($status['source'])
        Kilde: IRN (Bønnetid.no). Siste komplette oppdatering {{ $status['updated'] ?? 'ukjent' }}.
    @elseif ($status['comparison'])
        Tidene er under manuell kontroll.
    @endif
    @if ($status['error'])
        IRN: {{ $status['error'] }}
    @endif
    @unless ($status['printable'])
        <strong>Måneden er ikke klar for utdeling.</strong>
    @endunless
</p>
@if (! $status['days'] && ! $status['comparison'])
    <p>Bønnetider kunne ikke hentes akkurat nå. Prøv igjen senere.</p>
@endif
