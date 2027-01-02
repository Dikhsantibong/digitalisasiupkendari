{{-- The mesin patrolled and their P0 - P5 code per date (read from the Jadwal P0 - P5). --}}
@foreach($machines as $machine)
    <tr>
        <td style="text-align: left; padding-left: 6px; font-weight: bold;">{{ $machine['name'] }}</td>
        <td>P0 - P5</td>
        @foreach($days as $day)
            @php $code = $machine['days'][(string) $day['day']] ?? null; @endphp
            @if($code !== null)
                <td style="background-color: #dbeafe; color: #000000; font-weight: bold;">{{ $code }}</td>
            @else
                <td class="{{ $day['is_red'] ? 'td-red' : '' }}"></td>
            @endif
        @endforeach
        @if($loop->first)
            <td rowspan="{{ count($machines) }}" colspan="4">Sesuai Jadwal P0 - P5</td>
        @endif
    </tr>
@endforeach
