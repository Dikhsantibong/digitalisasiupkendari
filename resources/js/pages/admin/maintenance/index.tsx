import { Head, router, usePage } from '@inertiajs/react';
import {
    Clock,
    LogOut,
    Power,
    PowerOff,
    Save,
    ShieldCheck,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import maintenanceRoutes from '@/routes/admin/maintenance';

type MaintenanceState = {
    enabled: boolean;
    title: string;
    message: string;
    estimated_end: string | null;
    enabled_at: string | null;
    enabled_by: { id: number; name: string } | null;
};

type Props = {
    maintenance: MaintenanceState;
};

const formatTime = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('id-ID', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          }) + ' WITA'
        : null;

export default function AdminMaintenancePage({ maintenance }: Props) {
    const errors = usePage().props.errors as Record<string, string> | undefined;
    const [title, setTitle] = useState(maintenance.title);
    const [message, setMessage] = useState(maintenance.message);
    const [estimatedEnd, setEstimatedEnd] = useState(
        maintenance.estimated_end ?? '',
    );
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const submit = (enabled: boolean) => {
        setSubmitting(true);
        router.post(
            maintenanceRoutes.update().url,
            {
                enabled,
                title: title.trim() || null,
                message: message.trim() || null,
                estimated_end: estimatedEnd.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setConfirmOpen(false),
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const enabledAtLabel = formatTime(maintenance.enabled_at);

    return (
        <>
            <Head title="Mode Maintenance" />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Mode Maintenance"
                    description="Kontrol khusus Super Admin untuk mengalihkan sementara seluruh pengguna ke halaman pemeliharaan tanpa menghentikan akses Super Admin."
                />

                <Card className="border-border bg-card">
                    <CardHeader className="flex flex-col gap-3 border-b border-border sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-start gap-3">
                            <span
                                className={cn(
                                    'flex size-10 shrink-0 items-center justify-center rounded-md border',
                                    maintenance.enabled
                                        ? 'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
                                        : 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
                                )}
                            >
                                {maintenance.enabled ? (
                                    <Wrench className="size-5" />
                                ) : (
                                    <ShieldCheck className="size-5" />
                                )}
                            </span>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle className="text-base">
                                        Status Aplikasi
                                    </CardTitle>
                                    <Badge
                                        variant="outline"
                                        className={cn(
                                            'font-semibold',
                                            maintenance.enabled
                                                ? 'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300'
                                                : 'border-emerald-400 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
                                        )}
                                    >
                                        {maintenance.enabled
                                            ? 'Mode Maintenance Aktif'
                                            : 'Aplikasi Normal'}
                                    </Badge>
                                </div>
                                <CardDescription className="mt-1 text-[13px]">
                                    {maintenance.enabled
                                        ? `Seluruh pengguna selain Super Admin menerima halaman pemeliharaan (HTTP 503).${
                                              maintenance.enabled_by
                                                  ? ` Diaktifkan oleh ${maintenance.enabled_by.name}`
                                                  : ''
                                          }${enabledAtLabel ? ` pada ${enabledAtLabel}.` : '.'}`
                                        : 'Seluruh pengguna dapat masuk dan menggunakan aplikasi seperti biasa.'}
                                </CardDescription>
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap gap-2">
                            {maintenance.enabled ? (
                                <Button
                                    type="button"
                                    disabled={submitting}
                                    onClick={() => submit(false)}
                                    className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700"
                                >
                                    <PowerOff className="size-4" />
                                    {submitting
                                        ? 'Memproses…'
                                        : 'Nonaktifkan Mode Maintenance'}
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    disabled={submitting}
                                    onClick={() => setConfirmOpen(true)}
                                    className="gap-1.5"
                                >
                                    <Power className="size-4" />
                                    Aktifkan Mode Maintenance
                                </Button>
                            )}
                        </div>
                    </CardHeader>

                    <CardContent className="grid gap-6 pt-5 lg:grid-cols-2">
                        <div className="flex flex-col gap-4">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="maintenance-title">
                                    Judul Pemberitahuan
                                </Label>
                                <Input
                                    id="maintenance-title"
                                    value={title}
                                    maxLength={120}
                                    onChange={(e) => setTitle(e.target.value)}
                                    placeholder="Sistem Sedang Dalam Pemeliharaan"
                                />
                                {errors?.title && (
                                    <p className="text-xs text-destructive">
                                        {errors.title}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="maintenance-message">
                                    Pesan untuk Pengguna
                                </Label>
                                <Textarea
                                    id="maintenance-message"
                                    value={message}
                                    maxLength={1000}
                                    rows={4}
                                    onChange={(e) => setMessage(e.target.value)}
                                    placeholder="Jelaskan kegiatan pemeliharaan yang sedang berlangsung..."
                                />
                                {errors?.message && (
                                    <p className="text-xs text-destructive">
                                        {errors.message}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="maintenance-estimate">
                                    Estimasi Selesai (Opsional)
                                </Label>
                                <Input
                                    id="maintenance-estimate"
                                    value={estimatedEnd}
                                    maxLength={100}
                                    onChange={(e) =>
                                        setEstimatedEnd(e.target.value)
                                    }
                                    placeholder="Mis. Hari ini pukul 12:00 WITA"
                                />
                                {errors?.estimated_end && (
                                    <p className="text-xs text-destructive">
                                        {errors.estimated_end}
                                    </p>
                                )}
                            </div>

                            {maintenance.enabled && (
                                <div className="flex justify-end">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={submitting}
                                        onClick={() => submit(true)}
                                        className="gap-1.5"
                                    >
                                        <Save className="size-4" />
                                        {submitting
                                            ? 'Menyimpan…'
                                            : 'Simpan Perubahan Pesan'}
                                    </Button>
                                </div>
                            )}
                        </div>

                        <div className="flex flex-col gap-2">
                            <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                                Pratinjau Tampilan Pengguna
                            </p>
                            <div className="flex flex-1 flex-col justify-between rounded-lg border border-border bg-muted/40 p-5">
                                <div className="flex flex-col gap-3">
                                    <div className="flex items-center justify-between gap-2 border-b border-border pb-3">
                                        <div className="flex items-center gap-2.5">
                                            <img
                                                src="/logo/sidebar-logo.png"
                                                alt="PLN Nusantara Power"
                                                className="h-6 w-auto"
                                            />
                                            <span
                                                className="h-4 w-px bg-border"
                                                aria-hidden
                                            />
                                            <img
                                                src="/logo/k3.png"
                                                alt="K3"
                                                className="h-6 w-auto"
                                            />
                                        </div>
                                        <span className="rounded border border-amber-400 bg-amber-50 px-2 py-0.5 text-[10px] font-bold tracking-wider text-amber-800 uppercase">
                                            Mode Maintenance
                                        </span>
                                    </div>
                                    <h3 className="text-base font-semibold text-foreground">
                                        {title.trim() ||
                                            'Sistem Sedang Dalam Pemeliharaan'}
                                    </h3>
                                    <p className="text-[13px] leading-relaxed whitespace-pre-line text-muted-foreground">
                                        {message.trim() ||
                                            'Mohon maaf, aplikasi KIT-SIPP sedang menjalani pemeliharaan rutin untuk peningkatan layanan. Silakan coba beberapa saat lagi.'}
                                    </p>
                                    {estimatedEnd.trim() !== '' && (
                                        <div className="flex items-center gap-2 rounded-md border border-border bg-card px-3 py-2 text-[12.5px]">
                                            <Clock className="size-4 shrink-0 text-primary" />
                                            <span>
                                                Estimasi selesai:{' '}
                                                <b>{estimatedEnd.trim()}</b>
                                            </span>
                                        </div>
                                    )}
                                </div>

                                <div className="mt-4 flex flex-wrap gap-2 border-t border-border pt-3 text-xs text-muted-foreground">
                                    <span className="inline-flex items-center gap-1 rounded border border-border bg-card px-2.5 py-1">
                                        Muat Ulang Halaman
                                    </span>
                                    <span className="inline-flex items-center gap-1 rounded border border-border bg-card px-2.5 py-1">
                                        <LogOut className="size-3" />
                                        Keluar / Masuk sebagai Super Admin
                                    </span>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog
                open={confirmOpen}
                onOpenChange={(open) => !submitting && setConfirmOpen(open)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Aktifkan Mode Maintenance?</DialogTitle>
                        <DialogDescription>
                            Seluruh pengguna selain Super Admin sementara tidak
                            dapat mengakses menu maupun mengirim data hingga
                            Mode Maintenance dinonaktifkan kembali. Akun Super
                            Admin tetap memiliki akses penuh untuk menguji
                            sistem dan mematikannya kapan saja.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setConfirmOpen(false)}
                            disabled={submitting}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => submit(true)}
                            disabled={submitting}
                            className="gap-1.5"
                        >
                            <Power className="size-4" />
                            {submitting
                                ? 'Mengaktifkan…'
                                : 'Ya, Aktifkan Sekarang'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

AdminMaintenancePage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Mode Maintenance', href: maintenanceRoutes.index() },
    ],
};
