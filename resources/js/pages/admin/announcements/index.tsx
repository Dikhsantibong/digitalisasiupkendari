import { Head, router, usePage } from '@inertiajs/react';
import {
    Eye,
    Image as ImageIcon,
    Megaphone,
    Monitor,
    Pencil,
    Plus,
    Power,
    PowerOff,
    Search,
    Smartphone,
    Trash2,
    Upload,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import {
    ANNOUNCEMENT_TONES,
    AnnouncementBannerCard,
} from '@/components/announcement-banner-modal';
import type {
    AnnouncementContentType,
    AnnouncementTone,
} from '@/components/announcement-banner-modal';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import announcementsRoutes from '@/routes/admin/announcements';

type RoleOption = {
    name: string;
    display_name: string;
    scope: string;
};

type BannerRow = {
    id: number;
    title: string;
    content_type: AnnouncementContentType;
    message: string | null;
    image_url: string | null;
    has_image: boolean;
    tone: AnnouncementTone;
    target_roles: string[];
    starts_at: string | null;
    ends_at: string | null;
    starts_at_input: string;
    ends_at_input: string;
    is_active: boolean;
    sort_order: number;
    is_live_now: boolean;
    created_by: { id: number; name: string } | null;
    updated_at: string | null;
};

type Props = {
    banners: BannerRow[];
    roles: RoleOption[];
};

const CONTENT_TYPE_LABEL: Record<AnnouncementContentType, string> = {
    text: 'Teks',
    image: 'Gambar',
    both: 'Gambar & Teks',
};

const SCOPE_LABEL: Record<string, string> = {
    global: 'Global',
    ul: 'Unit Layanan',
    unit: 'Unit',
};

const formatDateTimeWita = (iso: string | null) =>
    iso
        ? `${new Date(iso).toLocaleString('id-ID', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })} WITA`
        : null;

function bannerStatusBadge(banner: BannerRow): {
    label: string;
    className: string;
} {
    if (!banner.is_active) {
        return {
            label: 'Nonaktif',
            className: 'border-border bg-muted text-muted-foreground',
        };
    }

    const nowMs = Date.now();

    if (banner.starts_at && new Date(banner.starts_at).getTime() > nowMs) {
        return {
            label: 'Terjadwal',
            className:
                'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-700 dark:bg-sky-950/50 dark:text-sky-300',
        };
    }

    if (banner.ends_at && new Date(banner.ends_at).getTime() < nowMs) {
        return {
            label: 'Berakhir',
            className:
                'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
        };
    }

    return {
        label: 'Sedang Tayang',
        className:
            'border-emerald-400 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
    };
}

export default function AdminAnnouncementsPage({ banners, roles }: Props) {
    const errors = usePage().props.errors as Record<string, string> | undefined;

    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<BannerRow | null>(null);
    const [previewBanner, setPreviewBanner] = useState<BannerRow | null>(null);
    const [previewViewport, setPreviewViewport] = useState<
        'desktop' | 'mobile'
    >('desktop');
    const [deleting, setDeleting] = useState<BannerRow | null>(null);
    const [submitting, setSubmitting] = useState(false);

    // Form state
    const [title, setTitle] = useState('');
    const [contentType, setContentType] =
        useState<AnnouncementContentType>('text');
    const [tone, setTone] = useState<AnnouncementTone>('info');
    const [message, setMessage] = useState('');
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [removeImage, setRemoveImage] = useState(false);
    const [allRoles, setAllRoles] = useState(true);
    const [selectedRoles, setSelectedRoles] = useState<string[]>([]);
    const [roleSearch, setRoleSearch] = useState('');
    const [startsAt, setStartsAt] = useState('');
    const [endsAt, setEndsAt] = useState('');
    const [sortOrder, setSortOrder] = useState('0');
    const [isActive, setIsActive] = useState(true);

    const objectPreviewUrl = useMemo(() => {
        if (!imageFile) {
            return null;
        }

        return URL.createObjectURL(imageFile);
    }, [imageFile]);

    useEffect(() => {
        return () => {
            if (objectPreviewUrl) {
                URL.revokeObjectURL(objectPreviewUrl);
            }
        };
    }, [objectPreviewUrl]);

    const roleNameMap = useMemo(() => {
        const map = new Map<string, string>();

        for (const r of roles) {
            map.set(r.name, r.display_name);
        }

        return map;
    }, [roles]);

    const filteredRoles = useMemo(() => {
        const q = roleSearch.trim().toLowerCase();

        if (q === '') {
            return roles;
        }

        return roles.filter(
            (r) =>
                r.display_name.toLowerCase().includes(q) ||
                r.name.toLowerCase().includes(q),
        );
    }, [roles, roleSearch]);

    const liveCount = banners.filter((b) => b.is_live_now).length;
    const inactiveOrScheduled = banners.length - liveCount;

    const openCreate = () => {
        setEditing(null);
        setTitle('');
        setContentType('text');
        setTone('info');
        setMessage('');
        setImageFile(null);
        setRemoveImage(false);
        setAllRoles(true);
        setSelectedRoles([]);
        setRoleSearch('');
        setStartsAt('');
        setEndsAt('');
        setSortOrder('0');
        setIsActive(true);
        setFormOpen(true);
    };

    const openEdit = (banner: BannerRow) => {
        setEditing(banner);
        setTitle(banner.title);
        setContentType(banner.content_type);
        setTone(banner.tone);
        setMessage(banner.message ?? '');
        setImageFile(null);
        setRemoveImage(false);
        setAllRoles(banner.target_roles.length === 0);
        setSelectedRoles(banner.target_roles);
        setRoleSearch('');
        setStartsAt(banner.starts_at_input);
        setEndsAt(banner.ends_at_input);
        setSortOrder(String(banner.sort_order));
        setIsActive(banner.is_active);
        setFormOpen(true);
    };

    const toggleRoleSelection = (roleName: string) => {
        setSelectedRoles((prev) =>
            prev.includes(roleName)
                ? prev.filter((item) => item !== roleName)
                : [...prev, roleName],
        );
    };

    const submitForm = (event: React.FormEvent) => {
        event.preventDefault();
        setSubmitting(true);

        const payload: Record<string, unknown> = {
            title: title.trim(),
            content_type: contentType,
            tone,
            message: contentType === 'image' ? '' : message,
            starts_at: startsAt || null,
            ends_at: endsAt || null,
            sort_order: Number(sortOrder) || 0,
            is_active: isActive ? 1 : 0,
        };

        if (!allRoles && selectedRoles.length > 0) {
            payload.target_roles = selectedRoles;
        }

        if (imageFile) {
            payload.image = imageFile;
        }

        if (editing) {
            payload._method = 'put';
            payload.remove_image = removeImage ? 1 : 0;
        }

        router.post(
            editing
                ? announcementsRoutes.update(editing.id).url
                : announcementsRoutes.store().url,
            payload as never,
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => setFormOpen(false),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleToggleActive = (banner: BannerRow) => {
        router.patch(
            announcementsRoutes.toggle(banner.id).url,
            {},
            { preserveScroll: true },
        );
    };

    const handleConfirmDelete = () => {
        if (!deleting) {
            return;
        }

        setSubmitting(true);
        router.delete(announcementsRoutes.destroy(deleting.id).url, {
            preserveScroll: true,
            onSuccess: () => setDeleting(null),
            onFinish: () => setSubmitting(false),
        });
    };

    const activePreviewImageUrl =
        objectPreviewUrl ??
        (!removeImage ? (editing?.image_url ?? null) : null);

    return (
        <>
            <Head title="Banner Pemberitahuan" />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Banner Pemberitahuan Pasca-Login"
                    description="Atur popup pemberitahuan (gambar, teks, atau keduanya) yang otomatis menyesuaikan tampilan desktop maupun handphone saat pengguna selesai login."
                    actions={
                        <Button
                            type="button"
                            onClick={openCreate}
                            className="gap-1.5"
                        >
                            <Plus className="size-4" />
                            Tambah Banner
                        </Button>
                    }
                />

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <Card className="border-border bg-card">
                        <CardContent className="p-4">
                            <p className="text-xs font-medium text-muted-foreground">
                                Total Banner
                            </p>
                            <p className="mt-1 text-2xl font-bold text-foreground">
                                {banners.length}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-border bg-card">
                        <CardContent className="p-4">
                            <p className="text-xs font-medium text-muted-foreground">
                                Sedang Tayang
                            </p>
                            <p className="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                {liveCount}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="border-border bg-card">
                        <CardContent className="p-4">
                            <p className="text-xs font-medium text-muted-foreground">
                                Terjadwal / Nonaktif
                            </p>
                            <p className="mt-1 text-2xl font-bold text-foreground">
                                {inactiveOrScheduled}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {banners.length === 0 ? (
                    <Card className="border-border bg-card">
                        <CardContent className="flex flex-col items-center justify-center gap-3 py-12 text-center">
                            <span className="flex size-12 items-center justify-center rounded-lg border border-border bg-muted text-muted-foreground">
                                <Megaphone className="size-6" />
                            </span>
                            <div className="space-y-1">
                                <p className="text-base font-semibold text-foreground">
                                    Belum ada banner pemberitahuan
                                </p>
                                <p className="max-w-md text-sm text-muted-foreground">
                                    Tambahkan banner gambar atau teks yang akan
                                    muncul otomatis saat role sasaran selesai
                                    login.
                                </p>
                            </div>
                            <Button
                                type="button"
                                onClick={openCreate}
                                className="mt-1 gap-1.5"
                            >
                                <Plus className="size-4" />
                                Tambah Banner Pertama
                            </Button>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="flex flex-col gap-3">
                        {banners.map((banner) => {
                            const status = bannerStatusBadge(banner);
                            const toneMeta =
                                ANNOUNCEMENT_TONES[banner.tone] ??
                                ANNOUNCEMENT_TONES.info;
                            const targetLabels = banner.target_roles.map(
                                (r) => roleNameMap.get(r) ?? r,
                            );
                            const startLabel = formatDateTimeWita(
                                banner.starts_at,
                            );
                            const endLabel = formatDateTimeWita(banner.ends_at);

                            return (
                                <Card
                                    key={banner.id}
                                    className="overflow-hidden border-border bg-card"
                                >
                                    <div
                                        className={cn(
                                            'h-1 w-full',
                                            toneMeta.bar,
                                        )}
                                        aria-hidden
                                    />
                                    <CardContent className="flex flex-col gap-4 p-4 md:flex-row md:items-start md:justify-between">
                                        <div className="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-start">
                                            {banner.image_url ? (
                                                <div className="flex h-24 w-full shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-muted/40 sm:h-24 sm:w-36">
                                                    <img
                                                        src={banner.image_url}
                                                        alt={banner.title}
                                                        className="h-full w-full object-contain"
                                                    />
                                                </div>
                                            ) : (
                                                <div className="flex size-12 shrink-0 items-center justify-center rounded-md border border-border bg-muted/50 text-muted-foreground sm:h-24 sm:w-24">
                                                    <Megaphone className="size-5" />
                                                </div>
                                            )}

                                            <div className="min-w-0 flex-1 space-y-2">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            status.className
                                                        }
                                                    >
                                                        {status.label}
                                                    </Badge>
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            toneMeta.badge
                                                        }
                                                    >
                                                        {toneMeta.label}
                                                    </Badge>
                                                    <Badge variant="secondary">
                                                        {
                                                            CONTENT_TYPE_LABEL[
                                                                banner
                                                                    .content_type
                                                            ]
                                                        }
                                                    </Badge>
                                                </div>

                                                <h3 className="text-base font-semibold break-words text-foreground">
                                                    {banner.title}
                                                </h3>

                                                {banner.message && (
                                                    <p className="line-clamp-2 text-sm whitespace-pre-line text-muted-foreground">
                                                        {banner.message}
                                                    </p>
                                                )}

                                                <div className="flex flex-wrap items-center gap-1.5 pt-0.5 text-xs text-muted-foreground">
                                                    <span className="font-medium text-foreground">
                                                        Sasaran:
                                                    </span>
                                                    {targetLabels.length ===
                                                    0 ? (
                                                        <Badge variant="outline">
                                                            Semua Role
                                                        </Badge>
                                                    ) : (
                                                        <>
                                                            {targetLabels
                                                                .slice(0, 4)
                                                                .map(
                                                                    (label) => (
                                                                        <Badge
                                                                            key={
                                                                                label
                                                                            }
                                                                            variant="outline"
                                                                        >
                                                                            {
                                                                                label
                                                                            }
                                                                        </Badge>
                                                                    ),
                                                                )}
                                                            {targetLabels.length >
                                                                4 && (
                                                                <Badge variant="outline">
                                                                    +
                                                                    {targetLabels.length -
                                                                        4}{' '}
                                                                    role lainnya
                                                                </Badge>
                                                            )}
                                                        </>
                                                    )}
                                                </div>

                                                {(startLabel || endLabel) && (
                                                    <p className="text-xs text-muted-foreground">
                                                        Jadwal tayang:{' '}
                                                        {startLabel ??
                                                            'Langsung'}{' '}
                                                        —{' '}
                                                        {endLabel ??
                                                            'Tanpa batas'}
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex shrink-0 flex-wrap items-center gap-2 border-t border-border pt-3 md:border-t-0 md:pt-0">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => {
                                                    setPreviewViewport(
                                                        'desktop',
                                                    );
                                                    setPreviewBanner(banner);
                                                }}
                                                className="gap-1.5"
                                            >
                                                <Eye className="size-3.5" />
                                                Pratinjau
                                            </Button>

                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    handleToggleActive(banner)
                                                }
                                                className="gap-1.5"
                                            >
                                                {banner.is_active ? (
                                                    <>
                                                        <PowerOff className="size-3.5 text-amber-600" />
                                                        Nonaktifkan
                                                    </>
                                                ) : (
                                                    <>
                                                        <Power className="size-3.5 text-emerald-600" />
                                                        Aktifkan
                                                    </>
                                                )}
                                            </Button>

                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => openEdit(banner)}
                                                className="gap-1.5"
                                            >
                                                <Pencil className="size-3.5" />
                                                Edit
                                            </Button>

                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setDeleting(banner)
                                                }
                                                className="gap-1.5 text-destructive hover:text-destructive"
                                            >
                                                <Trash2 className="size-3.5" />
                                                Hapus
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Form Create / Edit */}
            <Dialog
                open={formOpen}
                onOpenChange={(open) => !submitting && setFormOpen(open)}
            >
                <DialogContent className="flex max-h-[90dvh] w-[calc(100vw-1.5rem)] max-w-2xl flex-col gap-0 overflow-hidden p-0 sm:w-full">
                    <DialogHeader className="shrink-0 border-b border-border px-4 pt-4 pr-11 pb-3 text-left sm:px-6 sm:pt-5 sm:pr-12">
                        <DialogTitle>
                            {editing
                                ? 'Ubah Banner Pemberitahuan'
                                : 'Tambah Banner Pemberitahuan'}
                        </DialogTitle>
                        <DialogDescription>
                            Banner akan tampil otomatis saat pengguna dengan
                            role sasaran masuk ke sistem di desktop maupun
                            handphone.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        id="announcement-banner-form"
                        onSubmit={submitForm}
                        className="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-6"
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="banner-title">Judul Banner</Label>
                            <Input
                                id="banner-title"
                                value={title}
                                maxLength={150}
                                required
                                onChange={(e) => setTitle(e.target.value)}
                                placeholder="Mis. Pemeliharaan Terjadwal / Pengumuman K3"
                            />
                            {errors?.title && (
                                <p className="text-xs text-destructive">
                                    {errors.title}
                                </p>
                            )}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label>Format Konten</Label>
                                <div className="grid grid-cols-3 gap-1.5">
                                    {(
                                        [
                                            'text',
                                            'image',
                                            'both',
                                        ] as Array<AnnouncementContentType>
                                    ).map((type) => (
                                        <button
                                            key={type}
                                            type="button"
                                            onClick={() => setContentType(type)}
                                            className={cn(
                                                'rounded-md border px-2 py-2 text-xs font-medium transition',
                                                contentType === type
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-border bg-card text-foreground hover:bg-muted',
                                            )}
                                        >
                                            {CONTENT_TYPE_LABEL[type]}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label>Jenis / Warna</Label>
                                <div className="grid grid-cols-2 gap-1.5">
                                    {(
                                        Object.keys(
                                            ANNOUNCEMENT_TONES,
                                        ) as Array<AnnouncementTone>
                                    ).map((itemTone) => (
                                        <button
                                            key={itemTone}
                                            type="button"
                                            onClick={() => setTone(itemTone)}
                                            className={cn(
                                                'flex items-center gap-2 rounded-md border px-2.5 py-2 text-xs font-medium transition',
                                                tone === itemTone
                                                    ? 'border-primary bg-primary/10 text-foreground ring-1 ring-primary'
                                                    : 'border-border bg-card text-foreground hover:bg-muted',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'size-2.5 shrink-0 rounded-full',
                                                    ANNOUNCEMENT_TONES[itemTone]
                                                        .bar,
                                                )}
                                            />
                                            {ANNOUNCEMENT_TONES[itemTone].label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        </div>

                        {contentType !== 'text' && (
                            <div className="space-y-2 rounded-lg border border-border bg-muted/20 p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <Label htmlFor="banner-image">
                                        Gambar Banner (JPG, PNG, WEBP — maks. 5
                                        MB)
                                    </Label>
                                    {activePreviewImageUrl && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => {
                                                setImageFile(null);
                                                setRemoveImage(true);
                                            }}
                                            className="h-7 gap-1 px-2 text-xs text-destructive hover:text-destructive"
                                        >
                                            <X className="size-3.5" />
                                            Hapus Gambar
                                        </Button>
                                    )}
                                </div>

                                <label
                                    htmlFor="banner-image"
                                    className="flex cursor-pointer items-center justify-center gap-2 rounded-md border border-dashed border-border bg-card px-4 py-3 text-xs font-medium text-foreground transition hover:bg-muted"
                                >
                                    <Upload className="size-4 text-muted-foreground" />
                                    {imageFile
                                        ? imageFile.name
                                        : activePreviewImageUrl
                                          ? 'Ganti Gambar Banner'
                                          : 'Pilih File Gambar'}
                                </label>
                                <input
                                    id="banner-image"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    className="sr-only"
                                    onChange={(e) => {
                                        const file =
                                            e.target.files?.[0] ?? null;
                                        setImageFile(file);

                                        if (file) {
                                            setRemoveImage(false);
                                        }
                                    }}
                                />

                                {activePreviewImageUrl ? (
                                    <div className="flex items-center justify-center overflow-hidden rounded-md border border-border bg-card p-2">
                                        <img
                                            src={activePreviewImageUrl}
                                            alt="Pratinjau gambar"
                                            className="max-h-44 w-auto object-contain"
                                        />
                                    </div>
                                ) : (
                                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <ImageIcon className="size-4" />
                                        Gambar akan disesuaikan proporsinya
                                        otomatis untuk desktop & handphone.
                                    </div>
                                )}

                                {errors?.image && (
                                    <p className="text-xs text-destructive">
                                        {errors.image}
                                    </p>
                                )}
                            </div>
                        )}

                        {contentType !== 'image' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="banner-message">
                                    Teks Pemberitahuan
                                </Label>
                                <Textarea
                                    id="banner-message"
                                    rows={4}
                                    maxLength={5000}
                                    value={message}
                                    onChange={(e) => setMessage(e.target.value)}
                                    placeholder="Tulis isi pemberitahuan yang perlu diketahui pengguna setelah login..."
                                />
                                {errors?.message && (
                                    <p className="text-xs text-destructive">
                                        {errors.message}
                                    </p>
                                )}
                            </div>
                        )}

                        <div className="space-y-2.5 rounded-lg border border-border p-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <Label>Target Role Penerima</Label>
                                <div className="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        onClick={() => setAllRoles(true)}
                                        className={cn(
                                            'rounded-md border px-2.5 py-1 text-xs font-medium transition',
                                            allRoles
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-card text-foreground hover:bg-muted',
                                        )}
                                    >
                                        Semua Role
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setAllRoles(false)}
                                        className={cn(
                                            'rounded-md border px-2.5 py-1 text-xs font-medium transition',
                                            !allRoles
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-card text-foreground hover:bg-muted',
                                        )}
                                    >
                                        Pilih Role Tertentu (
                                        {selectedRoles.length})
                                    </button>
                                </div>
                            </div>

                            {allRoles ? (
                                <p className="text-xs text-muted-foreground">
                                    Banner akan ditampilkan kepada seluruh akun
                                    aktif setelah login.
                                </p>
                            ) : (
                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <div className="relative min-w-44 flex-1">
                                            <Search className="pointer-events-none absolute top-2.5 left-2.5 size-3.5 text-muted-foreground" />
                                            <Input
                                                value={roleSearch}
                                                onChange={(e) =>
                                                    setRoleSearch(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Cari nama role..."
                                                className="h-8 pl-8 text-xs"
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-8 text-xs"
                                            onClick={() =>
                                                setSelectedRoles(
                                                    roles.map((r) => r.name),
                                                )
                                            }
                                        >
                                            Pilih Semua
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="h-8 text-xs"
                                            onClick={() => setSelectedRoles([])}
                                        >
                                            Kosongkan
                                        </Button>
                                    </div>

                                    <div className="grid max-h-48 gap-1.5 overflow-y-auto rounded-md border border-border bg-card p-2 sm:grid-cols-2">
                                        {filteredRoles.map((role) => {
                                            const checked =
                                                selectedRoles.includes(
                                                    role.name,
                                                );

                                            return (
                                                <label
                                                    key={role.name}
                                                    className={cn(
                                                        'flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-xs transition hover:bg-muted',
                                                        checked &&
                                                            'bg-primary/5 font-medium',
                                                    )}
                                                >
                                                    <Checkbox
                                                        checked={checked}
                                                        onCheckedChange={() =>
                                                            toggleRoleSelection(
                                                                role.name,
                                                            )
                                                        }
                                                    />
                                                    <span className="min-w-0 flex-1 truncate">
                                                        {role.display_name}
                                                    </span>
                                                    <span className="shrink-0 text-[10px] text-muted-foreground">
                                                        {SCOPE_LABEL[
                                                            role.scope
                                                        ] ?? role.scope}
                                                    </span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    {selectedRoles.length === 0 && (
                                        <p className="text-xs text-amber-600 dark:text-amber-400">
                                            Jika daftar kosong saat disimpan,
                                            banner otomatis berlaku untuk Semua
                                            Role.
                                        </p>
                                    )}
                                </div>
                            )}
                            {errors?.target_roles && (
                                <p className="text-xs text-destructive">
                                    {errors.target_roles}
                                </p>
                            )}
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="banner-starts-at">
                                    Mulai Tayang (Opsional)
                                </Label>
                                <Input
                                    id="banner-starts-at"
                                    type="datetime-local"
                                    value={startsAt}
                                    onChange={(e) =>
                                        setStartsAt(e.target.value)
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="banner-ends-at">
                                    Selesai Tayang (Opsional)
                                </Label>
                                <Input
                                    id="banner-ends-at"
                                    type="datetime-local"
                                    value={endsAt}
                                    onChange={(e) => setEndsAt(e.target.value)}
                                />
                                {errors?.ends_at && (
                                    <p className="text-xs text-destructive">
                                        {errors.ends_at}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="banner-sort-order">
                                    Urutan Prioritas
                                </Label>
                                <Input
                                    id="banner-sort-order"
                                    type="number"
                                    min={0}
                                    max={9999}
                                    value={sortOrder}
                                    onChange={(e) =>
                                        setSortOrder(e.target.value)
                                    }
                                />
                            </div>
                        </div>

                        <label className="flex cursor-pointer items-center gap-2.5 rounded-md border border-border px-3 py-2.5 text-sm">
                            <Checkbox
                                checked={isActive}
                                onCheckedChange={(value) =>
                                    setIsActive(Boolean(value))
                                }
                            />
                            <span>
                                Aktifkan banner segera sesuai jadwal tayang
                            </span>
                        </label>
                    </form>

                    <DialogFooter className="shrink-0 border-t border-border bg-card px-4 py-3 sm:px-6">
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={submitting}
                            onClick={() => setFormOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            form="announcement-banner-form"
                            disabled={submitting}
                        >
                            {submitting
                                ? 'Menyimpan…'
                                : editing
                                  ? 'Simpan Perubahan'
                                  : 'Simpan Banner'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Live Preview Desktop & Mobile */}
            <Dialog
                open={previewBanner !== null}
                onOpenChange={(open) => !open && setPreviewBanner(null)}
            >
                <DialogContent
                    className={cn(
                        'flex max-h-[90dvh] w-[calc(100vw-1.5rem)] flex-col gap-0 overflow-hidden p-0 sm:w-full',
                        previewViewport === 'mobile'
                            ? 'sm:max-w-[440px]'
                            : 'sm:max-w-2xl',
                    )}
                >
                    <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/40 px-4 py-2.5 pr-11 sm:px-6 sm:pr-12">
                        <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Pratinjau Banner
                        </span>
                        <div className="flex items-center gap-1 rounded-md border border-border bg-card p-0.5">
                            <button
                                type="button"
                                onClick={() => setPreviewViewport('desktop')}
                                className={cn(
                                    'flex items-center gap-1.5 rounded px-2.5 py-1 text-xs font-medium transition',
                                    previewViewport === 'desktop'
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Monitor className="size-3.5" />
                                Desktop
                            </button>
                            <button
                                type="button"
                                onClick={() => setPreviewViewport('mobile')}
                                className={cn(
                                    'flex items-center gap-1.5 rounded px-2.5 py-1 text-xs font-medium transition',
                                    previewViewport === 'mobile'
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Smartphone className="size-3.5" />
                                Handphone
                            </button>
                        </div>
                    </div>

                    {previewBanner && (
                        <div
                            className={cn(
                                'min-h-0 flex-1 overflow-y-auto',
                                previewViewport === 'mobile' &&
                                    'bg-muted/30 p-3 sm:p-4',
                            )}
                        >
                            <div
                                className={cn(
                                    previewViewport === 'mobile'
                                        ? 'mx-auto flex w-full max-w-[375px] flex-col overflow-hidden rounded-2xl border-2 border-border shadow-sm'
                                        : 'flex w-full flex-col',
                                )}
                            >
                                <AnnouncementBannerCard
                                    banner={previewBanner}
                                    viewport={previewViewport}
                                    inDialog
                                    onClose={() => setPreviewBanner(null)}
                                />
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation */}
            <Dialog
                open={deleting !== null}
                onOpenChange={(open) =>
                    !submitting && !open && setDeleting(null)
                }
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus Banner Pemberitahuan?</DialogTitle>
                        <DialogDescription>
                            Banner{' '}
                            <span className="font-semibold text-foreground">
                                {deleting?.title}
                            </span>{' '}
                            akan dihapus permanen beserta file gambarnya.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={submitting}
                            onClick={() => setDeleting(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={submitting}
                            onClick={handleConfirmDelete}
                        >
                            {submitting ? 'Menghapus…' : 'Ya, Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminAnnouncementsPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Banner Pemberitahuan', href: announcementsRoutes.index() },
    ],
};
