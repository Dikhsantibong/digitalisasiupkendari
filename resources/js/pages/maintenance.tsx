import { Head, Link, router } from '@inertiajs/react';
import {
    Clock,
    LogIn,
    LogOut,
    RefreshCw,
    ShieldAlert,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { login, logout } from '@/routes';
import impersonation from '@/routes/impersonation';

type Props = {
    maintenance: {
        enabled: boolean;
        title?: string;
        message?: string;
        estimated_end?: string | null;
        enabled_at?: string | null;
    };
    signed_in?: boolean;
    impersonating?: boolean;
};

export default function MaintenancePage({
    maintenance,
    signed_in = false,
    impersonating = false,
}: Props) {
    const [busy, setBusy] = useState(false);

    const title = maintenance.title || 'Sistem Sedang Dalam Pemeliharaan';
    const message =
        maintenance.message ||
        'Mohon maaf, aplikasi KIT-SIPP sedang menjalani pemeliharaan rutin untuk peningkatan layanan. Silakan coba beberapa saat lagi.';

    const reloadPage = () => {
        window.location.reload();
    };

    const signOut = () => {
        setBusy(true);
        router.post(logout().url, {}, { onFinish: () => setBusy(false) });
    };

    const backToSuperAdmin = () => {
        setBusy(true);
        router.post(
            impersonation.stop().url,
            {},
            { onFinish: () => setBusy(false) },
        );
    };

    return (
        <div className="flex min-h-dvh w-full flex-col items-center justify-center bg-background p-4 text-foreground">
            <Head title="Mode Maintenance" />

            <Card className="w-full max-w-lg gap-0 border-border bg-card p-6 sm:p-8">
                <div className="mb-5 flex items-center justify-between gap-3 border-b border-border pb-4">
                    <div className="flex items-center gap-3">
                        <img
                            src="/logo/sidebar-logo.png"
                            alt="PLN Nusantara Power"
                            className="h-7 w-auto"
                        />
                        <span className="h-5 w-px bg-border" aria-hidden />
                        <img
                            src="/logo/k3.png"
                            alt="K3"
                            className="h-7 w-auto"
                        />
                    </div>
                    <span className="inline-flex items-center gap-1 rounded border border-amber-400 bg-amber-50 px-2 py-0.5 text-[10.5px] font-bold tracking-wider text-amber-800 uppercase dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300">
                        <Wrench className="size-3" />
                        Mode Maintenance
                    </span>
                </div>

                <CardHeader className="gap-1.5 p-0 pb-4">
                    <p className="text-xs font-semibold tracking-wide text-primary uppercase">
                        KIT-SIPP · UP Kendari
                    </p>
                    <CardTitle className="text-xl font-semibold tracking-tight text-foreground">
                        {title}
                    </CardTitle>
                    <CardDescription className="pt-1 text-[13.5px] leading-relaxed whitespace-pre-line text-muted-foreground">
                        {message}
                    </CardDescription>
                </CardHeader>

                <CardContent className="flex flex-col gap-4 p-0">
                    {maintenance.estimated_end && (
                        <div className="flex items-center gap-2.5 rounded-md border border-border bg-muted/40 px-3.5 py-2.5 text-[13px]">
                            <Clock className="size-4 shrink-0 text-primary" />
                            <span>
                                Estimasi selesai:{' '}
                                <b className="text-foreground">
                                    {maintenance.estimated_end}
                                </b>
                            </span>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-2 pt-2">
                        <Button
                            type="button"
                            onClick={reloadPage}
                            disabled={busy}
                            className="gap-1.5"
                        >
                            <RefreshCw className="size-4" />
                            Muat Ulang Halaman
                        </Button>

                        {impersonating ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={backToSuperAdmin}
                                disabled={busy}
                                className="gap-1.5"
                            >
                                <ShieldAlert className="size-4 text-amber-600" />
                                Kembali ke Super Admin
                            </Button>
                        ) : signed_in ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={signOut}
                                disabled={busy}
                                className="gap-1.5"
                            >
                                <LogOut className="size-4" />
                                Keluar
                            </Button>
                        ) : (
                            <Button type="button" variant="outline" asChild>
                                <Link href={login()} className="gap-1.5">
                                    <LogIn className="size-4" />
                                    Masuk sebagai Super Admin
                                </Link>
                            </Button>
                        )}
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
