{{-- PDF (A4 portrait) Input PdM "Patrol Check Predictive Maintenance (PdM)" — definisi: App\Support\PdmForms\PatrolCheckPdmForm. --}}
@extends('pdm.input.layouts.form')

@section('content')
    @foreach(($documents ?? [$document]) as $docIdx => $doc)
        @if($docIdx > 0)
            <div style="page-break-before: always;"></div>
            @include('pdm.input.partials.kop', ['theme' => $form->theme(), 'lines' => $form->kopLines($unit->name)])
            <div class="muted" style="margin-bottom: 4px;">
                Periode: {{ $periodLabel }}@if($machine) &nbsp;·&nbsp; Mesin: {{ $machine->name }}@endif
            </div>
        @endif

        @php
            $header = $doc['header'];
            $identitas = [
                'Unit' => $header['unit'] ?? '',
                'Hari/Tanggal' => \App\Support\PdmForms\PatrolCheckPdmForm::dayLabel($header['tanggal'] ?? null),
                'Waktu' => $header['waktu'] ?? '',
                'Tim Patrol' => $header['tim_patrol'] ?? '',
                'Pelaksana' => $header['pelaksana'] ?? '',
            ];
        @endphp

        <div class="field-group">A. Identitas Patrol</div>
        <table class="grid th-{{ $form->headerColor() }}" style="width: 55%;">
            <thead>
                <tr>
                    <th style="width: 38%;">Keterangan</th>
                    <th>Isi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($identitas as $label => $value)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        @foreach($form->sections() as $section)
            @include('pdm.input.partials.form-section', ['section' => $section, 'document' => $doc])
        @endforeach

        @if($summary = $doc['summary'])
            <div class="form-title">{{ $summary['title'] }}</div>
            <table class="grid th-{{ $form->headerColor() }}" style="width: 70%;">
                <thead>
                    <tr>
                        @foreach($summary['columns'] as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($summary['rows'] as $row)
                        <tr>
                            @foreach($row as $cell)
                                <td class="c">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @include('pdm.input.partials.form-boxes', ['document' => $doc])
    @endforeach
@endsection
