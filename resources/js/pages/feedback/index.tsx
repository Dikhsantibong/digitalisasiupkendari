import { Head, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Image as ImageIcon,
    MessageSquarePlus,
    MessageSquareText,
    Plus,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import feedbackRoutes from '@/routes/feedback';

type CategoryOption = {
    value: string;
    label: string;
};

type FeedbackItem = {
    id: number;
    category: string;
    category_label: string;
    subject: string;
    message: string;
    attachment_url: string | null;
    status: 'open' | 'closed';
    admin_reply: string | null;
    replied_by_name: string | null;
    replied_at: string | null;
    closed_by_name: string | null;
    closed_at: string | null;
    role_label: string | null;
    unit_name: string | null;
    created_at: string | null;
    updated_at: string | null;
    can_delete: boolean;
};

type Props = {
    items: FeedbackItem[];
    counts: { all: number; open: number; closed: number };
    categories: CategoryOption[];
    unit_name: string | null;
};

type StatusFilter = 'all' | 'open' | 'closed';

const formatDateTimeWita = (iso: string | null): string => {
    if (!iso) {
        return '-';
    }

    return `${new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Makassar',
    }).format(new Date(iso))} WITA`;
};

const statusBadgeClass = (status: 'open' | 'closed') =>
    status === 'open'
        ? 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-300'
        : 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300';

const categoryBadgeClass = (category: string) => {
    switch (category) {
        case 'kendala':
            return 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300';
        case 'saran':
            return 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-300';
        case 'pertanyaan':
            return 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-500/30 dark:bg-indigo-500/10 dark:text-indigo-300';
        default:
            return 'border-border bg-muted/60 text-muted-foreground';
    }
};

export default function FeedbackIndex({
    items,
    counts,
    categories,
    unit_name,
}: Props) {
    const compact = useCompactLayout();
    const { errors } = usePage().props as { errors?: Record<string, string> };

    const [filter, setFilter] = useState<StatusFilter>('all');
    const [createOpen, setCreateOpen] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<FeedbackItem | null>(null);
    const [previewImage, setPreviewImage] = useState<{
        url: string;
        title: string;
    } | null>(null);

    const [category, setCategory] = useState<string>(
        categories[0]?.value ?? 'pertanyaan',
    );
    const [subject, setSubject] = useState('');
    const [message, setMessage] = useState('');
    const [attachment, setAttachment] = useState<File | null>(null);
    const [attachmentPreview, setAttachmentPreview] = useState<string | null>(
        null,
    );
    const [submitting, setSubmitting] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        return () => {
            if (attachmentPreview) {
                URL.revokeObjectURL(attachmentPreview);
            }
        };
    }, [attachmentPreview]);

    const filteredItems = useMemo(() => {
        if (filter === 'all') {
            return items;
        }

        return items.filter((item) => item.status === filter);
    }, [items, filter]);

    const resetForm = () => {
        setCategory(categories[0]?.value ?? 'pertanyaan');
        setSubject('');
        setMessage('');
        setAttachment(null);

        if (attachmentPreview) {
            URL.revokeObjectURL(attachmentPreview);
        }

        setAttachmentPreview(null);

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleFileChange = (file: File | null) => {
        if (attachmentPreview) {
            URL.revokeObjectURL(attachmentPreview);
        }

        setAttachment(file);
        setAttachmentPreview(file ? URL.createObjectURL(file) : null);
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        setSubmitting(true);

        router.post(
            feedbackRoutes.store().url,
            {
                category,
                subject,
                message,
                attachment,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setCreateOpen(false);
                    resetForm();
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleDelete = () => {
        if (!deleteTarget) {
            return;
        }

        setDeleting(true);

        router.delete(feedbackRoutes.destroy(deleteTarget.id).url, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
            onFinish: () => setDeleting(false),
        });
    };

    return (
        <>
            <Head title="Feedback & Tanggapan" />
            <div
                className={cn(
                    'flex flex-1 flex-col gap-4',
                    compact ? 'px-3 pt-3 pb-8' : 'p-4 md:p-6',
                )}
            >
                {compact ? (
                    <div className="flex flex-col gap-3 rounded-2xl border border-border bg-card p-3.5 shadow-sm">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <p className="text-[15px] font-semibold text-foreground">
                                    Feedback & Tanggapan
                                </p>
                                <p className="mt-0.5 text-[12px] text-muted-foreground">
                                    Kirim pertanyaan, saran, atau kendala
                                    langsung ke pengelola aplikasi
                                    {unit_name ? ` · ${unit_name}` : ''}.
                                </p>
                            </div>
                        </div>
                        <Button
                            type="button"
                            onClick={() => setCreateOpen(true)}
                            className="w-full gap-2"
                        >
                            <Plus className="size-4" />
                            Kirim Feedback
                        </Button>
                    </div>
                ) : (
                    <PageHeader
                        title="Feedback & Tanggapan"
                        description={`Kirim pertanyaan, saran, atau kendala aplikasi langsung ke pengelola (Super Admin) dan pantau statusnya${unit_name ? ` — ${unit_name}` : ''}.`}
                        actions={
                            <Button
                                type="button"
                                onClick={() => setCreateOpen(true)}
                                className="gap-2"
                            >
                                <MessageSquarePlus className="size-4" />
                                Kirim Feedback
                            </Button>
                        }
                    />
                )}

                <div className="grid grid-cols-3 gap-2.5 md:gap-4">
                    <Card className="border-border/80">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-muted-foreground md:text-xs">
                                Total Kiriman
                            </p>
                            <p className="mt-1 text-xl font-bold text-foreground md:text-2xl">
                                {counts.all}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-amber-200/80 bg-amber-50/40 dark:border-amber-500/30 dark:bg-amber-500/5">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-amber-800 md:text-xs dark:text-amber-300">
                                Open
                            </p>
                            <p className="mt-1 text-xl font-bold text-amber-700 md:text-2xl dark:text-amber-300">
                                {counts.open}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-emerald-200/80 bg-emerald-50/40 dark:border-emerald-500/30 dark:bg-emerald-500/5">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-emerald-800 md:text-xs dark:text-emerald-300">
                                Closed
                            </p>
                            <p className="mt-1 text-xl font-bold text-emerald-700 md:text-2xl dark:text-emerald-300">
                                {counts.closed}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {(
                        [
                            { key: 'all', label: `Semua (${counts.all})` },
                            { key: 'open', label: `Open (${counts.open})` },
                            {
                                key: 'closed',
                                label: `Closed (${counts.closed})`,
                            },
                        ] as { key: StatusFilter; label: string }[]
                    ).map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => setFilter(tab.key)}
                            className={cn(
                                'rounded-full border px-3 py-1.5 text-xs font-medium transition',
                                filter === tab.key
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-foreground hover:bg-muted',
                            )}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {filteredItems.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center justify-center px-4 py-12 text-center">
                            <div className="mb-3 flex size-12 items-center justify-center rounded-full bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                                <MessageSquareText className="size-6" />
                            </div>
                            <h3 className="text-sm font-semibold text-foreground md:text-base">
                                {items.length === 0
                                    ? 'Belum ada feedback yang dikirim'
                                    : 'Tidak ada feedback pada status ini'}
                            </h3>
                            <p className="mt-1 max-w-sm text-xs text-muted-foreground md:text-sm">
                                {items.length === 0
                                    ? 'Sampaikan pertanyaan, saran fitur, atau kendala penggunaan aplikasi agar dapat segera ditindaklanjuti pengelola.'
                                    : 'Pilih filter status lain untuk melihat riwayat kiriman Anda.'}
                            </p>
                            {items.length === 0 && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => setCreateOpen(true)}
                                    className="mt-4 gap-1.5"
                                >
                                    <Plus className="size-4" />
                                    Kirim Feedback Pertama
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <div className="flex flex-col gap-3">
                        {filteredItems.map((item) => (
                            <Card
                                key={item.id}
                                className="overflow-hidden border-border/80"
                            >
                                <CardContent className="flex flex-col gap-3 p-4">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'gap-1 text-[11px] font-semibold',
                                                        statusBadgeClass(
                                                            item.status,
                                                        ),
                                                    )}
                                                >
                                                    {item.status === 'open' ? (
                                                        <Clock className="size-3" />
                                                    ) : (
                                                        <CheckCircle2 className="size-3" />
                                                    )}
                                                    {item.status === 'open'
                                                        ? 'Open'
                                                        : 'Closed'}
                                                </Badge>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'text-[11px] font-medium',
                                                        categoryBadgeClass(
                                                            item.category,
                                                        ),
                                                    )}
                                                >
                                                    {item.category_label}
                                                </Badge>
                                                <span className="text-[11px] text-muted-foreground">
                                                    {formatDateTimeWita(
                                                        item.created_at,
                                                    )}
                                                </span>
                                            </div>
                                            <h3 className="text-sm font-semibold text-foreground md:text-[15px]">
                                                {item.subject}
                                            </h3>
                                        </div>

                                        {item.can_delete && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-8 shrink-0 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                onClick={() =>
                                                    setDeleteTarget(item)
                                                }
                                                title="Hapus feedback"
                                                aria-label="Hapus feedback"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        )}
                                    </div>

                                    <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-foreground/90">
                                        {item.message}
                                    </p>

                                    {item.attachment_url && (
                                        <div>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setPreviewImage({
                                                        url: item.attachment_url!,
                                                        title: item.subject,
                                                    })
                                                }
                                                className="inline-flex items-center gap-2 overflow-hidden rounded-lg border border-border bg-muted/30 p-1.5 pr-3 text-xs font-medium text-foreground transition hover:bg-muted"
                                            >
                                                <img
                                                    src={item.attachment_url}
                                                    alt={`Lampiran ${item.subject}`}
                                                    className="size-10 rounded object-cover"
                                                />
                                                <span className="inline-flex items-center gap-1">
                                                    <ImageIcon className="size-3.5 text-muted-foreground" />
                                                    Lihat Lampiran
                                                </span>
                                            </button>
                                        </div>
                                    )}

                                    {item.admin_reply ? (
                                        <div className="rounded-xl border border-primary/25 bg-primary/5 p-3">
                                            <div className="mb-1 flex flex-wrap items-center justify-between gap-1 text-[11px] font-semibold text-primary">
                                                <span>
                                                    Tanggapan Pengelola
                                                    {item.replied_by_name
                                                        ? ` · ${item.replied_by_name}`
                                                        : ''}
                                                </span>
                                                {item.replied_at && (
                                                    <span className="font-normal text-muted-foreground">
                                                        {formatDateTimeWita(
                                                            item.replied_at,
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-foreground">
                                                {item.admin_reply}
                                            </p>
                                        </div>
                                    ) : (
                                        <p className="text-[11px] text-muted-foreground italic">
                                            Menunggu tanggapan dari pengelola
                                            aplikasi.
                                        </p>
                                    )}

                                    {item.status === 'closed' &&
                                        item.closed_at && (
                                            <p className="text-[11px] text-emerald-700 dark:text-emerald-400">
                                                Ditutup pada{' '}
                                                {formatDateTimeWita(
                                                    item.closed_at,
                                                )}
                                                {item.closed_by_name
                                                    ? ` oleh ${item.closed_by_name}`
                                                    : ''}
                                                .
                                            </p>
                                        )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            {/* Modal Kirim Feedback */}
            <Dialog
                open={createOpen}
                onOpenChange={(open) => {
                    setCreateOpen(open);

                    if (!open && !submitting) {
                        resetForm();
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Kirim Feedback & Tanggapan</DialogTitle>
                        <DialogDescription>
                            Tuliskan pertanyaan, saran fitur, atau kendala
                            aplikasi secara jelas agar pengelola cepat
                            menindaklanjuti.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div className="space-y-1.5">
                            <Label htmlFor="fb-category">Kategori</Label>
                            <Select
                                value={category}
                                onValueChange={setCategory}
                            >
                                <SelectTrigger id="fb-category">
                                    <SelectValue placeholder="Pilih kategori" />
                                </SelectTrigger>
                                <SelectContent>
                                    {categories.map((opt) => (
                                        <SelectItem
                                            key={opt.value}
                                            value={opt.value}
                                        >
                                            {opt.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {errors?.category && (
                                <p className="text-xs text-destructive">
                                    {errors.category}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="fb-subject">Judul Singkat</Label>
                            <Input
                                id="fb-subject"
                                value={subject}
                                onChange={(e) => setSubject(e.target.value)}
                                placeholder="Contoh: Tombol simpan logsheet di HP kurang jelas"
                                maxLength={160}
                                required
                            />
                            {errors?.subject && (
                                <p className="text-xs text-destructive">
                                    {errors.subject}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="fb-message">
                                Isi Pertanyaan / Saran / Kendala
                            </Label>
                            <Textarea
                                id="fb-message"
                                value={message}
                                onChange={(e) => setMessage(e.target.value)}
                                placeholder="Jelaskan detail halaman, kondisi, atau saran yang diinginkan..."
                                rows={5}
                                maxLength={3000}
                                required
                            />
                            <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                                <span>
                                    {errors?.message ? (
                                        <span className="text-destructive">
                                            {errors.message}
                                        </span>
                                    ) : (
                                        'Maksimal 3000 karakter.'
                                    )}
                                </span>
                                <span>{message.length}/3000</span>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="fb-attachment">
                                Lampiran Screenshot / Foto (Opsional)
                            </Label>
                            <div className="flex flex-col gap-2">
                                <input
                                    ref={fileInputRef}
                                    id="fb-attachment"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="hidden"
                                    onChange={(e) =>
                                        handleFileChange(
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                {attachmentPreview ? (
                                    <div className="relative inline-flex w-fit items-center gap-2 rounded-lg border border-border bg-muted/30 p-2">
                                        <img
                                            src={attachmentPreview}
                                            alt="Pratinjau lampiran"
                                            className="size-16 rounded object-cover"
                                        />
                                        <div className="min-w-0 pr-6 text-xs">
                                            <p className="max-w-[180px] truncate font-medium text-foreground">
                                                {attachment?.name}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {attachment
                                                    ? `${Math.round(attachment.size / 1024)} KB`
                                                    : ''}
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                handleFileChange(null)
                                            }
                                            className="absolute top-1.5 right-1.5 rounded-full bg-background/90 p-1 text-muted-foreground hover:text-foreground"
                                            aria-label="Hapus lampiran"
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </div>
                                ) : (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-full justify-center gap-2 border-dashed"
                                        onClick={() =>
                                            fileInputRef.current?.click()
                                        }
                                    >
                                        <Upload className="size-4" />
                                        Pilih Foto / Screenshot (maks. 4 MB)
                                    </Button>
                                )}
                                {errors?.attachment && (
                                    <p className="text-xs text-destructive">
                                        {errors.attachment}
                                    </p>
                                )}
                            </div>
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCreateOpen(false)}
                                disabled={submitting}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={submitting}>
                                {submitting ? 'Mengirim…' : 'Kirim Feedback'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Konfirmasi Hapus */}
            <Dialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setDeleteTarget(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Hapus Feedback?</DialogTitle>
                        <DialogDescription>
                            Feedback &ldquo;{deleteTarget?.subject}&rdquo; akan
                            dihapus permanen. Hanya feedback berstatus Open yang
                            belum ditanggapi yang dapat dihapus.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeleteTarget(null)}
                            disabled={deleting}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={handleDelete}
                            disabled={deleting}
                        >
                            {deleting ? 'Menghapus…' : 'Ya, Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Pratinjau Gambar */}
            <Dialog
                open={previewImage !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPreviewImage(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="truncate">
                            Lampiran: {previewImage?.title}
                        </DialogTitle>
                    </DialogHeader>
                    {previewImage && (
                        <div className="flex flex-col items-center gap-3">
                            <img
                                src={previewImage.url}
                                alt={previewImage.title}
                                className="max-h-[70vh] w-auto rounded-lg border border-border object-contain"
                            />
                            <a
                                href={previewImage.url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-xs font-medium text-primary hover:underline"
                            >
                                Buka ukuran penuh di tab baru
                            </a>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
