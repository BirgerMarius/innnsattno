@if(count($candidates) === 1)
    <span>{{ $channel }} viser sannsynligvis {{ $candidates[0]['homeTeam'] }} – {{ $candidates[0]['awayTeam'] }} · Avspark {{ $candidates[0]['startsAt']->format('H.i') }}</span>
@elseif(count($candidates) > 1)
    <span>Mulige kamper: @foreach($candidates as $candidate){{ $candidate['homeTeam'] }} – {{ $candidate['awayTeam'] }} · Avspark {{ $candidate['startsAt']->format('H.i') }}@if(! $loop->last); @endif @endforeach</span>
@endif
