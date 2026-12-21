import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Image as ImageIcon,
    MessageSquareText,
    RotateCcw,
    Search,
    Trash2,
    X,
} from 'lucide-react';
import { useState } from 'react';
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
import adminFeedbackRoutes from '@/routes/admin/feedback';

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

type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

type PaginatedFeedback = {
    data: FeedbackRow[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
};

type Props = {
    items: PaginatedFeedback;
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

export default function AdminFeedbackIndex({
    items,
    counts,
    filters,
    units,
    categories,
}: Props) {
    const compact = useCompactLayout();
    const { errors } = usePage().props as { errors?: Record<string, string> };

    const [searchText, setSearchText] = useState(filters.search);
    const [activeItem, setActiveItem] = useState<FeedbackRow | null>(null);
    const [replyText, setReplyText] = useState('');
    const [replyStatus, setReplyStatus] = useState<'open' | 'closed'>('open');
    const [saving, setSaving] = useState(false);

    const [deleteTarget, setDeleteTarget] = useState<FeedbackRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const [previewImage, setPreviewImage] = useState<{
        url: string;
        title: string;
    } | null>(null);

    const applyFilters = (next: Partial<Props['filters']>) => {
        const merged = {
            status: next.status ?? filters.status,
            category: next.category ?? filters.category,
            unit_id:
                next.unit_id !== undefined ? next.unit_id : filters.unit_id,
            search: next.search !== undefined ? next.search : filters.search,
        };

        const query: Record<string, string | number> = {};

        if (merged.status !== 'all') {
            query.status = merged.status;
        }

        if (merged.category !== '') {
            query.category = merged.category;
        }

        if (merged.unit_id) {
            query.unit_id = merged.unit_id;
        }

        if (merged.search.trim() !== '') {
            query.search = merged.search.trim();
        }

        router.get(adminFeedbackRoutes.index().url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const openReplyDialog = (row: FeedbackRow) => {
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

    const handleDelete = () => {
        if (!deleteTarget) {
            return;
        }

        setDeleting(true);

        router.delete(adminFeedbackRoutes.destroy(deleteTarget.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteTarget(null);

                if (activeItem?.id === deleteTarget.id) {
                    setActiveItem(null);
                }
            },
            onFinish: () => setDeleting(false),
        });
    };

    const hasActiveFilter =
        filters.status !== 'all' ||
        filters.category !== '' ||
        filters.unit_id !== null ||
        filters.search !== '';

    return (
        <>
            <Head title="Kelola Feedback & Tanggapan" />
            <div
                className={cn(
                    'flex flex-1 flex-col gap-4',
                    compact ? 'px-3 pt-3 pb-8' : 'p-4 md:p-6',
                )}
            >
                {compact ? (
                    <div className="rounded-2xl border border-border bg-card p-3.5 shadow-sm">
                        <p className="text-[15px] font-semibold text-foreground">
                            Kelola Feedback & Tanggapan
                        </p>
                        <p className="mt-0.5 text-[12px] text-muted-foreground">
                            Seluruh pertanyaan, saran & kendala dari Operator,
                            Harmes, Harlist, dan Koordinator.
                        </p>
                    </div>
                ) : (
                    <PageHeader
                        title="Kelola Feedback & Tanggapan"
                        description="Tinjau, tanggapi, dan perbarui status (Open / Closed) seluruh pertanyaan, saran, serta kendala yang masuk dari Operator, Harmes, Harlist, dan Koordinator."
                    />
                )}

                <div className="grid grid-cols-3 gap-2.5 md:gap-4">
                    <Card className="border-border/80">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-muted-foreground md:text-xs">
                                Total Masuk
                            </p>
                            <p className="mt-1 text-xl font-bold text-foreground md:text-2xl">
                                {counts.all}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-amber-200/80 bg-amber-50/40 dark:border-amber-500/30 dark:bg-amber-500/5">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-amber-800 md:text-xs dark:text-amber-300">
                                Open (Menunggu)
                            </p>
                            <p className="mt-1 text-xl font-bold text-amber-700 md:text-2xl dark:text-amber-300">
                                {counts.open}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-emerald-200/80 bg-emerald-50/40 dark:border-emerald-500/30 dark:bg-emerald-500/5">
                        <CardContent className="p-3 md:p-4">
                            <p className="text-[11px] font-medium text-emerald-800 md:text-xs dark:text-emerald-300">
                                Closed (Selesai)
                            </p>
                            <p className="mt-1 text-xl font-bold text-emerald-700 md:text-2xl dark:text-emerald-300">
                                {counts.closed}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Filter bar */}
                <Card className="border-border/80">
                    <CardContent className="flex flex-col gap-3 p-3 md:p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            {(
                                [
                                    {
                                        key: 'all',
                                        label: `Semua (${counts.all})`,
                                    },
                                    {
                                        key: 'open',
                                        label: `Open (${counts.open})`,
                                    },
                                    {
                                        key: 'closed',
                                        label: `Closed (${counts.closed})`,
                                    },
                                ] as {
                                    key: 'all' | 'open' | 'closed';
                                    label: string;
                                }[]
                            ).map((tab) => (
                                <button
                                    key={tab.key}
                                    type="button"
                                    onClick={() =>
                                        applyFilters({ status: tab.key })
                                    }
                                    className={cn(
                                        'rounded-full border px-3 py-1.5 text-xs font-medium transition',
                                        filters.status === tab.key
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                    )}
                                >
                                    {tab.label}
                                </button>
                            ))}

                            {hasActiveFilter && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSearchText('');
                                        router.get(
                                            adminFeedbackRoutes.index().url,
                                            {},
                                            { replace: true },
                                        );
                                    }}
                                    className="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <X className="size-3.5" />
                                    Reset Filter
                                </button>
                            )}
                        </div>

                        <div className="grid gap-2.5 md:grid-cols-[1fr_220px_190px]">
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    applyFilters({ search: searchText });
                                }}
                                className="relative flex items-center"
                            >
                                <Search className="pointer-events-none absolute left-3 size-4 text-muted-foreground" />
                                <Input
                                    value={searchText}
                                    onChange={(e) =>
                                        setSearchText(e.target.value)
                                    }
                                    placeholder="Cari judul, isi, balasan, atau nama pengirim…"
                                    className="pr-16 pl-9"
                                />
                                <Button
                                    type="submit"
                                    size="sm"
                                    variant="ghost"
                                    className="absolute right-1 h-7 px-2 text-xs"
                                >
                                    Cari
                                </Button>
                            </form>

                            <Select
                                value={
                                    filters.unit_id
                                        ? String(filters.unit_id)
                                        : 'all'
                                }
                                onValueChange={(value) =>
                                    applyFilters({
                                        unit_id:
                                            value === 'all'
                                                ? null
                                                : Number(value),
                                    })
                                }
                            >
                                <SelectTrigger>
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
                                value={filters.category || 'all'}
                                onValueChange={(value) =>
                                    applyFilters({
                                        category: value === 'all' ? '' : value,
                                    })
                                }
                            >
                                <SelectTrigger>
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
                    </CardContent>
                </Card>

                {items.data.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center justify-center px-4 py-12 text-center">
                            <div className="mb-3 flex size-12 items-center justify-center rounded-full bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                                <MessageSquareText className="size-6" />
                            </div>
                            <h3 className="text-sm font-semibold text-foreground md:text-base">
                                Tidak ada feedback ditemukan
                            </h3>
                            <p className="mt-1 max-w-sm text-xs text-muted-foreground md:text-sm">
                                {hasActiveFilter
                                    ? 'Coba ubah kata kunci pencarian atau reset filter.'
                                    : 'Feedback dari Operator, Harmes, Harlist, dan Koordinator akan muncul di sini.'}
                            </p>
                        </CardContent>
                    </Card>
                ) : compact ? (
                    <div className="flex flex-col gap-3">
                        {items.data.map((row) => (
                            <Card key={row.id} className="border-border/80">
                                <CardContent className="flex flex-col gap-2.5 p-3.5">
                                    <div className="flex flex-wrap items-center justify-between gap-1.5">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'gap-1 text-[11px] font-semibold',
                                                    statusBadgeClass(
                                                        row.status,
                                                    ),
                                                )}
                                            >
                                                {row.status === 'open' ? (
                                                    <Clock className="size-3" />
                                                ) : (
                                                    <CheckCircle2 className="size-3" />
                                                )}
                                                {row.status === 'open'
                                                    ? 'Open'
                                                    : 'Closed'}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'text-[11px]',
                                                    categoryBadgeClass(
                                                        row.category,
                                                    ),
                                                )}
                                            >
                                                {row.category_label}
                                            </Badge>
                                        </div>
                                        <span className="text-[11px] text-muted-foreground">
                                            {formatDateTimeWita(row.created_at)}
                                        </span>
                                    </div>

                                    <div>
                                        <p className="text-sm font-semibold text-foreground">
                                            {row.subject}
                                        </p>
                                        <p className="mt-0.5 text-[12px] text-muted-foreground">
                                            {row.user?.name ?? '-'}
                                            {row.role_label
                                                ? ` · ${row.role_label}`
                                                : ''}
                                            {row.unit_name
                                                ? ` · ${row.unit_name}`
                                                : ''}
                                        </p>
                                    </div>

                                    <p className="line-clamp-3 text-[12.5px] whitespace-pre-wrap text-foreground/90">
                                        {row.message}
                                    </p>

                                    {row.attachment_url && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setPreviewImage({
                                                    url: row.attachment_url!,
                                                    title: row.subject,
                                                })
                                            }
                                            className="inline-flex w-fit items-center gap-1.5 rounded-md border border-border bg-muted/40 px-2.5 py-1 text-[11px] font-medium text-foreground"
                                        >
                                            <ImageIcon className="size-3.5 text-muted-foreground" />
                                            Ada Lampiran Foto
                                        </button>
                                    )}

                                    {row.admin_reply && (
                                        <div className="rounded-lg border border-primary/20 bg-primary/5 px-2.5 py-2 text-[12px] text-foreground">
                                            <span className="font-semibold text-primary">
                                                Balasan:{' '}
                                            </span>
                                            <span className="line-clamp-2">
                                                {row.admin_reply}
                                            </span>
                                        </div>
                                    )}

                                    <div className="flex items-center gap-2 pt-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="flex-1"
                                            onClick={() => openReplyDialog(row)}
                                        >
                                            Tanggapi / Update
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                quickToggleStatus(row)
                                            }
                                        >
                                            {row.status === 'open'
                                                ? 'Close'
                                                : 'Buka'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            className="size-8 shrink-0 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                            onClick={() => setDeleteTarget(row)}
                                            aria-label="Hapus feedback"
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <Card className="overflow-hidden border-border/80">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border bg-muted/50 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    <tr>
                                        <th className="w-[100px] px-4 py-3">
                                            Status
                                        </th>
                                        <th className="w-[125px] px-4 py-3">
                                            Kategori
                                        </th>
                                        <th className="min-w-[260px] px-4 py-3">
                                            Judul & Pesan
                                        </th>
                                        <th className="min-w-[180px] px-4 py-3">
                                            Pengirim
                                        </th>
                                        <th className="w-[155px] px-4 py-3">
                                            Waktu
                                        </th>
                                        <th className="w-[230px] px-4 py-3 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {items.data.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="transition hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3 align-top">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'gap-1 text-[11px] font-semibold',
                                                        statusBadgeClass(
                                                            row.status,
                                                        ),
                                                    )}
                                                >
                                                    {row.status === 'open' ? (
                                                        <Clock className="size-3" />
                                                    ) : (
                                                        <CheckCircle2 className="size-3" />
                                                    )}
                                                    {row.status === 'open'
                                                        ? 'Open'
                                                        : 'Closed'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'text-[11px]',
                                                        categoryBadgeClass(
                                                            row.category,
                                                        ),
                                                    )}
                                                >
                                                    {row.category_label}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openReplyDialog(row)
                                                    }
                                                    className="text-left"
                                                >
                                                    <p className="font-semibold text-foreground hover:text-primary">
                                                        {row.subject}
                                                    </p>
                                                    <p className="mt-0.5 line-clamp-2 text-xs text-muted-foreground">
                                                        {row.message}
                                                    </p>
                                                </button>
                                                <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[11px]">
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
                                                            className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                                        >
                                                            <ImageIcon className="size-3" />
                                                            Lampiran Foto
                                                        </button>
                                                    )}
                                                    {row.admin_reply ? (
                                                        <span className="text-emerald-700 dark:text-emerald-400">
                                                            Sudah ditanggapi
                                                        </span>
                                                    ) : (
                                                        <span className="text-amber-700 dark:text-amber-400">
                                                            Belum dibalas
                                                        </span>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 align-top">
                                                <p className="font-medium text-foreground">
                                                    {row.user?.name ?? '-'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {row.role_label ?? '-'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {row.unit_name ?? '-'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 align-top text-xs text-muted-foreground">
                                                {formatDateTimeWita(
                                                    row.created_at,
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right align-top">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() =>
                                                            openReplyDialog(row)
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
                                                                : 'Buka kembali feedback'
                                                        }
                                                    >
                                                        {row.status ===
                                                        'open' ? (
                                                            'Close'
                                                        ) : (
                                                            <RotateCcw className="size-3.5" />
                                                        )}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="size-8 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                        onClick={() =>
                                                            setDeleteTarget(row)
                                                        }
                                                        aria-label="Hapus feedback"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                {items.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs text-muted-foreground">
                        <span>
                            Menampilkan {items.from ?? 0}–{items.to ?? 0} dari{' '}
                            {items.total} feedback
                        </span>
                        <div className="flex flex-wrap items-center gap-1">
                            {items.links.map((link, index) => (
                                <Link
                                    key={index}
                                    href={link.url ?? '#'}
                                    preserveScroll
                                    className={cn(
                                        'rounded-md border px-2.5 py-1 text-xs transition',
                                        link.active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-foreground hover:bg-muted',
                                        !link.url &&
                                            'pointer-events-none opacity-40',
                                    )}
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            {/* Modal Detail & Tanggapi */}
            <Dialog
                open={activeItem !== null}
                onOpenChange={(open) => {
                    if (!open && !saving) {
                        setActiveItem(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{activeItem?.subject}</DialogTitle>
                        <DialogDescription>
                            Dari {activeItem?.user?.name ?? '-'}
                            {activeItem?.role_label
                                ? ` (${activeItem.role_label})`
                                : ''}
                            {activeItem?.unit_name
                                ? ` · ${activeItem.unit_name}`
                                : ''}{' '}
                            ·{' '}
                            {formatDateTimeWita(activeItem?.created_at ?? null)}
                        </DialogDescription>
                    </DialogHeader>

                    {activeItem && (
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant="outline"
                                    className={cn(
                                        'gap-1 text-xs font-semibold',
                                        statusBadgeClass(activeItem.status),
                                    )}
                                >
                                    {activeItem.status === 'open' ? (
                                        <Clock className="size-3.5" />
                                    ) : (
                                        <CheckCircle2 className="size-3.5" />
                                    )}
                                    {activeItem.status === 'open'
                                        ? 'Open'
                                        : 'Closed'}
                                </Badge>
                                <Badge
                                    variant="outline"
                                    className={cn(
                                        'text-xs',
                                        categoryBadgeClass(activeItem.category),
                                    )}
                                >
                                    {activeItem.category_label}
                                </Badge>
                            </div>

                            <div className="rounded-xl border border-border bg-muted/30 p-3.5">
                                <p className="mb-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                    Isi Pesan
                                </p>
                                <p className="text-sm leading-relaxed whitespace-pre-wrap text-foreground">
                                    {activeItem.message}
                                </p>
                            </div>

                            {activeItem.attachment_url && (
                                <div className="space-y-1.5">
                                    <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                                        Lampiran Foto
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setPreviewImage({
                                                url: activeItem.attachment_url!,
                                                title: activeItem.subject,
                                            })
                                        }
                                        className="overflow-hidden rounded-xl border border-border transition hover:opacity-90"
                                    >
                                        <img
                                            src={activeItem.attachment_url}
                                            alt={activeItem.subject}
                                            className="max-h-56 w-auto object-contain"
                                        />
                                    </button>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="admin-fb-reply">
                                    Tanggapan / Catatan Update Pengelola
                                </Label>
                                <Textarea
                                    id="admin-fb-reply"
                                    value={replyText}
                                    onChange={(e) =>
                                        setReplyText(e.target.value)
                                    }
                                    placeholder="Tuliskan jawaban, informasi update aplikasi, atau keterangan tindak lanjut..."
                                    rows={4}
                                    maxLength={3000}
                                />
                                {errors?.admin_reply && (
                                    <p className="text-xs text-destructive">
                                        {errors.admin_reply}
                                    </p>
                                )}
                                {activeItem.replied_at && (
                                    <p className="text-[11px] text-muted-foreground">
                                        Terakhir ditanggapi oleh{' '}
                                        {activeItem.replied_by_name ?? 'Admin'}{' '}
                                        pada{' '}
                                        {formatDateTimeWita(
                                            activeItem.replied_at,
                                        )}
                                        .
                                    </p>
                                )}
                            </div>

                            <div className="space-y-1.5">
                                <Label>Status Tindak Lanjut</Label>
                                <div className="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        onClick={() => setReplyStatus('open')}
                                        className={cn(
                                            'flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold transition',
                                            replyStatus === 'open'
                                                ? 'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-500/50 dark:bg-amber-500/15 dark:text-amber-300'
                                                : 'border-border bg-card text-muted-foreground hover:bg-muted',
                                        )}
                                    >
                                        <Clock className="size-3.5" />
                                        Open (Belum Selesai)
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setReplyStatus('closed')}
                                        className={cn(
                                            'flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold transition',
                                            replyStatus === 'closed'
                                                ? 'border-emerald-400 bg-emerald-50 text-emerald-800 dark:border-emerald-500/50 dark:bg-emerald-500/15 dark:text-emerald-300'
                                                : 'border-border bg-card text-muted-foreground hover:bg-muted',
                                        )}
                                    >
                                        <CheckCircle2 className="size-3.5" />
                                        Closed (Selesai)
                                    </button>
                                </div>
                            </div>

                            <DialogFooter className="flex-col gap-2 pt-2 sm:flex-row">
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
                                    {saving ? 'Menyimpan…' : 'Simpan Perubahan'}
                                </Button>
                                {activeItem.status === 'open' && (
                                    <Button
                                        type="button"
                                        onClick={() => submitUpdate('closed')}
                                        disabled={saving}
                                        className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700"
                                    >
                                        <CheckCircle2 className="size-4" />
                                        Simpan & Close
                                    </Button>
                                )}
                            </DialogFooter>
                        </div>
                    )}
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
                            dihapus permanen beserta lampirannya.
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
