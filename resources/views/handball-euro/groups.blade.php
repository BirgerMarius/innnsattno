@forelse($data['groups'] as $group)
<section class="em-group"><h3>{{ $group['name'] }}</h3><table><thead><tr><th>Lag</th><th>K</th><th>Mål</th><th>Poeng</th></tr></thead><tbody>@foreach($group['rows'] as $row)<tr class="{{ $row['name'] === 'Norge' ? 'norway' : '' }}"><td>{{ $row['rank'] }}. {{ $row['name'] }}</td><td>{{ $row['played'] }}</td><td>{{ $row['goalsFor'] }}–{{ $row['goalsAgainst'] }}</td><td>{{ $row['points'] }}</td></tr>@endforeach</tbody></table></section>
@empty<p>Tabeller er ikke tilgjengelige ennå.</p>@endforelse
