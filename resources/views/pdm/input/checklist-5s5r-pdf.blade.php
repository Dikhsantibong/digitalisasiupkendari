{{-- PDF (A4 landscape) Input PdM "Laporan Inspeksi Checklist 5S5R" — definisi: App\Support\PdmForms\Checklist5s5rForm. --}}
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

        @include('pdm.input.partials.form-fields', ['position' => 'header', 'document' => $doc])

        <div class="field-group">B. PENILAIAN 5S5R</div>
        @foreach($form->sections() as $section)
            @include('pdm.input.partials.form-section', ['section' => $section, 'document' => $doc])
        @endforeach

        @if($summary = $doc['summary'])
            <table class="grid th-orange" style="width: 55%; margin-top: 10px;">
                <thead>
                    <tr>
                        @foreach($summary['columns'] as $label)
                            <th>{{ strtoupper($label) }}</th>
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
