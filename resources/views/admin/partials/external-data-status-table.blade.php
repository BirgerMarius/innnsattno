<div class="table-responsive">
    <table class="table admin-ranking-table align-middle mb-0">
        <thead><tr><th>Tjeneste</th><th>Siste kildeforsøk</th><th>Siste vellykkede kildehenting</th><th>Forventet rytme</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($externalDataStatus as $item)
            <tr class="{{ $item['status'] === 'Data mangler' ? 'table-danger' : ($item['status'] === 'Brukbare reservedata' ? 'table-warning' : '') }}">
                <td><strong>{{ $item['service'] }}</strong>@if ($item['prison'])<br><small class="text-muted">{{ $item['prison'] }}</small>@endif</td>
                <td>{{ $item['last_attempt_at'] ? $item['last_attempt_at']->format('d.m.Y H:i') : 'Ikke registrert' }}</td>
                <td>{{ $item['last_success_at'] ? $item['last_success_at']->format('d.m.Y H:i') : 'Ikke registrert' }}</td>
                <td><small>{{ $item['cadence'] }}</small></td>
                <td><strong>{{ $item['status'] }}</strong><br><small>{{ $item['detail'] }}</small>
                    @if (isset($item['reserveYear']))
                        @include('admin.partials.prayer-reserve', ['year' => $item['reserveYear']])
                    @endif
                    @if (isset($item['v3']))
                        <div class="mt-2"><strong>IRN v3 · {{ $item['v3']['active'] ? 'Aktivert' : 'Kontroll før aktivering' }} · metode {{ $item['v3']['method'] }}</strong>
                        @forelse ($item['v3']['months'] as $v3month)
                            <div>{{ $v3month->year }}-{{ str_pad($v3month->month, 2, '0', STR_PAD_LEFT) }} · {{ $v3month->days }} dager · kontroll {{ $v3month->last_checked_at ?? 'ikke utført' }} · endret {{ $v3month->last_changed_at ?? 'ikke registrert' }} · korrigeringer {{ $v3month->corrections }}@if ($v3month->last_error) · kildefeil: {{ $v3month->last_error }}@endif</div>
                        @empty <div>Ingen lagrede v3-måneder.</div> @endforelse
                        </div>
                    @endif
                    @foreach ($item['months'] ?? [] as $month)
                        <div class="mt-2">
                            <strong>{{ $month['period'] }} · {{ $month['state'] }}</strong>
                            <br>Valgt kilde: {{ $month['source'] ?? 'Ingen' }}
                            @if ($month['checked'])<br>Kontrollert {{ $month['checked'] }}@endif
                            <br>{{ $month['covered'] }} av {{ $month['total'] }} komplette dager
                            <br>IRN · Siste komplette oppdatering {{ $month['updated'] ?? 'ukjent' }}
                            @if ($month['error'])<br>IRN: {{ $month['error'] }}@endif
                            @if ($month['reserve'])<br>{{ $month['reserve'] }}@endif
                            @if ($month['comparison'])
                                <div @if (! $month['printable']) role="alert" class="alert alert-danger" @endif>
                                    {{ $month['comparison'] }}
                                </div>
                            @endif
                        </div>
                    @endforeach
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
