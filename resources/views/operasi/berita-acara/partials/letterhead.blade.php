{{-- Shared letterhead: ribbon kop + organisation + document box. Used as the banner
     above the spreadsheet editor and prepended to the spreadsheet-mode PDF, so
     the Excel mode shows the same header/logo as the text mode. --}}
@include('operasi.berita-acara.partials.kop', ['document' => $document, 'unitName' => $unitName ?? ''])
