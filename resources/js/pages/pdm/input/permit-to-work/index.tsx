import { Head, router } from '@inertiajs/react';
import { Download, FileSpreadsheet, Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import { CompactField, MobileCompactRows } from '@/components/mobile/compact-rows';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import { PdmDocumentHeader } from '@/components/pdm/document-header';
import { PdmInputToolbar } from '@/components/pdm/input-toolbar';
import type { PdmInputFilters } from '@/components/pdm/input-toolbar';
import { PdmDesktopOnly } from '@/components/pdm/mobile-input';
import { AutoWrapCellInput } from '@/components/ui/auto-wrap-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmDiscard } from '@/lib/confirm-dialog';
import { downloadPermitToWorkWorkbook } from '@/lib/pdm-input-excel';
import { dashboard } from '@/routes';
import pdmInput from '@/routes/pdm/input';
import permitToWork from '@/routes/pdm/input/permit-to-work';
import type { IdName } from '@/types';

type Row = { id: number | null; no_urut: number; uraian: string; tanggal: string | null; status: 'open' | 'close' };

type Props = {
    unit: IdName;
    /** Kop dokumen, sama dengan kop PDF (App\Support\PdmInputKop). */
    kop_lines: string[];
    filters: PdmInputFilters;
    options: { units: IdName[]; years: number[] };
    rows: Row[];
    has_saved: boolean;
    can_write: boolean;
};

const cellInput = 'h-7 rounded-none border-0 bg-transparent px-1 text-xs shadow-none focus-visible:ring-1';

/** A row counts as a permit once it has an uraian or a date. */
const isFilled = (row: Row) => row.uraian.trim() !== '' || !!row.tanggal;

export default function PdmPermitToWorkInput({ unit, kop_lines, filters, options, rows: initialRows, has_saved, can_write }: Props) {
    const [rows, setRows] = useState<Row[]>(initialRows);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState(false);
    const compact = useCompactLayout();
    const [focus, setFocus] = useState<{ index: number; nonce: number } | null>(null);

    const periodLabel = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const query = { unit_id: filters.unit_id, month: filters.month, year: filters.year };
    const totalOpen = rows.filter((row) => isFilled(row) && row.status === 'open').length;
    const totalClose = rows.filter((row) => isFilled(row) && row.status === 'close').length;

    const visit = async (patch: Partial<PdmInputFilters>) => {
        if (dirty && !(await confirmDiscard())) {
            return;
        }

        router.get(permitToWork.index().url, { ...filters, ...patch }, { preserveScroll: true });
    };

    const update = (index: number, patch: Partial<Row>) => {
        setRows((current) => current.map((row, i) => (i === index ? { ...row, ...patch } : row)));
        setDirty(true);
    };

    const addRow = () => {
        setFocus({ index: rows.length, nonce: (focus?.nonce ?? 0) + 1 });
        setRows((current) => [...current, { id: null, no_urut: current.length + 1, uraian: '', tanggal: null, status: 'open' }]);
        setDirty(true);
    };

    const removeRow = (index: number) => {
        setRows((current) =>
            current
                .filter((_, i) => i !== index)
                .map((row, i) => ({ ...row, no_urut: i + 1 })),
        );
        setDirty(true);
    };

    const save = (onSaved?: () => void) => {
        setSaving(true);
        router.post(
            permitToWork.store().url,
            { ...query, rows: rows.map(({ uraian, tanggal, status }) => ({ uraian, tanggal, status })) },
            { preserveScroll: true, onSuccess: () => {
                setDirty(false);
                onSaved?.();
            }, onFinish: () => setSaving(false) },
        );
    };

    const exportExcel = async () => {
        setExporting(true);

        try {
            await downloadPermitToWorkWorkbook(
                unit.name,
                periodLabel,
                rows.map((row) => ({ ...row, filled: isFilled(row) })),
                `Laporan_PTW_PdM_${unit.name.replace(/\s+/g, '_')}_${filters.month}_${filters.year}.xlsx`,
            );
        } catch {
            toast.error('Gagal membuat file Excel.');
        } finally {
            setExporting(false);
        }
    };

    return (
        <>
            <Head title="Laporan Permit to Work (PTW) Pembangkit" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Laporan Permit to Work (PTW) Pembangkit"
                    description={`Pencatatan izin kerja tim PdM dan status Open/Close — ${unit.name} · ${periodLabel}.`}
                    actions={
                        compact ? undefined : (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" onClick={() => router.get(pdmInput.index().url)}>Kembali</Button>
                            <Button variant="outline" onClick={exportExcel} disabled={exporting} className="gap-1.5">
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                {exporting ? 'Menyiapkan…' : 'Excel'}
                            </Button>
                            <Button variant="outline" onClick={() => window.open(permitToWork.pdf({ query }).url, '_blank')} className="gap-1.5">
                                <Download className="size-4 text-rose-600" />
                                PDF
                            </Button>
                            {can_write && (
                                <Button onClick={() => save()} disabled={saving || !dirty} className="gap-1.5">
                                    <Save className="size-4" />
                                    {saving ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            )}
                        </div>
                        )
                    }
                />

                <PdmInputToolbar filters={filters} options={options} onChange={visit} dirty={dirty} />

                <PdmDocumentHeader lines={kop_lines} period={periodLabel} />

                {!has_saved && <PdmDesktopOnly><p className="text-[13px] text-muted-foreground">Belum ada PTW tersimpan untuk periode ini. Baris tanpa uraian &amp; tanggal tidak ikut disimpan.</p></PdmDesktopOnly>}

                {compact ? (
                    <>
                        <p className="rounded-lg bg-muted/60 px-3 py-2 text-[12.5px]">
                            <span className="font-semibold">Total</span> Open {totalOpen} · Close {totalClose}
                        </p>
                        <MobileCompactRows
                            canWrite={can_write}
                            focus={focus}
                            onSave={(done) => save(done)}
                            saving={saving}
                            dirty={dirty}
                            formSubtitle={"Permit to Work"}
                            rows={rows.map((row, index) => ({
                                key: index,
                                index,
                                title: row.uraian || (row.tanggal ? 'Tanpa uraian' : 'Baris kosong — ketuk untuk mengisi'),
                                subtitle: isFilled(row) ? `${row.tanggal ?? 'Tanpa tanggal'} · ${row.status === 'open' ? 'Open' : 'Close'}` : undefined,
                                searchText: `${row.uraian} ${row.tanggal ?? ''}`,
                                empty: !isFilled(row),
                                badge: isFilled(row) && (
                                    <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10.5px] font-semibold ${row.status === 'open' ? 'bg-amber-500/15 text-amber-700' : 'bg-emerald-500/15 text-emerald-700'}`}>
                                        {row.status === 'open' ? 'OPEN' : 'CLOSE'}
                                    </span>
                                ),
                            }))}
                            renderEditor={(index) => (
                                <>
                                    <CompactField label="Uraian">
                                        <Input value={rows[index].uraian} onChange={(e) => update(index, { uraian: e.target.value })} disabled={!can_write} />
                                    </CompactField>
                                    <CompactField label="Tanggal">
                                        <Input type="date" value={rows[index].tanggal ?? ''} onChange={(e) => update(index, { tanggal: e.target.value || null })} disabled={!can_write} />
                                    </CompactField>
                                    <CompactField label="Status">
                                        <ChoiceChips options={['open', 'close']} labels={{ open: 'Open', close: 'Close' }} value={rows[index].status} onChange={(value) => value && update(index, { status: value as Row['status'] })} disabled={!can_write} />
                                    </CompactField>
                                </>
                            )}
                            onRemove={removeRow}
                        />
                    </>
                ) : (
                <div className="overflow-x-auto bg-card">
                    <table className="excel-sheet w-full min-w-[720px] border-collapse text-xs">
                        <thead className="bg-[#ed7d31] text-center text-[11px] font-semibold text-slate-900">
                            <tr>
                                <th colSpan={can_write ? 6 : 5} className="border border-slate-500 p-1 text-sm">LAPORAN PTW PEMBANGKIT</th>
                            </tr>
                            <tr>
                                <th rowSpan={2} className="w-12 border border-slate-500 p-1">NO</th>
                                <th rowSpan={2} className="border border-slate-500 p-1">URAIAN</th>
                                <th rowSpan={2} className="w-40 border border-slate-500 p-1">TANGGAL</th>
                                <th colSpan={2} className="border border-slate-500 p-1">STATUS</th>
                                {can_write && <th rowSpan={2} className="w-12 border border-slate-500 p-1">AKSI</th>}
                            </tr>
                            <tr>
                                <th className="w-24 border border-slate-500 p-1">OPEN</th>
                                <th className="w-24 border border-slate-500 p-1">CLOSE</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.length === 0 && (
                                <tr>
                                    <td colSpan={can_write ? 6 : 5} className="border border-border p-3 text-center text-muted-foreground">
                                        Belum ada baris data. Klik &quot;Tambah Baris&quot; untuk menambahkan.
                                    </td>
                                </tr>
                            )}
                            {rows.map((row, index) => (
                                <tr key={index} className="hover:bg-muted/30">
                                    <td className="border border-border p-1 text-center">{index + 1}</td>
                                    <td className="border border-border p-1 align-middle whitespace-normal">
                                        <AutoWrapCellInput value={row.uraian} onChange={(val) => update(index, { uraian: val })} readOnly={!can_write} />
                                    </td>
                                    <td className="border border-border p-0">
                                        <Input type="date" value={row.tanggal ?? ''} onChange={(e) => update(index, { tanggal: e.target.value || null })} className={`${cellInput} text-center`} disabled={!can_write} />
                                    </td>
                                    {(['open', 'close'] as const).map((status) => (
                                        <td key={status} className="border border-border p-0 text-center">
                                            <input
                                                type="radio"
                                                name={`status-${index}`}
                                                checked={row.status === status}
                                                onChange={() => update(index, { status })}
                                                disabled={!can_write}
                                                className="size-4 accent-primary"
                                                aria-label={status}
                                            />
                                        </td>
                                    ))}
                                    {can_write && (
                                        <td className="border border-border p-0 text-center">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7 text-muted-foreground hover:text-destructive"
                                                onClick={() => removeRow(index)}
                                                title="Hapus baris"
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            <tr className="bg-muted/50 font-semibold">
                                <td colSpan={3} className="border border-border p-1 text-center">TOTAL</td>
                                <td className="border border-border p-1 text-center">{totalOpen}</td>
                                <td className="border border-border p-1 text-center">{totalClose}</td>
                                {can_write && <td className="border border-border p-1" />}
                            </tr>
                        </tbody>
                    </table>
                </div>
                )}
                {compact && can_write && <div className="h-20" />}

                {can_write && !compact && (
                    <div>
                        <Button variant="outline" size="sm" onClick={addRow} className="gap-1.5">
                            <Plus className="size-4" />
                            Tambah Baris
                        </Button>
                    </div>
                )}
            </div>

            {compact && can_write && (
                <StickyActionBar>
                    <Button variant="outline" onClick={addRow} className="h-11 w-full gap-1.5">
                        <Plus className="size-4" />
                        Tambah
                    </Button>
                    <Button onClick={() => save()} disabled={saving || !dirty} className="h-11 w-full gap-1.5">
                        <Save className="size-4" />
                        {saving ? 'Menyimpan…' : dirty ? 'Simpan' : 'Tersimpan'}
                    </Button>
                </StickyActionBar>
            )}
        </>
    );
}

PdmPermitToWorkInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input PdM & Maturity Level', href: pdmInput.index() },
        { title: 'Laporan PTW', href: permitToWork.index() },
    ],
};
