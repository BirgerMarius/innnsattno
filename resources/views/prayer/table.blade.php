<table>

<tr>
    <th>Dato</th>
    <th>Fajr</th>
    <th>Dhuhr</th>
    <th>Asr</th>
    <th>Maghrib</th>
    <th>Isha</th>
</tr>

@foreach($days as $day)

<tr>
    <td>{{ $day['date'] }}</td>
    <td>{{ $day['fajr'] ?? 'Mangler' }}</td>
    <td>{{ $day['duhr'] ?? 'Mangler' }}</td>
    <td>{{ $day['asr'] ?? 'Mangler' }}</td>
    <td>{{ $day['maghrib'] ?? 'Mangler' }}</td>
    <td>{{ $day['isha'] ?? 'Mangler' }}</td>
</tr>

@endforeach

</table>
