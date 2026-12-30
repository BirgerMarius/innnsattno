<p role="status">
    <strong>{{ $status['state'] }}</strong> · {{ $status['covered'] }} av {{ $status['total'] }} dager med alle fem tider.
    Siste komplette oppdatering {{ $status['updated'] ?? 'ukjent' }}.
    @if ($status['error'])
        {{ $status['error'] }}
    @endif
    @unless ($status['printable'])
        <strong>Måneden er ikke klar for utdeling.</strong>
    @endunless
</p>
