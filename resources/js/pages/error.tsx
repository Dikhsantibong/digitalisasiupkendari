import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Ban,
    ClockAlert,
    FileSearch,
    Home,
    Info,
    Lock,
    LogIn,
    RefreshCw,
    ServerCrash,
    ShieldAlert,
    ShieldBan,
    Timer,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { cn } from '@/lib/utils';
import impersonation from '@/routes/impersonation';

type Tone = 'danger' | 'warning' | 'info';

type Props = {
    status: number;
    badge: string;
    title: string;
    description: string;
    hint: string;
    tone: Tone;
    detail?: string | null;
    path?: string;
    signed_in?: boolean;
    home_url: string;
    home_label: string;
    login_url: string;
    impersonating?: boolean;
};

const STATUS_ICONS: Record<number, LucideIcon> = {
    401: Lock,
    403: ShieldBan,
    404: FileSearch,
    405: Ban,
    419: ClockAlert,
    429: Timer,
    500: ServerCrash,
    503: Wrench,
};

const TONE_CLASSES: Record<Tone, string> = {
    danger: 'border-red-300 bg-red-50 text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300',
    warning:
        'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
    info: 'border-primary/30 bg-secondary text-primary',
};

export default function ErrorPage({
    status,
    badge,
    title,
    description,
    hint,
    tone,
    detail = null,
    path,
    home_url,
    home_label,
    login_url,
    impersonating = false,
}: Props) {
    const [busy, setBusy] = useState(false);
    const StatusIcon = STATUS_ICONS[status] ?? AlertTriangle;

    const reloadPage = () => {
        window.location.reload();
    };

    const goBack = () => {
        if (window.history.length > 1) {
            window.history.back();

            return;
        }

        window.location.assign(home_url);
    };

    const backToSuperAdmin = () => {
        setBusy(true);
        router.post(
            impersonation.stop().url,
            {},
            { onFinish: () => setBusy(false) },
        );
    };

    const preferReload = status === 429 || status === 500 || status === 503;
    const preferLogin = status === 401 || status === 419;

    return (
        <div className="flex min-h-dvh w-full flex-col items-center justify-center bg-background p-4 text-foreground">
            <Head title={`${status} - ${badge}`} />

            <Card className="w-full max-w-lg gap-0 rounded-md border-border bg-card p-6 shadow-none sm:p-8">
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
                    <span
                        className={cn(
                            'inline-flex items-center gap-1.5 rounded-sm border px-2 py-0.5 text-[11px] font-semibold tracking-wider uppercase',
                            TONE_CLASSES[tone],
                        )}
                    >
                        <StatusIcon className="size-3.5" />
                        {badge}
                    </span>
                </div>

                <CardHeader className="gap-1.5 p-0 pb-4">
                    <p className="text-xs font-semibold tracking-wide text-primary uppercase">
                        KIT-SIPP · UP Kendari
                    </p>
                    <div className="flex items-baseline gap-3">
                        <span className="text-3xl leading-none font-bold tracking-tight text-foreground tabular-nums">
                            {status}
                        </span>
                        <CardTitle className="text-xl leading-snug font-semibold tracking-tight text-foreground">
                            {title}
                        </CardTitle>
                    </div>
                    <CardDescription className="pt-1 text-[13.5px] leading-relaxed text-muted-foreground">
                        {description}
                    </CardDescription>
                </CardHeader>

                <CardContent className="flex flex-col gap-3.5 p-0">
                    {detail && (
                        <div className="flex items-start gap-2.5 rounded-md border border-border bg-secondary px-3.5 py-2.5 text-[13px] leading-relaxed text-foreground">
                            <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>{detail}</span>
                        </div>
                    )}

                    <p className="text-[13px] leading-relaxed text-muted-foreground">
                        {hint}
                    </p>

                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                        <span>
                            Kode:{' '}
                            <strong className="font-semibold text-foreground tabular-nums">
                                HTTP {status}
                            </strong>
                        </span>
                        {path && (
                            <span className="min-w-0 truncate font-mono text-[11.5px]">
                                {path}
                            </span>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 pt-2">
                        {preferReload ? (
                            <>
                                <Button
                                    type="button"
                                    onClick={reloadPage}
                                    disabled={busy}
                                    className="gap-1.5"
                                >
                                    <RefreshCw className="size-4" />
                                    Muat Ulang Halaman
                                </Button>
                                <Button variant="outline" asChild>
                                    <a href={home_url} className="gap-1.5">
                                        <Home className="size-4" />
                                        {home_label}
                                    </a>
                                </Button>
                            </>
                        ) : preferLogin ? (
                            <>
                                <Button asChild>
                                    <a href={login_url} className="gap-1.5">
                                        <LogIn className="size-4" />
                                        Masuk ke Aplikasi
                                    </a>
                                </Button>
                                {status === 419 ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={reloadPage}
                                        disabled={busy}
                                        className="gap-1.5"
                                    >
                                        <RefreshCw className="size-4" />
                                        Muat Ulang Halaman
                                    </Button>
                                ) : (
                                    <Button variant="outline" asChild>
                                        <a href={home_url} className="gap-1.5">
                                            <Home className="size-4" />
                                            {home_label}
                                        </a>
                                    </Button>
                                )}
                            </>
                        ) : (
                            <>
                                <Button asChild>
                                    <a href={home_url} className="gap-1.5">
                                        <Home className="size-4" />
                                        {home_label}
                                    </a>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={goBack}
                                    disabled={busy}
                                    className="gap-1.5"
                                >
                                    <ArrowLeft className="size-4" />
                                    Halaman Sebelumnya
                                </Button>
                            </>
                        )}

                        {impersonating && (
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
                        )}
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
