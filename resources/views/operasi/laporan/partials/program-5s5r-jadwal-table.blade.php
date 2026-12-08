<table class="op-data">
    <thead>
        <tr>
            <th style="width: 24px;">No</th>
            <th>Pelaksana</th>
            <th style="width: 44px;">Target</th>
            <th style="width: 48px;">Rencana</th>
            <th style="width: 52px;">Realisasi</th>
            <th style="width: 48px;">Kinerja</th>
        </tr>
    </thead>
    <tbody>
        @foreach($jadwal as $idx => $row)
            <tr>
                <td class="c">{{ $idx + 1 }}</td>
                <td>{{ $row['pelaksana'] }}</td>
                <td class="c">{{ $row['target'] }}</td>
                <td class="c">{{ $row['rencana_count'] }}</td>
                <td class="c">{{ $row['realisasi_count'] }}</td>
                <td class="c">{{ $row['performance'] }}%</td>
            </tr>
        @endforeach
    </tbody>
</table>
