import { Head, router, useForm } from '@inertiajs/react';
import { FileText, Plus, Save, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { InputPageHeader } from '@/components/input-page-header';
import {
    K3InputExportButtons,
    K3MobilePdfButton,
} from '@/components/k3/input-export-buttons';
import {
    K3MobileFilterCard,
    K3MobileHeader,
} from '@/components/k3/mobile-page-shell';
import { MobileFormScreen } from '@/components/mobile/entry-flow';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import {
    OPERASI_MONTHS,
    OperasiSelect,
} from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { dashboard } from '@/routes';
import k3Input from '@/routes/k3/input';
import attachment from '@/routes/k3/input/attachment';
import type { IdName } from '@/types';

type Attachment = {
    id: number;
    title: string;
    category: string | null;
    url: string;
};

/** Evidence photo of a K3 input of the month (read-only, filled automatically). */
type EvidencePhoto = {
    title: string;
    category: string;
    url: string;
    source_url: string;
};

type Props = {
    filters: { unit_id: number; month: number; year: number };
    attachments: Attachment[];
    evidence: EvidencePhoto[];
    options: { units: IdName[]; years: number[] };
    can_write: boolean;
};

const isImage = (url: string) => /\.(jpe?g|png|webp)$/i.test(url.split('?')[0]);

/**
 * Foto eviden yang diunggah di input K3 bulan ini (CCTV, Fire Alarm, Hydrant,
 * Unsafe Action & Condition, Patroli Keamanan) — ikut otomatis ke Lampiran
 * (user, 2026-12-05). Diubah/dihapus dari halaman inputnya.
 */
function EvidenceGallery({
    evidence,
    compact,
}: {
    evidence: EvidencePhoto[];
    compact: boolean;
}) {
    return (
        <section className="flex flex-col gap-2">
            <div>
                <div
                    className={`font-semibold text-foreground ${compact ? 'text-[13px]' : 'text-sm'}`}
                >
                    Foto Eviden Otomatis ({evidence.length})
                </div>
                <div className="text-[11.5px] text-muted-foreground">
                    Diambil dari foto eviden yang diunggah di input K3 periode
                    ini. Ubah atau hapus foto dari halaman inputnya.
                </div>
            </div>
            {evidence.length === 0 ? (
                <div className="rounded-md border border-dashed border-border p-4 text-center text-xs text-muted-foreground">
                    Belum ada foto eviden di input K3 pada periode ini.
                </div>
            ) : (
                <div
                    className={`grid grid-cols-2 ${compact ? 'gap-2.5' : 'gap-3 md:grid-cols-4'}`}
                >
                    {evidence.map((photo, index) => (
                        <div
                            key={`${photo.url}-${index}`}
                            className="flex flex-col overflow-hidden rounded-md border border-border bg-card"
                        >
                            <a
                                href={photo.url}
                                target="_blank"
                                rel="noreferrer"
                                className="flex aspect-video items-center justify-center bg-muted"
                            >
                                {isImage(photo.url) ? (
                                    <img
                                        src={photo.url}
                                        alt={photo.title}
                                        loading="lazy"
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <FileText className="size-8 text-muted-foreground" />
                                )}
                            </a>
                            <div className="min-w-0 p-2">
                                <div className="truncate text-[12.5px] font-medium text-foreground">
                                    {photo.title}
                                </div>
                                <a
                                    href={photo.source_url}
                                    className="truncate text-[11px] text-primary hover:underline"
                                >
                                    {photo.category}
                                </a>
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

export default function K3Attachments({
    filters,
    attachments,
    evidence,
    options,
    can_write,
}: Props) {
    const compact = useCompactLayout();
    const fileRef = useRef<HTMLInputElement>(null);
    // Phone (user, 2026-11-27): the upload form on its own screen; Simpan uploads and returns to the list.
    const [uploadOpen, setUploadOpen] = useState(false);
    const form = useForm<{
        title: string;
        category: string;
        file: File | null;
    }>({
        title: '',
        category: '',
        file: null,
    });

    const visit = (patch: Partial<Props['filters']>) => {
        router.get(
            attachment.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            unit_id: filters.unit_id,
            month: filters.month,
            year: filters.year,
        }));
        form.post(attachment.store().url, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                setUploadOpen(false);

                if (fileRef.current) {
                    fileRef.current.value = '';
                }
            },
        });
    };

    if (compact) {
        return (
            <>
                <Head title="Input K3 — Lampiran" />
                <div className="flex flex-1 flex-col gap-3 p-3 pb-24">
                    <K3MobileHeader
                        title="Lampiran K3"
                        backHref={k3Input.index().url}
                    />

                    <K3MobileFilterCard
                        unitId={filters.unit_id}
                        units={options.units}
                        onUnitChange={(v) => visit({ unit_id: v })}
                        month={filters.month}
                        onMonthChange={(v) => visit({ month: v })}
                        year={filters.year}
                        years={options.years}
                        onYearChange={(v) => visit({ year: v })}
                    />

                    <div className="flex justify-end">
                        <K3MobilePdfButton
                            input="attachments"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                    </div>

                    {attachments.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada lampiran pada periode ini.
                        </div>
                    ) : (
                        <div className="grid grid-cols-2 gap-2.5">
                            {attachments.map((a) => (
                                <div
                                    key={a.id}
                                    className="list-rise flex flex-col overflow-hidden rounded-xl border border-border bg-card"
                                >
                                    <a
                                        href={a.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="flex aspect-video items-center justify-center bg-muted"
                                    >
                                        {isImage(a.url) ? (
                                            <img
                                                src={a.url}
                                                alt={a.title}
                                                className="size-full object-cover"
                                            />
                                        ) : (
                                            <FileText className="size-8 text-muted-foreground" />
                                        )}
                                    </a>
                                    <div className="flex items-start justify-between gap-2 p-2">
                                        <div className="min-w-0">
                                            <div className="truncate text-[12.5px] font-medium text-foreground">
                                                {a.title}
                                            </div>
                                            {a.category && (
                                                <div className="truncate text-[11px] text-muted-foreground">
                                                    {a.category}
                                                </div>
                                            )}
                                        </div>
                                        {can_write && (
                                            <ConfirmDeleteDialog
                                                action={attachment.destroy.form(
                                                    a.id,
                                                )}
                                                title="Hapus lampiran?"
                                                description="Berkas akan dihapus permanen dari storage."
                                                trigger={
                                                    <button
                                                        type="button"
                                                        aria-label="Hapus"
                                                        className="p-1 text-destructive"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                }
                                            />
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    <EvidenceGallery evidence={evidence} compact />
                </div>

                {can_write && (
                    <StickyActionBar>
                        <Button
                            size="lg"
                            variant="outline"
                            onClick={() => setUploadOpen(true)}
                        >
                            <Plus className="size-4" />
                            Tambah
                        </Button>
                        <Button size="lg" disabled>
                            <Save className="size-4" />
                            Tersimpan
                        </Button>
                    </StickyActionBar>
                )}

                {uploadOpen && can_write && (
                    <MobileFormScreen
                        title="Unggah lampiran"
                        subtitle="Lampiran K3"
                        onBack={() => setUploadOpen(false)}
                        formId="k3-attachment-form"
                        saving={form.processing}
                        saveLabel="Unggah"
                    >
                        <form
                            id="k3-attachment-form"
                            onSubmit={submit}
                            className="flex flex-col gap-2.5"
                        >
                            <div className="grid grid-cols-2 gap-2.5">
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Judul
                                    <Input
                                        value={form.data.title}
                                        onChange={(e) =>
                                            form.setData(
                                                'title',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        className="h-9 text-xs"
                                    />
                                    {form.errors.title && (
                                        <span className="text-[11px] text-destructive">
                                            {form.errors.title}
                                        </span>
                                    )}
                                </label>
                                <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                    Kategori
                                    <Input
                                        value={form.data.category}
                                        onChange={(e) =>
                                            form.setData(
                                                'category',
                                                e.target.value,
                                            )
                                        }
                                        className="h-9 text-xs"
                                    />
                                </label>
                            </div>
                            <label className="flex flex-col gap-1 text-[12px] text-muted-foreground">
                                Berkas (JPG/PNG/PDF, maks 10MB)
                                <Input
                                    ref={fileRef}
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                                    onChange={(e) =>
                                        form.setData(
                                            'file',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                    required
                                    className="h-9 text-xs"
                                />
                                {form.errors.file && (
                                    <span className="text-[11px] text-destructive">
                                        {form.errors.file}
                                    </span>
                                )}
                            </label>
                        </form>
                    </MobileFormScreen>
                )}
            </>
        );
    }

    return (
        <>
            <Head title="Input K3 — Lampiran" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <InputPageHeader
                    back={k3Input.index()}
                    backLabel="Kembali ke Input Laporan Project"
                    title="Lampiran K3"
                    unit={
                        options.units.find((u) => u.id === filters.unit_id)
                            ?.name
                    }
                    period={`${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`}
                    hint="Unggah berkas JPG, PNG, atau PDF, maksimal 10 MB."
                    actions={
                        <K3InputExportButtons
                            input="attachments"
                            query={{
                                unit_id: filters.unit_id,
                                month: filters.month,
                                year: filters.year,
                            }}
                        />
                    }
                />

                <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                    <OperasiSelect
                        label="Unit"
                        value={String(filters.unit_id)}
                        onChange={(value) => visit({ unit_id: Number(value) })}
                        options={options.units.map((u) => ({
                            value: String(u.id),
                            label: u.name,
                        }))}
                    />
                    <OperasiSelect
                        label="Bulan"
                        value={String(filters.month)}
                        onChange={(value) => visit({ month: Number(value) })}
                        options={OPERASI_MONTHS.map((label, index) => ({
                            value: String(index + 1),
                            label,
                        }))}
                    />
                    <OperasiSelect
                        label="Tahun"
                        value={String(filters.year)}
                        onChange={(value) => visit({ year: Number(value) })}
                        options={options.years.map((y) => ({
                            value: String(y),
                            label: String(y),
                        }))}
                    />
                </div>

                {can_write && (
                    <form
                        onSubmit={submit}
                        className="grid gap-3 rounded-md border border-border bg-card p-3 md:grid-cols-4"
                    >
                        <label className="flex flex-col gap-1 text-[13px]">
                            <span className="text-muted-foreground">Judul</span>
                            <Input
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                                required
                            />
                            {form.errors.title && (
                                <span className="text-[12px] text-destructive">
                                    {form.errors.title}
                                </span>
                            )}
                        </label>
                        <label className="flex flex-col gap-1 text-[13px]">
                            <span className="text-muted-foreground">
                                Kategori
                            </span>
                            <Input
                                value={form.data.category}
                                onChange={(e) =>
                                    form.setData('category', e.target.value)
                                }
                            />
                        </label>
                        <label className="flex flex-col gap-1 text-[13px]">
                            <span className="text-muted-foreground">
                                Berkas
                            </span>
                            <Input
                                ref={fileRef}
                                type="file"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                onChange={(e) =>
                                    form.setData(
                                        'file',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                                required
                            />
                            {form.errors.file && (
                                <span className="text-[12px] text-destructive">
                                    {form.errors.file}
                                </span>
                            )}
                        </label>
                        <div className="flex items-end">
                            <Button type="submit" disabled={form.processing}>
                                <Upload className="size-4" />
                                {form.processing ? 'Mengunggah…' : 'Unggah'}
                            </Button>
                        </div>
                    </form>
                )}

                {attachments.length === 0 ? (
                    <div className="rounded-md border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        Belum ada lampiran pada periode ini.
                    </div>
                ) : (
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                        {attachments.map((a) => (
                            <div
                                key={a.id}
                                className="flex flex-col overflow-hidden rounded-md border border-border bg-card"
                            >
                                <a
                                    href={a.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex aspect-video items-center justify-center bg-muted"
                                >
                                    {isImage(a.url) ? (
                                        <img
                                            src={a.url}
                                            alt={a.title}
                                            className="size-full object-cover"
                                        />
                                    ) : (
                                        <FileText className="size-10 text-muted-foreground" />
                                    )}
                                </a>
                                <div className="flex items-start justify-between gap-2 p-2">
                                    <div className="min-w-0">
                                        <div className="truncate text-[13px] font-medium text-foreground">
                                            {a.title}
                                        </div>
                                        {a.category && (
                                            <div className="truncate text-[12px] text-muted-foreground">
                                                {a.category}
                                            </div>
                                        )}
                                    </div>
                                    {can_write && (
                                        <ConfirmDeleteDialog
                                            action={attachment.destroy.form(
                                                a.id,
                                            )}
                                            title="Hapus lampiran?"
                                            description="Berkas akan dihapus permanen dari storage."
                                            trigger={
                                                <button
                                                    type="button"
                                                    aria-label="Hapus"
                                                    className="text-destructive"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            }
                                        />
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <EvidenceGallery evidence={evidence} compact={false} />
            </div>
        </>
    );
}

K3Attachments.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project K3', href: k3Input.index() },
        { title: 'Lampiran K3', href: attachment.index() },
    ],
};
