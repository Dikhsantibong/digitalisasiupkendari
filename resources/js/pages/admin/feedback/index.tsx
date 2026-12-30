import { Head, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Image as ImageIcon,
    MessageSquare,
    RotateCcw,
    Search,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { ConfirmDeleteDialog } from '@/components/confirm-delete-dialog';
import { DataPagination } from '@/components/data-pagination';
import { EmptyState } from '@/components/empty-state';
import { FeedbackChatView } from '@/components/feedback-chat';
import type { FeedbackChatMessage } from '@/components/feedback-chat';
import { FilterBar, FilterSelect } from '@/components/filter-bar';
import { ChoiceChips } from '@/components/mobile/choice-chips';
import {
    EntryBadge,
    MobileEntryCard,
    MobileEntryList,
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
    messages: FeedbackChatMessage[];
    reply_count: number;
    last_reply_is_admin: boolean | null;
    last_message_at: string | null;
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

    const [activeId, setActiveId] = useState<number | null>(null);
    const [togglingStatus, setTogglingStatus] = useState(false);

    const [mobileDeleteOpen, setMobileDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const activeItem = useMemo(
        () =>
            activeId === null
                ? null
                : (items.data.find((row) => row.id === activeId) ?? null),
        [items.data, activeId],
    );

    const openChat = (row: FeedbackRow) => {
        setActiveId(row.id);
    };

    const setRowStatus = (row: FeedbackRow, nextStatus: 'open' | 'closed') => {
        setTogglingStatus(true);

        router.patch(
            adminFeedbackRoutes.update(row.id).url,
            {
                status: nextStatus,
                admin_reply: row.admin_reply ?? '',
            },
            {
                preserveScroll: true,
                onFinish: () => setTogglingStatus(false),
            },
        );
    };

    const quickToggleStatus = (row: FeedbackRow) => {
        setRowStatus(row, row.status === 'open' ? 'closed' : 'open');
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
                setActiveId(null);
            },
            onFinish: () => setDeleting(false),
        });
    };

    const replyStatusLabel = (row: FeedbackRow) => {
        if (row.reply_count > 0) {
            if (row.status === 'open' && row.last_reply_is_admin === false) {
                return `${row.reply_count} balasan · Balasan baru`;
            }

            return `${row.reply_count} balasan`;
        }

        if (row.admin_reply) {
            return 'Sudah dibalas';
        }

        return 'Belum dibalas';
    };

    const replyStatusClass = (row: FeedbackRow) => {
        if (row.status === 'open' && row.last_reply_is_admin === false) {
            return 'font-medium text-primary';
        }

        if (row.reply_count > 0 || row.admin_reply) {
            return 'text-emerald-700 dark:text-emerald-400';
        }

        return 'text-muted-foreground';
    };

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
                                    [
                                        'Pesan Terakhir',
                                        formatDateTime(
                                            row.last_message_at ??
                                                row.created_at,
                                        ),
                                    ],
                                    ['Obrolan', replyStatusLabel(row)],
                                ]}
                                onClick={() => openChat(row)}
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
                        <div
                            role="dialog"
                            aria-modal="true"
                            className="screen-rise fixed inset-0 z-40 flex flex-col bg-background"
                        >
                            <header className="flex h-14 shrink-0 items-center gap-2 border-b border-border bg-background px-2 pt-[var(--impersonation-h,0px)]">
                                <button
                                    type="button"
                                    onClick={() => setActiveId(null)}
                                    className="flex size-10 shrink-0 items-center justify-center rounded-full text-foreground active:bg-muted"
                                    aria-label="Kembali ke daftar"
                                >
                                    <ArrowLeft className="size-5" />
                                </button>
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-[15px] leading-tight font-semibold text-foreground">
                                        {activeItem.subject}
                                    </p>
                                    <p className="truncate text-[11px] text-muted-foreground">
                                        {activeItem.user?.name ?? '-'} ·{' '}
                                        {activeItem.category_label}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setMobileDeleteOpen(true)}
                                    className="flex size-10 shrink-0 items-center justify-center rounded-full text-destructive active:bg-muted"
                                    aria-label="Hapus feedback"
                                >
                                    <Trash2 className="size-5" />
                                </button>
                            </header>
                            <FeedbackChatView
                                key={activeItem.id}
                                thread={{
                                    ...activeItem,
                                    sender_name:
                                        activeItem.user?.name ?? 'Pengguna',
                                }}
                                viewerRole="admin"
                                replyActionUrl={
                                    adminFeedbackRoutes.reply(activeItem.id).url
                                }
                                canReply={activeItem.status === 'open'}
                                compact
                                errors={errors}
                                togglingStatus={togglingStatus}
                                onCloseThread={() =>
                                    setRowStatus(activeItem, 'closed')
                                }
                                onReopenThread={() =>
                                    setRowStatus(activeItem, 'open')
                                }
                            />
                        </div>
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
                                                        openChat(row)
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
                                                            data-photo={
                                                                row.attachment_url
                                                            }
                                                            data-photo-title={
                                                                row.subject
                                                            }
                                                            className="inline-flex items-center gap-1 text-primary hover:underline"
                                                        >
                                                            <ImageIcon className="size-3" />
                                                            Lampiran
                                                        </button>
                                                    )}
                                                    <span
                                                        className={replyStatusClass(
                                                            row,
                                                        )}
                                                    >
                                                        {replyStatusLabel(row)}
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
                                                {formatDateTime(
                                                    row.last_message_at ??
                                                        row.created_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right align-top">
                                                <div className="inline-flex items-center justify-end gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="secondary"
                                                        className="gap-1.5"
                                                        onClick={() =>
                                                            openChat(row)
                                                        }
                                                    >
                                                        <MessageSquare className="size-3.5" />
                                                        Chat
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

            {/* Desktop detail & chat dialog */}
            {!compact && (
                <Dialog
                    open={activeItem !== null}
                    onOpenChange={(open) => {
                        if (!open && !togglingStatus) {
                            setActiveId(null);
                        }
                    }}
                >
                    <DialogContent className="flex h-[82vh] max-h-[700px] flex-col gap-0 overflow-hidden p-0 sm:max-w-2xl">
                        <div className="shrink-0 border-b border-border px-5 pt-4 pr-10 pb-3">
                            <DialogTitle className="truncate">
                                {activeItem?.subject}
                            </DialogTitle>
                            <DialogDescription className="mt-0.5">
                                Percakapan dua arah dengan pengguna.
                            </DialogDescription>
                        </div>
                        {activeItem && (
                            <FeedbackChatView
                                key={activeItem.id}
                                thread={{
                                    ...activeItem,
                                    sender_name:
                                        activeItem.user?.name ?? 'Pengguna',
                                }}
                                viewerRole="admin"
                                replyActionUrl={
                                    adminFeedbackRoutes.reply(activeItem.id).url
                                }
                                canReply={activeItem.status === 'open'}
                                errors={errors}
                                togglingStatus={togglingStatus}
                                onCloseThread={() =>
                                    setRowStatus(activeItem, 'closed')
                                }
                                onReopenThread={() =>
                                    setRowStatus(activeItem, 'open')
                                }
                            />
                        )}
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
        </>
    );
}
