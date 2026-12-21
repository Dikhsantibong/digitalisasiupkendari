import { Head, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    Image as ImageIcon,
    RotateCcw,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { DataPagination } from '@/components/data-pagination';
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
import { useIndexFilters } from '@/hooks/use-index-filters';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { formatDateTime } from '@/lib/format';
import adminFeedbackRoutes from '@/routes/admin/feedback';
import type { Paginated, Tone } from '@/types';

type CategoryOption = {
    value: string;
    label: string;
};

type UnitOption = {
    id: number;
    name: string;
};

type FeedbackRow = {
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
    unit_id: number | null;
    unit_name: string | null;
    user: { id: number; name: string; email: string } | null;
    created_at: string | null;
    updated_at: string | null;
};

type Props = {
    items: Paginated<FeedbackRow>;
    counts: { all: number; open: number; closed: number };
    filters: {
        status: 'all' | 'open' | 'closed';
        category: string;
        unit_id: number | null;
        search: string;
    };
    units: UnitOption[];
    categories: CategoryOption[];
};

const STATUS_OPTIONS = [
    { value: 'open', label: 'Open' },
    { value: 'closed', label: 'Closed' },
];

const STATUS_LABELS: Record<string, string> = {
    all: 'Semua',
    open: 'Open',
    closed: 'Closed',
};

const categoryTone = (category: string): Tone => {
    switch (category) {
        case 'kendala':
            return 'danger';
        case 'saran':
            return 'info';
        case 'pertanyaan':
            return 'neutral';
        default:
            return 'neutral';
    }
};

export default function AdminFeedbackIndex({
    items,
    counts,
    filters,
    units,
    categories,
}: Props) {
    const compact = useCompactLayout();
    const { errors } = usePage().props as { errors?: Record<string, string> };

    const { values, setFilter, setSearch, reset, isFiltered } = useIndexFilters(
        adminFeedbackRoutes.index().url,
        {
            search: filters.search || undefined,
            status: filters.status !== 'all' ? filters.status : undefined,
            unit_id: filters.unit_id ? String(filters.unit_id) : undefined,
            category: filters.category || undefined,
        },
    );

    const [activeItem, setActiveItem] = useState<FeedbackRow | null>(null);
    const [replyText, setReplyText] = useState('');
    const [replyStatus, setReplyStatus] = useState<'open' | 'closed'>('open');
    const [saving, setSaving] = useState(false);

    const [mobileDeleteOpen, setMobileDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const [previewImage, setPreviewImage] = useState<{
        url: string;
        title: string;
    } | null>(null);

    const openReply = (row: FeedbackRow) => {
        setActiveItem(row);
        setReplyText(row.admin_reply ?? '');
        setReplyStatus(row.status);
    };

    const submitUpdate = (targetStatus: 'open' | 'closed') => {
        if (!activeItem) {
            return;
        }

        setSaving(true);

        router.patch(
            adminFeedbackRoutes.update(activeItem.id).url,
            {
                status: targetStatus,
                admin_reply: replyText,
            },
            {
                preserveScroll: true,
                onSuccess: () => setActiveItem(null),
                onFinish: () => setSaving(false),
            },
        );
    };

    const quickToggleStatus = (row: FeedbackRow) => {
        const nextStatus = row.status === 'open' ? 'closed' : 'open';

        router.patch(
            adminFeedbackRoutes.update(row.id).url,
            {
                status: nextStatus,
                admin_reply: row.admin_reply ?? '',
            },
            { preserveScroll: true },
        );
    };

    const confirmMobileDelete = () => {
        if (!activeItem) {
            return;
        }

        setDeleting(true);

        router.delete(adminFeedbackRoutes.destroy(activeItem.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                setMobileDeleteOpen(false);
                setActiveItem(null);
            },
            onFinish: () => setDeleting(false),
        });
    };

    const renderReplyBody = (row: FeedbackRow) => (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-1.5">
                <StatusBadge
                    tone={row.status === 'open' ? 'warning' : 'success'}
                >
                    {row.status === 'open' ? 'Open' : 'Closed'}
                </StatusBadge>
                <StatusBadge tone={categoryTone(row.category)}>
                    {row.category_label}
                </StatusBadge>
                <span className="text-xs text-muted-foreground">
                    {formatDateTime(row.created_at)}
                </span>
            </div>

            <div className="rounded-md border border-border bg-secondary/50 p-3">
                <p className="mb-1 text-xs text-muted-foreground">
                    {row.user?.name ?? '-'}
                    {row.role_label ? ` · ${row.role_label}` : ''}
                    {row.unit_name ? ` · ${row.unit_name}` : ''}
                </p>
                <p className="text-[13px] leading-relaxed whitespace-pre-wrap text-foreground">
                    {row.message}
                </p>
            </div>

            {row.attachment_url && (
                <div>
                    <button
                        type="button"
                        onClick={() =>
                            setPreviewImage({
                                url: row.attachment_url!,
                                title: row.subject,
                            })
                        }
                        className="inline-flex items-center gap-2 rounded-md border border-border bg-card p-1.5 pr-3 text-xs font-medium text-foreground hover:bg-secondary"
                    >
                        <img
                            src={row.attachment_url}
                            alt={row.subject}
                            className="size-10 rounded object-cover"
                        />
                        <span className="inline-flex items-center gap-1">
                            <ImageIcon className="size-3.5 text-muted-foreground" />
                            Lihat Lampiran
                        </span>
                    </button>
                </div>
            )}

            <FormField
                label="Tanggapan / Catatan Update"
                htmlFor="admin-fb-reply"
                error={errors?.admin_reply}
                hint={
                    row.replied_at
                        ? `Terakhir dibalas ${row.replied_by_name ?? 'Admin'} · ${formatDateTime(row.replied_at)}`
                        : undefined
                }
            >
                <Textarea
                    id="admin-fb-reply"
                    value={replyText}
                    onChange={(event) => setReplyText(event.target.value)}
                    placeholder="Tuliskan jawaban atau informasi tindak lanjut…"
                    rows={4}
                    maxLength={3000}
                />
            </FormField>

            <FormField label="Status">
                <ChoiceChips
                    options={['open', 'closed']}
                    value={replyStatus}
                    onChange={(next) => {
                        if (next === 'open' || next === 'closed') {
                            setReplyStatus(next);
                        }
                    }}
                    labels={{ open: 'Open', closed: 'Closed' }}
                    tone={(opt) =>
                        opt === 'open'
                            ? 'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-500/50 dark:bg-amber-500/15 dark:text-amber-300'
                            : 'border-emerald-400 bg-emerald-50 text-emerald-800 dark:border-emerald-500/50 dark:bg-emerald-500/15 dark:text-emerald-300'
                    }
                />
            </FormField>
        </div>
    );

    const statusChipValue = values.status ?? 'all';

    return (
        <>
            <Head title="Kelola Feedback & Tanggapan" />

            {compact ? (
                <>
                    <MobileEntryList
                        heading="Feedback Masuk"
                        count={items.data.length}
                        canWrite={false}
                        empty={
                            isFiltered
                                ? 'Tidak ada feedback sesuai filter.'
                                : 'Belum ada feedback yang masuk.'
                        }
                        above={
                            <div className="flex flex-col gap-2">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        type="search"
                                        value={values.search ?? ''}
                                        onChange={(event) =>
                                            setSearch(
                                                'search',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="Cari judul, isi, atau pengirim…"
                                        className="h-9 bg-card pl-8 text-[13px]"
                                    />
                                </div>
                                <ChoiceChips
                                    options={['all', 'open', 'closed']}
                                    value={statusChipValue}
                                    onChange={(next) =>
                                        setFilter(
                                            'status',
                                            next === '' || next === 'all'
                                                ? undefined
                                                : next,
                                        )
                                    }
                                    labels={{
                                        all: `${STATUS_LABELS.all} (${counts.all})`,
                                        open: `${STATUS_LABELS.open} (${counts.open})`,
                                        closed: `${STATUS_LABELS.closed} (${counts.closed})`,
                                    }}
                                />
                                <div className="grid grid-cols-2 gap-2">
                                    <Select
                                        value={values.unit_id ?? 'all'}
                                        onValueChange={(next) =>
                                            setFilter(
                                                'unit_id',
                                                next === 'all'
                                                    ? undefined
                                                    : next,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            size="sm"
                                            className="h-9 w-full bg-card text-[13px]"
                                        >
                                            <SelectValue placeholder="Semua Unit" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                Semua Unit
                                            </SelectItem>
                                            {units.map((unit) => (
                                                <SelectItem
                                                    key={unit.id}
                                                    value={String(unit.id)}
                                                >
                                                    {unit.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Select
                                        value={values.category ?? 'all'}
                                        onValueChange={(next) =>
                                            setFilter(
                                                'category',
                                                next === 'all'
                                                    ? undefined
                                                    : next,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            size="sm"
                                            className="h-9 w-full bg-card text-[13px]"
                                        >
                                            <SelectValue placeholder="Semua Kategori" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                Semua Kategori
                                            </SelectItem>
                                            {categories.map((cat) => (
                                                <SelectItem
                                                    key={cat.value}
                                                    value={cat.value}
                                                >
                                                    {cat.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                        }
                    >
                        {items.data.map((row) => (
                            <MobileEntryCard
                                key={row.id}
                                title={row.subject}
                                subtitle={row.message}
                                badge={
                                    <EntryBadge
                                        tone={
                                            row.status === 'open'
                                                ? 'open'
                                                : 'done'
                                        }
                                    >
                                        {row.status === 'open'
                                            ? 'Open'
                                            : 'Closed'}
                                    </EntryBadge>
                                }
                                meta={[
                                    [
                                        'Pengirim',
                                        [row.user?.name, row.unit_name]
                                            .filter(Boolean)
                                            .join(' · ') || '—',
                                    ],
                                    ['Kategori', row.category_label],
                                    ['Waktu', formatDateTime(row.created_at)],
                                    [
                                        'Balasan',
                                        row.admin_reply
                                            ? 'Sudah dibalas'
                                            : 'Belum dibalas',
                                    ],
                                ]}
                                onClick={() => openReply(row)}
                            />
                        ))}
                    </MobileEntryList>

                    {items.last_page > 1 && (
                        <div className="px-4 pb-6">
                            <div className="overflow-hidden rounded-md border border-border bg-card">
                                <DataPagination meta={items} />
                            </div>
                        </div>
                    )}

                    {activeItem && (
                        <MobileFormScreen
                            title={activeItem.subject}
                            subtitle={`${activeItem.user?.name ?? '-'} · ${activeItem.category_label}`}
                            onBack={() => setActiveItem(null)}
                            onSave={() => submitUpdate(replyStatus)}
                            saveLabel="Simpan"
                            saving={saving}
                            onDelete={() => setMobileDeleteOpen(true)}
                            extraAction={
                                activeItem.status === 'open' ? (
                                    <Button
                                        size="lg"
                                        type="button"
                                        onClick={() => submitUpdate('closed')}
                                        disabled={saving}
                                        className="bg-emerald-600 text-white hover:bg-emerald-700"
                                    >
                                        <CheckCircle2 className="size-4" />
                                        Simpan & Close
                                    </Button>
                                ) : undefined
                            }
                        >
                            {renderReplyBody(activeItem)}
                        </MobileFormScreen>
                    )}
                </>
            ) : (
                <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                    <PageHeader
                        title="Kelola Feedback & Tanggapan"
                        description="Tinjau, tanggapi, dan perbarui status pertanyaan, saran, serta kendala dari Operator, Harmes, Harlist, dan Koordinator."
                        actions={
                            <div className="flex flex-wrap items-center gap-1.5">
                                <StatusBadge tone="warning">
                                    Open: {counts.open}
                                </StatusBadge>
                                <StatusBadge tone="success">
                                    Closed: {counts.closed}
                                </StatusBadge>
                                <StatusBadge tone="neutral">
                                    Total: {counts.all}
                                </StatusBadge>
                            </div>
                        }
                    />

                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        <FilterBar
                            searchValue={values.search ?? ''}
                            onSearchChange={(value) =>
                                setSearch('search', value)
                            }
                            searchPlaceholder="Cari judul, isi, balasan, atau pengirim…"
                            isFiltered={isFiltered}
                            onReset={reset}
                        >
                            <FilterSelect
                                value={values.status}
                                onChange={(value) => setFilter('status', value)}
                                placeholder="Status"
                                allLabel="Semua Status"
                                options={STATUS_OPTIONS}
                            />
                            <FilterSelect
                                value={values.unit_id}
                                onChange={(value) =>
                                    setFilter('unit_id', value)
                                }
                                placeholder="Unit"
                                allLabel="Semua Unit"
                                options={units.map((unit) => ({
                                    value: String(unit.id),
                                    label: unit.name,
                                }))}
                            />
                            <FilterSelect
                                value={values.category}
                                onChange={(value) =>
                                    setFilter('category', value)
                                }
                                placeholder="Kategori"
                                allLabel="Semua Kategori"
                                options={categories}
                            />
                        </FilterBar>

                        {items.data.length === 0 ? (
                            <EmptyState
                                title={
                                    isFiltered
                                        ? 'Tidak ada hasil'
                                        : 'Belum ada feedback'
                                }
                                description={
                                    isFiltered
                                        ? 'Ubah kata kunci pencarian atau filter yang digunakan.'
                                        : 'Feedback dari Operator, Harmes, Harlist, dan Koordinator akan muncul di sini.'
                                }
                                action={
                                    isFiltered ? (
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            onClick={reset}
                                        >
                                            Reset Filter
                                        </Button>
                                    ) : undefined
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
                                        <TableHead className="min-w-[260px]">
                                            Judul & Pesan
                                        </TableHead>
                                        <TableHead className="min-w-[180px]">
                                            Pengirim
                                        </TableHead>
                                        <TableHead className="w-[145px]">
                                            Waktu
                                        </TableHead>
                                        <TableHead className="w-[190px] text-right">
                                            Aksi
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {items.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="align-top">
                                                <StatusBadge
                                                    tone={
                                                        row.status === 'open'
                                                            ? 'warning'
                                                            : 'success'
                                                    }
                                                >
                                                    {row.status === 'open'
                                                        ? 'Open'
                                                        : 'Closed'}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <StatusBadge
                                                    tone={categoryTone(
                                                        row.category,
                                                    )}
                                                >
                                                    {row.category_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openReply(row)
                                                    }
                                                    className="text-left"
                                                >
                                                    <p className="font-medium text-foreground hover:text-primary">
                                                        {row.subject}
                                                    </p>
                                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                                        {row.message}
                                                    </p>
                                                </button>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                                    {row.attachment_url && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setPreviewImage(
                                                                    {
                                                                        url: row.attachment_url!,
                                                                        title: row.subject,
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
                                                            row.admin_reply
                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                : 'text-muted-foreground'
                                                        }
                                                    >
                                                        {row.admin_reply
                                                            ? 'Sudah dibalas'
                                                            : 'Belum dibalas'}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell className="align-top">
                                                <p className="font-medium text-foreground">
                                                    {row.user?.name ?? '—'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        row.role_label,
                                                        row.unit_name,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '—'}
                                                </p>
                                            </TableCell>
                                            <TableCell className="align-top text-xs text-muted-foreground tabular-nums">
                                                {formatDateTime(row.created_at)}
                                            </TableCell>
                                            <TableCell className="text-right align-top">
                                                <div className="inline-flex items-center justify-end gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() =>
                                                            openReply(row)
                                                        }
                                                    >
                                                        Tanggapi
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            quickToggleStatus(
                                                                row,
                                                            )
                                                        }
                                                        title={
                                                            row.status ===
                                                            'open'
                                                                ? 'Tutup feedback'
                                                                : 'Buka kembali'
                                                        }
                                                        aria-label={
                                                            row.status ===
                                                            'open'
                                                                ? 'Close'
                                                                : 'Buka kembali'
                                                        }
                                                    >
                                                        {row.status ===
                                                        'open' ? (
                                                            'Close'
                                                        ) : (
                                                            <RotateCcw className="size-3.5" />
                                                        )}
                                                    </Button>
                                                    <ConfirmDeleteDialog
                                                        action={adminFeedbackRoutes.destroy.form(
                                                            row.id,
                                                        )}
                                                        title="Hapus Feedback?"
                                                        description={`Feedback "${row.subject}" akan dihapus permanen beserta lampirannya.`}
                                                    />
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}

                        <DataPagination meta={items} />
                    </div>
                </div>
            )}

            {/* Desktop detail & reply dialog */}
            {!compact && (
                <Dialog
                    open={activeItem !== null}
                    onOpenChange={(open) => {
                        if (!open && !saving) {
                            setActiveItem(null);
                        }
                    }}
                >
                    <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                        <DialogTitle>{activeItem?.subject}</DialogTitle>
                        <DialogDescription>
                            Tinjau isi pesan dan perbarui tanggapan atau status.
                        </DialogDescription>
                        {activeItem && renderReplyBody(activeItem)}
                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setActiveItem(null)}
                                disabled={saving}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => submitUpdate(replyStatus)}
                                disabled={saving}
                            >
                                {saving ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                            {activeItem?.status === 'open' && (
                                <Button
                                    type="button"
                                    onClick={() => submitUpdate('closed')}
                                    disabled={saving}
                                    className="bg-emerald-600 text-white hover:bg-emerald-700"
                                >
                                    <CheckCircle2 className="size-4" />
                                    Simpan & Close
                                </Button>
                            )}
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
                        Feedback &ldquo;{activeItem?.subject}&rdquo; akan
                        dihapus permanen beserta lampirannya.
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
