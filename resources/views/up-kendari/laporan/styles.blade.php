{{-- Laporan CBM, PDM & Maturity Level styles: the shared look of the Laporan
     Project (cover, kop, daftar isi, resume statistik) plus its own cover text
     and daftar isi levels. Each table brings its own scoped styles. --}}
@include('pdm.laporan.styles')
.upk-cover-period { margin-top: 14px; font-size: 15pt; font-weight: bold; color: #0b2545; letter-spacing: 1px; }
.upk-cover-team { margin: 20mm auto 0; width: 118mm; border: 2px solid #0284c7; border-radius: 16px; background: #ffffff; padding: 14px 22px; text-align: left; color: #0b2545; }
.upk-cover-team .judul { font-size: 11pt; font-weight: bold; margin-bottom: 6px; }
.upk-cover-team table { width: 100%; border-collapse: collapse; }
.upk-cover-team td { padding: 3px 0; font-size: 11pt; vertical-align: top; }
.upk-cover-team td.no { width: 26px; }
.upk-toc-1 { padding-left: 14px !important; }
.upk-toc-2 { padding-left: 30px !important; }
.upk-section-title { font-weight: bold; font-size: 9.5pt; margin: 0 0 4px; }
.upk-toc td { padding: 2.2px 4px; font-size: 8.5pt; }
