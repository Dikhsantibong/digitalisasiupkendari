import {
    ArrowDown,
    ArrowUp,
    Download,
    ExternalLink,
    FileText,
    Image as ImageIcon,
    Loader2,
    Lock,
    Paperclip,
    Trash2,
    Upload,
} from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import reportAttachments from '@/routes/report-attachments';

export type ReportAttachmentTarget = {
    unit_id?: number | null;
    service_unit_id?: number | null;
    month: number;
    year: number;
};

type AttachmentItem = {
    id: number;
    title: string;
    original_name: string;
    mime_type: string;
    is_pdf: boolean;
    is_image: boolean;
    size_bytes: number;
    sort_order: number;
    uploaded_by_name: string | null;
    created_at: string | null;
    file_url: string;
    download_url: string;
};

type AttachmentsResponse = {
    module: string;
    unit_id: number;
    month: number;
    year: number;
    editable: boolean;
    can_write: boolean;
    attachments: AttachmentItem[];
};

type Props = {
    module: string;
    target: ReportAttachmentTarget;
    reportTitle?: string;
    size?: 'default' | 'sm';
    variant?: 'outline' | 'secondary';
    className?: string;
    onChanged?: () => void;
};

function xsrfToken(): string {
    const row = document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));

    return row ? decodeURIComponent(row.split('=')[1]) : '';
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function buildTargetQuery(module: string, target: ReportAttachmentTarget): Record<string, string | number> {
    const query: Record<string, string | number> = {
        module,
        month: target.month,
        year: target.year,
    };

    if (target.service_unit_id != null) {
        query.service_unit_id = target.service_unit_id;
    }
    if (target.unit_id != null) {
        query.unit_id = target.unit_id;
    }

    return query;
}

/**
 * Trigger button + management modal for supporting documents (PDF / JPG / PNG / WEBP)
 * attached to a monthly report. Uploaded documents automatically merge onto the end
 * of the generated report PDF in the configured order.
 */
export function ReportAttachmentsButton({
    module,
    target,
    reportTitle,
    size = 'default',
    variant = 'outline',
    className,
    onChanged,
}: Props) {
    const fileInputId = useId();
    const titleInputId = useId();
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [uploading, setUploading] = useState(false);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [reordering, setReordering] = useState(false);
    const [confirmDeleteId, setConfirmDeleteId] = useState<number | null>(null);

    const [customTitle, setCustomTitle] = useState('');
    const [selectedFiles, setSelectedFiles] = useState<File[]>([]);
    const [errorText, setErrorText] = useState<string | null>(null);

    const [data, setData] = useState<AttachmentsResponse | null>(null);

    const hasValidTarget =
        Boolean(module) &&
        Number.isFinite(target.month) &&
        Number.isFinite(target.year) &&
        (target.unit_id != null || target.service_unit_id != null);

    const fetchList = useCallback(
        async (signal?: AbortSignal) => {
            if (!hasValidTarget) {
                return;
            }

            setLoading(true);
            try {
                const url = reportAttachments.index.url({
                    query: buildTargetQuery(module, target),
                });
                const response = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal,
                });

                if (!response.ok) {
                    return;
                }

                const json = (await response.json()) as AttachmentsResponse;
                setData(json);
            } catch (err) {
                if ((err as { name?: string })?.name !== 'AbortError') {
                    // Silent initial failure; dialog reload button still allows retry.
                }
            } finally {
                setLoading(false);
            }
        },
        [
            hasValidTarget,
            module,
            target.month,
            target.year,
            target.unit_id,
            target.service_unit_id,
        ],
    );

    useEffect(() => {
        const controller = new AbortController();
        void fetchList(controller.signal);

        return () => controller.abort();
    }, [fetchList]);

    const handleUpload = async () => {
        if (selectedFiles.length === 0) {
            setErrorText('Pilih file PDF atau gambar terlebih dahulu.');
            return;
        }

        setUploading(true);
        setErrorText(null);

        try {
            const form = new FormData();
            form.append('module', module);
            form.append('month', String(target.month));
            form.append('year', String(target.year));
            if (target.unit_id != null) {
                form.append('unit_id', String(target.unit_id));
            }
            if (target.service_unit_id != null) {
                form.append('service_unit_id', String(target.service_unit_id));
            }
            if (customTitle.trim() !== '' && selectedFiles.length === 1) {
                form.append('title', customTitle.trim());
            }
            selectedFiles.forEach((file) => form.append('files[]', file));

            const response = await fetch(reportAttachments.store.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                body: form,
            });

            if (!response.ok) {
                const payload = (await response.json().catch(() => null)) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                } | null;
                const firstErr = payload?.errors
                    ? Object.values(payload.errors).flat()[0]
                    : null;
                throw new Error(
                    firstErr ||
                        payload?.message ||
                        'Gagal mengunggah lampiran pendukung.',
                );
            }

            const json = (await response.json()) as AttachmentsResponse;
            setData(json);
            setSelectedFiles([]);
            setCustomTitle('');
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
            toast.success('Lampiran berhasil diunggah dan akan digabung ke PDF.');
            onChanged?.();
        } catch (err) {
            const msg =
                err instanceof Error
                    ? err.message
                    : 'Gagal mengunggah lampiran.';
            setErrorText(msg);
            toast.error(msg);
        } finally {
            setUploading(false);
        }
    };

    const handleMove = async (index: number, direction: -1 | 1) => {
        if (!data) {
            return;
        }
        const nextIndex = index + direction;
        if (nextIndex < 0 || nextIndex >= data.attachments.length) {
            return;
        }

        const reordered = [...data.attachments];
        const [moved] = reordered.splice(index, 1);
        reordered.splice(nextIndex, 0, moved);

        setReordering(true);
        try {
            const response = await fetch(reportAttachments.reorder.url(), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    ...buildTargetQuery(module, target),
                    ids: reordered.map((item) => item.id),
                }),
            });

            if (!response.ok) {
                throw new Error('Gagal mengubah urutan lampiran.');
            }

            const json = (await response.json()) as AttachmentsResponse;
            setData(json);
            toast.success('Urutan lampiran diperbarui.');
            onChanged?.();
        } catch (err) {
            toast.error(
                err instanceof Error
                    ? err.message
                    : 'Gagal mengubah urutan lampiran.',
            );
        } finally {
            setReordering(false);
        }
    };

    const handleDelete = async (attachmentId: number) => {
        setBusyId(attachmentId);
        try {
            const response = await fetch(
                reportAttachments.destroy.url(attachmentId),
                {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-XSRF-TOKEN': xsrfToken(),
                    },
                    credentials: 'same-origin',
                },
            );

            if (!response.ok) {
                const payload = (await response.json().catch(() => null)) as {
                    message?: string;
                } | null;
                throw new Error(payload?.message || 'Gagal menghapus lampiran.');
            }

            const json = (await response.json()) as AttachmentsResponse;
            setData(json);
            setConfirmDeleteId(null);
            toast.success('Lampiran dihapus.');
            onChanged?.();
        } catch (err) {
            toast.error(
                err instanceof Error ? err.message : 'Gagal menghapus lampiran.',
            );
        } finally {
            setBusyId(null);
        }
    };

    if (!hasValidTarget) {
        return null;
    }

    const attachments = data?.attachments ?? [];
    const count = attachments.length;
    const canWrite = data?.can_write ?? false;
    const editable = data?.editable ?? true;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setConfirmDeleteId(null);
                setErrorText(null);
                if (next) {
                    void fetchList();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    size={size}
                    variant={variant}
                    className={cn('gap-1.5', className)}
                >
                    <Paperclip className="size-4" />
                    <span>Lampiran</span>
                    {count > 0 && (
                        <Badge
                            variant="secondary"
                            className="ml-0.5 h-5 min-w-5 justify-center rounded-full px-1.5 text-[11px] font-semibold"
                        >
                            {count}
                        </Badge>
                    )}
                </Button>
            </DialogTrigger>

            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        Lampiran / Dokumen Pendukung
                        {reportTitle ? ` — ${reportTitle}` : ''}
                    </DialogTitle>
                    <DialogDescription>
                        Unggah dokumen pendukung (PDF atau gambar JPG/PNG/WEBP).
                        Semua lampiran yang aktif akan otomatis digabung (merge)
                        di bagian akhir PDF laporan sesuai urutan di bawah.
                    </DialogDescription>
                </DialogHeader>

                {!editable && (
                    <div className="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        <span>
                            Laporan sedang dalam proses verifikasi / pengesahan
                            atau sudah final sehingga lampiran tidak dapat
                            ditambah atau diubah.
                        </span>
                    </div>
                )}

                {canWrite && (
                    <div className="flex flex-col gap-3 rounded-md border border-border bg-secondary/40 p-3.5">
                        <div className="grid gap-2 sm:grid-cols-2">
                            <div className="flex flex-col gap-1">
                                <label
                                    htmlFor={titleInputId}
                                    className="text-xs font-medium text-foreground"
                                >
                                    Judul Lampiran (opsional, untuk 1 file)
                                </label>
                                <Input
                                    id={titleInputId}
                                    type="text"
                                    value={customTitle}
                                    onChange={(e) =>
                                        setCustomTitle(e.target.value)
                                    }
                                    placeholder="Mis. Berita Acara / Dokumentasi Lapangan"
                                    disabled={uploading || selectedFiles.length > 1}
                                    maxLength={200}
                                />
                            </div>
                            <div className="flex flex-col gap-1">
                                <label
                                    htmlFor={fileInputId}
                                    className="text-xs font-medium text-foreground"
                                >
                                    Pilih File (PDF / JPG / PNG / WEBP, maks. 20 MB)
                                </label>
                                <Input
                                    ref={fileInputRef}
                                    id={fileInputId}
                                    type="file"
                                    multiple
                                    accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                    onChange={(e) => {
                                        const list = Array.from(
                                            e.target.files ?? [],
                                        );
                                        setSelectedFiles(list);
                                        setErrorText(null);
                                    }}
                                    disabled={uploading}
                                />
                            </div>
                        </div>

                        {selectedFiles.length > 0 && (
                            <p className="text-xs text-muted-foreground">
                                {selectedFiles.length} file dipilih:{' '}
                                {selectedFiles.map((f) => f.name).join(', ')}
                            </p>
                        )}

                        {errorText && (
                            <p className="text-xs font-medium text-destructive">
                                {errorText}
                            </p>
                        )}

                        <div className="flex justify-end">
                            <Button
                                type="button"
                                size="sm"
                                onClick={handleUpload}
                                disabled={
                                    uploading || selectedFiles.length === 0
                                }
                            >
                                {uploading ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : (
                                    <Upload className="size-4" />
                                )}
                                {uploading
                                    ? 'Mengunggah…'
                                    : 'Unggah Lampiran'}
                            </Button>
                        </div>
                    </div>
                )}

                <div className="flex flex-col gap-2">
                    <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                        <span>
                            Daftar Lampiran ({count} dokumen)
                        </span>
                        {loading && (
                            <span className="inline-flex items-center gap-1">
                                <Loader2 className="size-3 animate-spin" />
                                Memuat…
                            </span>
                        )}
                    </div>

                    {attachments.length === 0 ? (
                        <div className="rounded-md border border-dashed border-border p-6 text-center text-xs text-muted-foreground">
                            Belum ada lampiran pendukung untuk laporan dan
                            periode ini.
                        </div>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {attachments.map((item, idx) => (
                                <div
                                    key={item.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border bg-card p-2.5 text-xs"
                                >
                                    <div className="flex min-w-0 flex-1 items-start gap-2.5">
                                        <span className="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-primary">
                                            {item.is_pdf ? (
                                                <FileText className="size-4" />
                                            ) : (
                                                <ImageIcon className="size-4" />
                                            )}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span className="font-mono text-[11px] font-semibold text-muted-foreground">
                                                    #{idx + 1}
                                                </span>
                                                <Badge
                                                    variant="outline"
                                                    className="px-1.5 py-0 text-[10px]"
                                                >
                                                    {item.is_pdf
                                                        ? 'PDF'
                                                        : 'Gambar'}
                                                </Badge>
                                                <span className="truncate font-semibold text-foreground">
                                                    {item.title}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 truncate text-[11px] text-muted-foreground">
                                                {item.original_name} •{' '}
                                                {formatBytes(item.size_bytes)}
                                                {item.uploaded_by_name
                                                    ? ` • oleh ${item.uploaded_by_name}`
                                                    : ''}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-1">
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="size-7"
                                            title="Lihat file"
                                            asChild
                                        >
                                            <a
                                                href={item.file_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <ExternalLink className="size-3.5" />
                                            </a>
                                        </Button>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="size-7"
                                            title="Unduh file asli"
                                            asChild
                                        >
                                            <a href={item.download_url}>
                                                <Download className="size-3.5" />
                                            </a>
                                        </Button>

                                        {canWrite && (
                                            <>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7"
                                                    title="Naikkan urutan"
                                                    disabled={
                                                        idx === 0 || reordering
                                                    }
                                                    onClick={() =>
                                                        void handleMove(idx, -1)
                                                    }
                                                >
                                                    <ArrowUp className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="size-7"
                                                    title="Turunkan urutan"
                                                    disabled={
                                                        idx ===
                                                            attachments.length -
                                                                1 || reordering
                                                    }
                                                    onClick={() =>
                                                        void handleMove(idx, 1)
                                                    }
                                                >
                                                    <ArrowDown className="size-3.5" />
                                                </Button>

                                                {confirmDeleteId ===
                                                item.id ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="destructive"
                                                        className="h-7 px-2 text-[11px]"
                                                        disabled={
                                                            busyId === item.id
                                                        }
                                                        onClick={() =>
                                                            void handleDelete(
                                                                item.id,
                                                            )
                                                        }
                                                    >
                                                        {busyId === item.id
                                                            ? 'Menghapus…'
                                                            : 'Hapus?'}
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-7 text-destructive hover:text-destructive"
                                                        title="Hapus lampiran"
                                                        onClick={() =>
                                                            setConfirmDeleteId(
                                                                item.id,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </Button>
                                                )}
                                            </>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
