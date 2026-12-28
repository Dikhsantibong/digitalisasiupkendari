{{-- Laporan Operasi: the same page, cover, kop and table styles as the Laporan K3. --}}
@include('k3.laporan.pengusahaan-styles')
<style>
    .ba-org { font-size: 10px; font-weight: bold; line-height: 1.35; }
    .ba-title { text-align: center; font-weight: bold; font-size: 11px; margin-top: 6px; }
    .ba-hr { border: 0; border-top: 1.5px solid #000; margin: 6px 0 10px; }
    /* The ribbon of the Berita Acara & TUG 9 starts at the paper's edge: the page margin of the report is 12 mm. */
    .kop-pita-gambar { margin-left: -12mm !important; }
    .op-p-toc-title { text-align: center; font-weight: bold; font-size: 15px; line-height: 1.5; margin: 14px 0 4px; }
    .op-p-toc-title span { font-size: 9.5px; font-weight: normal; }
    .op-p-toc { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    .op-p-toc td { border-bottom: 0.8px dotted #000; padding: 6px 4px 3px; }
    .op-p-toc tr.head td { font-weight: bold; border-bottom: 0; }
    .op-p-toc td.n { width: 8%; text-align: center; }
    .op-p-toc td.pg { width: 12%; text-align: right; }
    .op-p-toc td.pg a { color: #000; text-decoration: none; }
</style>
{{-- The chapters' own page styles, each scoped to its fragment (OperasiPengusahaanBook). --}}
@if (! empty($chapterCss))
    <style>{!! $chapterCss !!}</style>
@endif
