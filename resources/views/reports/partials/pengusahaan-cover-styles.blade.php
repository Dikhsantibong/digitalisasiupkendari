/* Sampul Laporan Operasi, Pemeliharaan & K3 (reports/partials/pengusahaan-cover): a full A4 page with its
   artwork (images/laporan/sampul.svg) behind the text. $bleed = minus the @page margins of the report it is in. */
.pc-cover { position: relative; width: 210mm; height: 297mm; margin: {{ $bleed }}; padding: 0; overflow: hidden; box-sizing: border-box; background: #ffffff; color: #ffffff; }
.pc-cover, .pc-cover * { font-family: Helvetica, Arial, sans-serif; }
.pc-photo-frame { position: absolute; left: 0; top: 0; width: 211mm; height: 298mm; z-index: 1; }
.pc-photo { display: block; width: 211mm; height: 298mm; max-width: none; }
.pc-header { position: absolute; z-index: 2; left: 12.5mm; top: 19mm; width: 177.5mm; border-collapse: collapse; border: none; }
.pc-cover .pc-header td { border: none; padding: 0; vertical-align: middle; color: #0b3b54; }
.pc-logo-left { text-align: left; }
.pc-logo-left img { width: 85mm; height: 21.8mm; max-width: none; }
.pc-logo-right { text-align: right; }
.pc-logo-right img { width: 18.4mm; height: 17mm; max-width: none; }
.pc-title-box { position: absolute; z-index: 2; left: 20mm; top: 104mm; width: 140mm; text-align: left; }
.pc-title { margin: 0; padding: 0; font-size: 38pt; font-weight: bold; line-height: 1.1; letter-spacing: 0; color: #ffffff; }
.pc-subtitle { margin-top: 5mm; font-size: 14pt; font-weight: normal; line-height: 1.3; color: #9fdcf6; }
.pc-period-box { position: absolute; z-index: 2; left: 20mm; top: 220mm; width: 170mm; text-align: left; }
.pc-period { font-size: 17pt; font-weight: bold; line-height: 1.2; color: #ffffff; }
.pc-org { position: absolute; z-index: 2; left: 20mm; top: 233mm; width: 170mm; padding-top: 6mm; border-top: 0.3mm solid #4b7b92; text-align: left; }
.pc-company { font-size: 12pt; font-weight: bold; line-height: 1.3; }
.pc-parent, .pc-unit { margin-top: 1mm; font-size: 9.5pt; line-height: 1.3; }
.pc-org .pc-company { color: #ffffff; }
.pc-org .pc-parent, .pc-org .pc-unit { color: #cfe6f0; }
/* Editor only: no @page there, so no bleed. The read view (document-sections.ts) and the Excel (report-layout-workbook.ts) do the same. */
.mce-content-body .pc-cover { margin: 0 auto 24px; }
