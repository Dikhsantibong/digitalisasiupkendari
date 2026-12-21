import { Head, router, usePage } from '@inertiajs/react';
import { Image as ImageIcon, Plus, Upload, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { EmptyState } from '@/components/empty-state';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import { FormField } from '@/components/form-field';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
    MobileFormScreen,
} from '@/components/mobile/entry-flow';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { formatDateTime } from '@/lib/format';
import feedbackRoutes from '@/routes/feedback';
import type { Tone } from '@/types';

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

const STATUS_OPTIONS = [
    { value: 'open', label: 'Open' },
    { value: 'closed', label: 'Closed' },
];

const categoryTone = (category: string): Tone => {
    switch (category) {
        case 'kendala':
            return 'danger';
        case 'saran':
            return 'info';
        default:
            return 'neutral';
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

    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState<string | undefined>(
        undefined,
    );
    const [categoryFilter, setCategoryFilter] = useState<string | undefined>(
        undefined,
    );

    const [createOpen, setCreateOpen] = useState(false);
    const [detailItem, setDetailItem] = useState<FeedbackItem | null>(null);
    const [mobileDeleteOpen, setMobileDeleteOpen] = useState(false);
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
        const needle = search.trim().toLowerCase();

        return items.filter((item) => {
            if (statusFilter && item.status !== statusFilter) {
                return false;
            }

            if (categoryFilter && item.category !== categoryFilter) {
                return false;
            }

            if (needle !== '') {
                const haystack =
                    `${item.subject} ${item.message} ${item.admin_reply ?? ''}`.toLowerCase();

                if (!haystack.includes(needle)) {
                    return false;
                }
            }

            return true;
        });
    }, [items, search, statusFilter, categoryFilter]);

    const isFiltered =
        search.trim() !== '' ||
        statusFilter !== undefined ||
        categoryFilter !== undefined;

    const resetFilters = () => {
        setSearch('');
        setStatusFilter(undefined);
        setCategoryFilter(undefined);
    };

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

    const submitCreate = () => {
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

    const handleFormSubmit = (event: FormEvent) => {
        event.preventDefault();
        submitCreate();
    };

    const confirmMobileDelete = () => {
        if (!detailItem) {
            return;
        }

        setDeleting(true);

        router.delete(feedbackRoutes.destroy(detailItem.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                setMobileDeleteOpen(false);
                setDetailItem(null);
            },
            onFinish: () => setDeleting(false),
        });
    };

    const renderCreateFields = () => (
        <div className="flex flex-col gap-3">
            <FormField
                label="Kategori"
                htmlFor="fb-category"
                required
                error={errors?.category}
            >
                {compact ? (
                    <ChoiceChips
                        options={categories.map((c) => c.value)}
                        value={category}
                        onChange={(next) => {
                            if (next) {
                                setCategory(next);
                            }
                        }}
                        labels={Object.fromEntries(
                            categories.map((c) => [c.value, c.label]),
                        )}
                    />
                ) : (
                    <Select value={category} onValueChange={setCategory}>
                        <SelectTrigger id="fb-category">
                            <SelectValue placeholder="Pilih kategori" />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.map((opt) => (
                                <SelectItem key={opt.value} value={opt.value}>
                                    {opt.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
            </FormField>

            <FormField
                label="Judul"
                htmlFor="fb-subject"
                required
                error={errors?.subject}
            >
                <Input
                    id="fb-subject"
                    value={subject}
                    onChange={(event) => setSubject(event.target.value)}
                    placeholder="Ringkasan pertanyaan, saran, atau kendala"
                    maxLength={160}
                    required
                />
            </FormField>

            <FormField
                label="Isi Pesan"
                htmlFor="fb-message"
                required
                error={errors?.message}
                hint={`${message.length}/3000 karakter`}
            >
                <Textarea
                    id="fb-message"
                    value={message}
                    onChange={(event) => setMessage(event.target.value)}
                    placeholder="Jelaskan halaman, kondisi, atau saran yang ingin disampaikan…"
                    rows={compact ? 5 : 4}
                    maxLength={3000}
                    required
                />
            </FormField>

            <FormField
                label="Lampiran Foto / Screenshot (Opsional)"
                htmlFor="fb-attachment"
                error={errors?.attachment}
            >
                <input
                    ref={fileInputRef}
                    id="fb-attachment"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={(event) =>
                        handleFileChange(event.target.files?.[0] ?? null)
                    }
                />
                {attachmentPreview ? (
                    <div className="relative inline-flex w-fit items-center gap-2 rounded-md border border-border bg-secondary/40 p-2">
                        <img
                            src={attachmentPreview}
                            alt="Pratinjau lampiran"
                            className="size-14 rounded object-cover"
                        />
                        <div className="pr-6 text-xs">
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
                            onClick={() => handleFileChange(null)}
                            className="absolute top-1 right-1 rounded-full bg-background p-1 text-muted-foreground hover:text-foreground"
                            aria-label="Hapus lampiran"
                        >
                            <X className="size-3.5" />
                        </button>
                    </div>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="w-full justify-center gap-2 border-dashed"
                        onClick={() => fileInputRef.current?.click()}
                    >
                        <Upload className="size-4" />
                        Pilih Foto (maks. 4 MB)
                    </Button>
                )}
            </FormField>
        </div>
    );

    const renderDetailBody = (item: FeedbackItem) => (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-1.5">
                <StatusBadge
                    tone={item.status === 'open' ? 'warning' : 'success'}
                >
                    {item.status === 'open' ? 'Open' : 'Closed'}
                </StatusBadge>
                <StatusBadge tone={categoryTone(item.category)}>
                    {item.category_label}
                </StatusBadge>
                <span className="text-xs text-muted-foreground">
                    {formatDateTime(item.created_at)}
                </span>
            </div>

            <div className="rounded-md border border-border bg-secondary/50 p-3">
                <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-foreground">
                    {item.message}
                </p>
            </div>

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
                        className="inline-flex items-center gap-2 rounded-md border border-border bg-card p-1.5 pr-3 text-xs font-medium text-foreground hover:bg-secondary"
                    >
                        <img
                            src={item.attachment_url}
                            alt={item.subject}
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
                <div className="rounded-md border border-primary/25 bg-primary/5 p-3">
                    <div className="mb-1 flex flex-wrap items-center justify-between gap-1 text-xs font-medium text-primary">
                        <span>
                            Tanggapan Pengelola
                            {item.replied_by_name
                                ? ` · ${item.replied_by_name}`
                                : ''}
                        </span>
                        {item.replied_at && (
                            <span className="font-normal text-muted-foreground">
                                {formatDateTime(item.replied_at)}
                            </span>
                        )}
                    </div>
                    <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-foreground">
                        {item.admin_reply}
                    </p>
                </div>
            ) : (
                <p className="text-xs text-muted-foreground">
                    Menunggu tanggapan dari pengelola aplikasi.
                </p>
            )}

            {item.status === 'closed' && item.closed_at && (
                <p className="text-xs text-emerald-700 dark:text-emerald-400">
                    Ditutup {formatDateTime(item.closed_at)}
                    {item.closed_by_name ? ` oleh ${item.closed_by_name}` : ''}.
                </p>
            )}
        </div>
    );

    return (
        <>
            <Head title="Feedback & Tanggapan" />

            {compact ? (
                <>
                    <MobileEntryList
                        heading="Riwayat Feedback"
                        count={filteredItems.length}
                        canWrite
                        onAdd={() => setCreateOpen(true)}
                        addLabel="Kirim Feedback"
                        empty={
                            items.length === 0
                                ? 'Belum ada feedback. Tekan Kirim Feedback untuk menyampaikan pertanyaan atau saran.'
                                : 'Tidak ada feedback pada filter ini.'
                        }
                        above={
                            <ChoiceChips
                                options={['all', 'open', 'closed']}
                                value={statusFilter ?? 'all'}
                                onChange={(next) =>
                                    setStatusFilter(
                                        next === '' || next === 'all'
                                            ? undefined
                                            : next,
                                    )
                                }
                                labels={{
                                    all: `Semua (${counts.all})`,
                                    open: `Open (${counts.open})`,
                                    closed: `Closed (${counts.closed})`,
                                }}
                            />
                        }
                    >
                        {filteredItems.map((item) => (
                            <MobileEntryCard
                                key={item.id}
                                title={item.subject}
                                subtitle={item.message}
                                badge={
                                    <EntryBadge
                                        tone={
                                            item.status === 'open'
                                                ? 'open'
                                                : 'done'
                                        }
                                    >
                                        {item.status === 'open'
                                            ? 'Open'
                                            : 'Closed'}
                                    </EntryBadge>
                                }
                                meta={[
                                    ['Kategori', item.category_label],
                                    ['Waktu', formatDateTime(item.created_at)],
                                    [
                                        'Tanggapan',
                                        item.admin_reply
                                            ? 'Sudah dibalas'
                                            : 'Menunggu',
                                    ],
                                ]}
                                onClick={() => setDetailItem(item)}
                            />
                        ))}
                    </MobileEntryList>

                    {createOpen && (
                        <MobileFormScreen
                            title="Kirim Feedback"
                            subtitle={
                                unit_name ?? 'Pertanyaan, saran, atau kendala'
                            }
                            onBack={() => {
                                if (!submitting) {
                                    setCreateOpen(false);
                                    resetForm();
                                }
                            }}
                            formId="mobile-feedback-form"
                            saveLabel="Kirim Feedback"
                            saving={submitting}
                            canWrite
                        >
                            <form
                                id="mobile-feedback-form"
                                onSubmit={handleFormSubmit}
                            >
                                {renderCreateFields()}
                            </form>
                        </MobileFormScreen>
                    )}

                    {detailItem && (
                        <MobileFormScreen
                            title={detailItem.subject}
                            subtitle={detailItem.category_label}
                            onBack={() => setDetailItem(null)}
                            canWrite={detailItem.can_delete}
                            onDelete={
                                detailItem.can_delete
                                    ? () => setMobileDeleteOpen(true)
                                    : undefined
                            }
                        >
                            {renderDetailBody(detailItem)}
                        </MobileFormScreen>
                    )}
                </>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    <PageHeader
                        title="Feedback & Tanggapan"
                        description={`Kirim pertanyaan, saran, atau kendala ke pengelola aplikasi${unit_name ? ` — ${unit_name}` : ''}.`}
                        actions={
                            <div className="flex flex-wrap items-center gap-2">
                                <StatusBadge tone="warning">
                                    Open: {counts.open}
                                </StatusBadge>
                                <StatusBadge tone="success">
                                    Closed: {counts.closed}
                                </StatusBadge>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => setCreateOpen(true)}
                                    className="gap-1.5"
                                >
                                    <Plus className="size-4" />
                                    Kirim Feedback
                                </Button>
                            </div>
                        }
                    />

                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        <FilterBar
                            searchValue={search}
                            onSearchChange={setSearch}
                            searchPlaceholder="Cari judul, isi, atau tanggapan…"
                            isFiltered={isFiltered}
                            onReset={resetFilters}
                        >
                            <FilterSelect
                                value={statusFilter}
                                onChange={setStatusFilter}
                                placeholder="Status"
                                allLabel="Semua Status"
                                options={STATUS_OPTIONS}
                            />
                            <FilterSelect
                                value={categoryFilter}
                                onChange={setCategoryFilter}
                                placeholder="Kategori"
                                allLabel="Semua Kategori"
                                options={categories}
                            />
                        </FilterBar>

                        {filteredItems.length === 0 ? (
                            <EmptyState
                                title={
                                    items.length === 0
                                        ? 'Belum ada feedback'
                                        : 'Tidak ada hasil'
                                }
                                description={
                                    items.length === 0
                                        ? 'Sampaikan pertanyaan, saran, atau kendala agar segera ditindaklanjuti pengelola.'
                                        : 'Ubah kata kunci pencarian atau filter yang digunakan.'
                                }
                                action={
                                    items.length === 0 ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => setCreateOpen(true)}
                                        >
                                            <Plus className="size-4" />
                                            Kirim Feedback
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            onClick={resetFilters}
                                        >
                                            Reset Filter
                                        </Button>
                                    )
                                }
                            />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-[90px]">
                                            Status
                                        </TableHead>
                                        <TableHead className="w-[125px]">
                                            Kategori
                                        </TableHead>
                                        <TableHead className="min-w-[280px]">
                                            Judul & Pesan
                                        </TableHead>
                                        <TableHead className="w-[155px]">
                                            Waktu
                                        </TableHead>
                                        <TableHead className="w-[130px] text-right">
                                            Aksi
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {filteredItems.map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="align-top">
                                                <StatusBadge
                                                    tone={
                                                        item.status === 'open'
                                                            ? 'warning'
                                                            : 'success'
                                                    }
                                                >
                                                    {item.status === 'open'
                                                        ? 'Open'
                                                        : 'Closed'}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <StatusBadge
                                                    tone={categoryTone(
                                                        item.category,
                                                    )}
                                                >
                                                    {item.category_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setDetailItem(item)
                                                    }
                                                    className="text-left"
                                                >
                                                    <p className="font-medium text-foreground hover:text-primary">
                                                        {item.subject}
                                                    </p>
                                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                                        {item.message}
                                                    </p>
                                                </button>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                    {item.attachment_url && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setPreviewImage(
                                                                    {
                                                                        url: item.attachment_url!,
                                                                        title: item.subject,
                                                                    },
                                                                )
                                                            }
                                                            className="inline-flex items-center gap-1 text-primary hover:underline"
                                                        >
                                                            <ImageIcon className="size-3" />
                                                            Lampiran
                                                        </button>
                                                    )}
                                                    <span
                                                        className={
                                                            item.admin_reply
                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                : 'text-muted-foreground'
                                                        }
                                                    >
                                                        {item.admin_reply
                                                            ? 'Sudah ditanggapi'
                                                            : 'Menunggu tanggapan'}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top text-xs text-muted-foreground tabular-nums">
                                                {formatDateTime(
                                                    item.created_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right align-top">
                                                <div className="inline-flex items-center justify-end gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() =>
                                                            setDetailItem(item)
                                                        }
                                                    >
                                                        Detail
                                                    </Button>
                                                    {item.can_delete && (
                                                        <ConfirmDeleteDialog
                                                            action={feedbackRoutes.destroy.form(
                                                                item.id,
                                                            )}
                                                            title="Hapus Feedback?"
                                                            description={`Feedback "${item.subject}" akan dihapus permanen.`}
                                                        />
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </div>
                </div>
            )}

            {/* Desktop create dialog */}
            {!compact && (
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
                        <DialogTitle>Kirim Feedback & Tanggapan</DialogTitle>
                        <DialogDescription>
                            Tuliskan pertanyaan, saran, atau kendala penggunaan
                            aplikasi.
                        </DialogDescription>
                        <form onSubmit={handleFormSubmit} className="space-y-4">
                            {renderCreateFields()}
                            <DialogFooter className="gap-2 pt-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setCreateOpen(false)}
                                    disabled={submitting}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={submitting}>
                                    {submitting
                                        ? 'Mengirim…'
                                        : 'Kirim Feedback'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}

            {/* Desktop detail dialog */}
            {!compact && (
                <Dialog
                    open={detailItem !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDetailItem(null);
                        }
                    }}
                >
                    <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                        <DialogTitle>{detailItem?.subject}</DialogTitle>
                        <DialogDescription>
                            Detail kiriman dan tanggapan pengelola aplikasi.
                        </DialogDescription>
                        {detailItem && renderDetailBody(detailItem)}
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setDetailItem(null)}
                            >
                                Tutup
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}

            {/* Mobile delete confirmation */}
            <Dialog
                open={mobileDeleteOpen}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setMobileDeleteOpen(false);
                    }
                }}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogTitle>Hapus Feedback?</DialogTitle>
                    <DialogDescription>
                        Feedback &ldquo;{detailItem?.subject}&rdquo; akan
                        dihapus permanen.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setMobileDeleteOpen(false)}
                            disabled={deleting}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={confirmMobileDelete}
                            disabled={deleting}
                        >
                            {deleting ? 'Menghapus…' : 'Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Attachment preview dialog */}
            <Dialog
                open={previewImage !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPreviewImage(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-2xl">
                    <DialogTitle className="truncate">
                        Lampiran: {previewImage?.title}
                    </DialogTitle>
                    {previewImage && (
                        <div className="flex flex-col items-center gap-2">
                            <img
                                src={previewImage.url}
                                alt={previewImage.title}
                                className="max-h-[70vh] w-auto rounded-md border border-border object-contain"
                            />
                            <a
                                href={previewImage.url}
                                target="_blank"
                                rel="noreferrer"
                                className="text-xs font-medium text-primary hover:underline"
                            >
                                Buka di tab baru
                            </a>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
