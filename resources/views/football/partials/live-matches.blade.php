@if(!empty($liveMatches) || !empty($otherMatches))
<style>.football-live-status{color:#176b46}@media print{.football-live-status{color:#000}}</style>
<section style="border:1px solid #adb5bd;border-radius:6px;padding:1rem;margin:1rem 0;break-inside:avoid">
@if(!empty($liveMatches))<h2>Pågående kamper</h2>
@foreach($liveMatches as $match)<div style="padding:.3rem 0;border-bottom:1px solid #ddd"><strong class="football-live-status">Pågår</strong> · {{ $match['dateLabel'] }} {{ $match['timeLabel'] }} · {{ $match['homeTeam'] }} – {{ $match['awayTeam'] }} @if($match['homeScore'] !== null && $match['awayScore'] !== null)<strong>{{ $match['homeScore'] }}–{{ $match['awayScore'] }}</strong>@endif</div>@endforeach
@endif
@if(!empty($otherMatches))<h2>Endrede kamper</h2>@foreach($otherMatches as $match)<div>{{ $match['dateLabel'] }} · {{ $match['homeTeam'] }} – {{ $match['awayTeam'] }} · <strong>{{ $match['statusLabel'] }}</strong></div>@endforeach @endif
<p><small>Sist oppdatert: {{ $lastUpdated ? $lastUpdated->format('d.m.Y H:i') : 'ukjent' }}</small></p>
</section>@endif
