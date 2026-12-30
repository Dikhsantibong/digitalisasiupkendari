import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Download, FileSpreadsheet, Plus, Printer, RotateCcw, Save, Trash2 } from 'lucide-react';
import { Fragment, useState } from 'react';
import { MobileTimelineForm, TimelineField, YEAR_MONTH_DAYS } from '@/components/mobile/timeline-form';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useDragCells } from '@/hooks/use-drag-cells';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import type { StyleSpec } from '@/lib/jadwal-excel';
import { buildDocumentHeader, createSheet, downloadWorkbook, paintSheet, setColWidths, SPECS, XLSX_COLORS } from '@/lib/jadwal-excel';
import { DONE_MARK } from '@/lib/jadwal-mark';
import { dashboard } from '@/routes';
import jadwal from '@/routes/operasi/jadwal';
import dataTeknis from '@/routes/operasi/jadwal/pembuatan-data-teknis';
import type { IdName } from '@/types';

type ServerRow = { id: number | null; nama: string; pic: string; months: Record<string, string>; realisasi?: Record<string, string> };
type Row = ServerRow & { _key: number };

type Props = {
    unit: { id: number; name: string };
    filters: { unit_id: number; year: number };
    options: { units: IdName[]; years: number[] };
    rows: ServerRow[];
    can_write: boolean;
};

const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'];
const PRINT_CSS = `@media print { @page { size:A4 landscape; margin:8mm; } body *{visibility:hidden!important;} .print-container,.print-container *{visibility:visible!important;} .print-container{position:absolute!important;left:0!important;top:0!important;width:100%!important;} .no-print{display:none!important;} .p-table th,.p-table td{border:1px solid #000!important;font-size:8px!important;} .p-th{background:#ea7315!important;color:#fff!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;} .p-done{background:#cbd5e1!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;} }`;
const hydrate = (rows: ServerRow[]): Row[] => rows.map((r, i) => ({ ...r, _key: i, months: { ...r.months }, realisasi: { ...(r.realisasi ?? {}) } }));

export default function DataTeknisPage({ unit, filters, options, rows: initial, can_write }: Props) {
    const [rows, setRows] = useState<Row[]>(() => hydrate(initial));
    const compact = useCompactLayout();
    const [mobileEditing, setMobileEditing] = useState(false);
    const [currentMonth] = useState(() => new Date().getMonth() + 1);
    const [nextKey, setNextKey] = useState(initial.length);
    const [dirty, setDirty] = useState(false);
    const dragCell = useDragCells(can_write);
    const [saving, setSaving] = useState(false);

    const sig = `${filters.unit_id}-${filters.year}`;
    const [last, setLast] = useState(sig);

    if (last !== sig) {
 setLast(sig); setRows(hydrate(initial)); setNextKey(initial.length); setDirty(false); 
}

    const visit = (p: Partial<Props['filters']>) => router.get(dataTeknis.index().url, { ...filters, ...p }, { preserveState: true, preserveScroll: true, replace: true });
    const toggle = (key: number, m: number, field: 'months' | 'realisasi' = 'months') => {
 if (!can_write) {
return;
}

 setRows((p) => p.map((r) => {
 if (r._key !== key) {
return r;
}

 const mm = { ...(r[field] ?? {}) };

 if (mm[String(m)]) {
delete mm[String(m)];
} else {
mm[String(m)] = '1';
}

 return { ...r, [field]: mm }; 
})); setDirty(true); 
};
    const setField = (key: number, f: 'nama' | 'pic', v: string) => {
 setRows((p) => p.map((r) => (r._key === key ? { ...r, [f]: v } : r))); setDirty(true); 
};
    const addRow = () => {
 setRows((p) => [...p, { _key: nextKey, id: null, nama: '', pic: '', months: {}, realisasi: {} }]); setNextKey((k) => k + 1); setDirty(true); 
};
    const remove = (key: number) => {
 setRows((p) => p.filter((r) => r._key !== key)); setDirty(true); 
};
    const reset = () => {
 setRows(hydrate(initial)); setDirty(false); 
};
    const jumlahOf = (r: Row, field: 'months' | 'realisasi' = 'months') => Object.values(r[field] ?? {}).filter((v) => String(v).trim() !== '').length;
    const save = () => {
 if (!can_write) {
return;
}

 setSaving(true); router.post(dataTeknis.store().url, { unit_id: filters.unit_id, year: filters.year, rows: rows.map((r) => ({ id: r.id, nama: r.nama, pic: r.pic, months: r.months, realisasi: r.realisasi ?? {} })) }, { preserveScroll: true, onSuccess: () => setDirty(false), onFinish: () => setSaving(false) }); 
};

    const handleExcel = async () => {
        const H: (string | number)[][] = [[], [], [], []];
        H.push(['NO', 'DATA TEKNIS', 'PIC PEMBUAT', ...MONTHS, 'JUMLAH']);
        rows.forEach((r, i) => H.push([i + 1, r.nama, r.pic, ...MONTHS.map((_, mi) => (r.months[String(mi + 1)] ? 1 : '')), jumlahOf(r)]));
        const { workbook, worksheet: ws } = createSheet('Data_Teknis', H);
        const mStart = 3; const mEnd = 14; const totalCols = 16;
        const done: StyleSpec = { fill: XLSX_COLORS.slate, bold: true, align: 'center', valign: 'center', border: true };
        paintSheet(ws, H.length, totalCols, (r, c) => {
            if (r < 4) {
return null;
}

            if (r === 4) {
return SPECS.headerOrange;
}

            if (c === 1 || c === 2) {
return SPECS.cellLeft;
}

            if (c >= mStart && c <= mEnd) {
return H[r]?.[c] === 1 ? done : SPECS.cell;
}

            return { ...SPECS.cell, bold: true };
        });
        const colWidths = [5, 42, 16, ...Array(12).fill(4), 8];
        setColWidths(ws, colWidths);
        await buildDocumentHeader({ workbook, worksheet: ws }, { totalCols, colWidths, titleLines: ['JASA PENDUKUNG TEKNIS 11 & 6 SITE - KIT', `LAPORAN PROJECT — ${unit.name.toUpperCase()}`, 'JADWAL PEMBUATAN DATA TEKNIS'], barTitle: `JADWAL PEMBUATAN DATA TEKNIS PEMBANGKIT — TAHUN ${filters.year}` });
        await downloadWorkbook(workbook, `Jadwal_Pembuatan_Data_Teknis_${unit.name.replace(/\s+/g, '_')}_${filters.year}.xlsx`);
    };

    const th = 'p-th border border-black bg-[#ea7315] p-1 text-center text-[10px] font-bold text-white';

    return (
        <>
            <Head title={`Jadwal Pembuatan Data Teknis — ${unit.name}`} />
            <style>{PRINT_CSS}</style>
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="no-print flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-3">
                        <Button variant="outline" size="icon" onClick={() => router.get(jadwal.index().url)}><ArrowLeft className="size-4" /></Button>
                        <div><div className="flex items-center gap-2"><h1 className="text-xl font-bold text-foreground">Jadwal Pembuatan Data Teknis Pembangkit</h1><Badge variant="outline" className="border-primary/30 bg-primary/10 text-primary">{unit.name}</Badge></div><p className="text-xs text-muted-foreground">Klik atau geser pada sel bulan untuk menandai target pembuatan dokumen. JUMLAH = total bulan terisi.</p></div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {dirty && <Button variant="outline" size="sm" onClick={reset} disabled={saving} className="gap-1.5 text-xs text-muted-foreground"><RotateCcw className="size-3.5" />Reset</Button>}
                        {can_write && <><Button variant="outline" size="sm" onClick={addRow} className="gap-1.5 text-xs"><Plus className="size-3.5" />Tambah Data</Button><Button size="sm" onClick={save} disabled={saving || !dirty} className="gap-1.5 text-xs"><Save className="size-3.5" />{saving ? 'Menyimpan…' : 'Simpan'}</Button></>}
                        <Button variant="outline" size="sm" onClick={handleExcel} className="gap-1.5 text-xs"><FileSpreadsheet className="size-3.5 text-emerald-600" />Excel</Button>
                        <a href={`${dataTeknis.pdf().url}?unit_id=${filters.unit_id}&year=${filters.year}`} target="_blank" rel="noreferrer"><Button variant="outline" size="sm" className="gap-1.5 text-xs"><Download className="size-3.5 text-rose-600" />PDF</Button></a>
                        <Button variant="outline" size="sm" onClick={() => window.print()} className="gap-1.5 text-xs"><Printer className="size-3.5" />Cetak</Button>
                    </div>
                </div>

                <div className="no-print flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3 shadow-xs">
                    <OperasiSelect label="Unit" value={String(filters.unit_id)} onChange={(v) => visit({ unit_id: Number(v) })} options={options.units.map((u) => ({ value: String(u.id), label: u.name }))} />
                    <OperasiSelect label="Tahun" value={String(filters.year)} onChange={(v) => visit({ year: Number(v) })} options={options.years.map((y) => ({ value: String(y), label: String(y) }))} />
                </div>

                <div className="print-container rounded-md border border-border bg-card">
                    <div className="border-b border-border p-3">
                        <div className="grid grid-cols-12 items-stretch border border-black dark:border-border">
                            <div className="col-span-3 flex items-center justify-center border-r border-black p-2 dark:border-border">
                                <img src="/logo/sidebar-logo.png" alt="PLN" className="max-h-11 object-contain" onError={(e) => {
 (e.target as HTMLElement).style.display = 'none'; 
}} />
                            </div>
                            <div className="col-span-6 flex flex-col justify-center p-2 text-center">
                                <div className="text-xs font-bold text-foreground uppercase">JASA PENDUKUNG TEKNIS 11 &amp; 6 SITE - KIT</div>
                                <div className="text-[11px] font-semibold text-foreground uppercase">LAPORAN PROJECT — {unit.name.toUpperCase()}</div>
                                <div className="text-[11px] font-bold text-foreground uppercase">JADWAL PEMBUATAN DATA TEKNIS PEMBANGKIT — TAHUN {filters.year}</div>
                            </div>
                            <div className="col-span-3 flex items-center justify-center border-l border-black p-2 dark:border-border">
                                <img src="/logo/mkp.jpg" alt="MKP" className="max-h-11 object-contain" onError={(e) => {
 (e.target as HTMLElement).style.display = 'none'; 
}} />
                            </div>
                        </div>
                    </div>
                    {compact ? (
                        <div className="p-3">
                            <MobileTimelineForm<Row>
                                days={YEAR_MONTH_DAYS}
                                rows={rows}
                                rowKey={(row) => row._key}
                                title={(row) => row.nama || 'Baris baru'}

                                categories={[{ key: 'months', label: 'Rencana', onClass: 'border-slate-500 bg-slate-300 text-black' }, { key: 'realisasi', label: 'Realisasi', onClass: 'border-emerald-700 bg-emerald-600 text-white' }]}
                                isOn={(row, category, month) => !!row[category as 'months' | 'realisasi']?.[String(month)]}
                                onToggle={(row, category, month) => toggle(row._key, month, category as 'months' | 'realisasi')}
                                details={(row) => (
                                    <>
                                        <TimelineField label="Nama" value={row.nama} onChange={(v) => setField(row._key, 'nama', v)} readOnly={!can_write} />
                                        <TimelineField label="PIC" value={row.pic} onChange={(v) => setField(row._key, 'pic', v)} readOnly={!can_write} />
                                    </>
                                )}
                                summary={(row) => `PIC ${row.pic || '-'} · REN ${jumlahOf(row, 'months')} · REAL ${jumlahOf(row, 'realisasi')} bln`}
                                dayLabel={(month) => `Bulan ${month.dow} ${filters.year}`}
                                initialDay={currentMonth}
                                onRemove={(row) => remove(row._key)}
                                readOnly={!can_write}
                                editing={mobileEditing}
                                onEditingChange={setMobileEditing}
                                empty="Belum ada dokumen."
                            />
                        </div>
                    ) : (
                    <div className="overflow-x-auto">
                    <table className="excel-sheet p-table w-full border-collapse text-xs">
                        <thead>
                            <tr>
                                <th rowSpan={2} className={`${th} w-10`}>No</th>
                                <th rowSpan={2} className={`${th} min-w-64 whitespace-normal text-left`}>Data Teknis</th>
                                <th rowSpan={2} className={`${th} min-w-32 whitespace-normal`}>PIC Pembuat</th>
                                <th rowSpan={2} className={`${th} w-14`}>Status</th>
                                <th colSpan={12} className={th}>Bulan</th>
                                <th rowSpan={2} className={th}>Jumlah</th>
                                {can_write && <th rowSpan={2} className={`${th} no-print`}>Aksi</th>}
                            </tr>
                            <tr>{MONTHS.map((m) => <th key={m} className={`${th} w-8`}>{m}</th>)}</tr>
                        </thead>
                        <tbody>
                            <tr className="bg-[#ea7315]/10"><td colSpan={can_write ? 17 : 16} className="border border-black p-1 text-left text-xs font-bold uppercase">A. Pembuatan Data Teknis</td></tr>
                            {rows.map((r, i) => (
                                <Fragment key={r._key}>
                                <tr className="hover:bg-muted/10">
                                    <td rowSpan={2} className="border border-black p-1 text-center">{i + 1}</td>
                                    <td rowSpan={2} className="min-w-64 border border-black p-1 text-left align-middle whitespace-normal"><AutoWrapCellInput value={r.nama} onChange={(val) => setField(r._key, 'nama', val)} placeholder="Nama data teknis…" readOnly={!can_write} /></td>
                                    <td rowSpan={2} className="min-w-32 border border-black p-1 text-center align-middle whitespace-normal"><AutoWrapCellInput value={r.pic} onChange={(val) => setField(r._key, 'pic', val)} className="text-center" readOnly={!can_write} /></td>
                                    <td className="border border-black bg-muted/20 p-1 text-center text-[10px] font-bold">REN</td>
                                    {MONTHS.map((_, mi) => {
 const m = mi + 1; const on = !!r.months[String(m)];

 return <td key={m} {...dragCell({
                                            value: on,
                                            next: !on,
                                            group: 'rencana',
                                            apply: () => toggle(r._key, m),
                                        })} className={`border border-black text-center text-[11px] font-bold select-none ${on ? 'p-done bg-slate-300 dark:bg-slate-600' : 'hover:bg-muted/40'} ${can_write ? 'cursor-pointer' : ''}`}>{on ? DONE_MARK : ''}</td>; 
})}
                                    <td className="border border-black p-1 text-center font-extrabold">{jumlahOf(r)}</td>
                                    {can_write && <td rowSpan={2} className="no-print border border-black p-0 text-center"><Button variant="ghost" size="icon" className="size-6 text-muted-foreground hover:text-destructive" onClick={() => remove(r._key)}><Trash2 className="size-3.5" /></Button></td>}
                                </tr>
                                <tr className="hover:bg-muted/10">
                                    <td className="border border-black bg-emerald-50/70 p-1 text-center text-[10px] font-bold text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">REAL</td>
                                    {MONTHS.map((_, mi) => {
                                        const m = mi + 1;
                                        const onReal = !!(r.realisasi ?? {})[String(m)];

                                        return <td key={`real-${m}`} {...dragCell({
                                            value: onReal,
                                            next: !onReal,
                                            group: 'realisasi',
                                            apply: () => toggle(r._key, m, 'realisasi'),
                                        })} className={`border border-black text-center text-[11px] font-bold select-none ${onReal ? 'bg-emerald-100 text-emerald-950 dark:bg-emerald-900/60 dark:text-emerald-100' : 'hover:bg-muted/40'} ${can_write ? 'cursor-pointer' : ''}`}>{onReal ? DONE_MARK : ''}</td>;
                                    })}
                                    <td className="border border-black bg-emerald-50/70 p-1 text-center font-extrabold text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">{jumlahOf(r, 'realisasi')}</td>
                                </tr>
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                    </div>
                    )}
                </div>
            </div>
        </>
    );
}

DataTeknisPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Jadwal Operasi', href: jadwal.index() },
        { title: 'Jadwal Pembuatan Data Teknis', href: dataTeknis.index() },
    ],
};
