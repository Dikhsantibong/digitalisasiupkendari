import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ClockAlert, Lock, Mail, Wrench } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { InstallAppLink } from '@/components/install-app-link';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { clearLoginIntro, markLoginIntro } from '@/lib/login-intro';
import {
    consumeSessionExpiredNotice,
    syncAuthState,
} from '@/lib/session-guard';
import { home } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    sessionExpired?: string | null;
    canResetPassword: boolean;
    serviceUnits?: string[];
};

/** Five reporting divisions covered under UP Kendari. */
const DIVISIONS = [
    {
        code: '01',
        title: 'Operasi',
        description:
            'Logsheet operator, mutasi shift, neraca BBM & pelumas, dan Berita Acara.',
    },
    {
        code: '02',
        title: 'Pemeliharaan',
        description:
            'Work Order, Service Request, jadwal kegiatan, FLM, dan laporan keandalan.',
    },
    {
        code: '03',
        title: 'K3 & Keamanan',
        description:
            'Patroli keamanan, inspeksi APAR & fasilitas darurat, APD, dan kondisi K3.',
    },
    {
        code: '04',
        title: 'Logistik & Gudang',
        description:
            'Kondisi stok material & tools, inventarisasi, dan jadwal kegiatan gudang.',
    },
    {
        code: '05',
        title: 'PdM & MATLEV',
        description:
            'Pemantauan vibrasi, kualitas pelumas, sampel uji, dan realisasi prediktif.',
    },
] as const;

export default function Login({
    status,
    sessionExpired,
    canResetPassword,
    serviceUnits = [],
}: Props) {
    const currentYear = new Date().getFullYear();
    const maintenance = usePage().props.maintenance;
    const [storedExpiredNotice] = useState<string | null>(() =>
        consumeSessionExpiredNotice(),
    );
    const expiredNotice = sessionExpired ?? storedExpiredNotice;

    useEffect(() => {
        syncAuthState(false, 'auth/login');
        // A logo animation left from an earlier attempt that never logged in.
        clearLoginIntro();
    }, []);

    return (
        <div className="flex min-h-dvh w-full flex-col bg-background text-foreground lg:grid lg:grid-cols-12">
            <Head title="Masuk" />

            <main className="flex flex-1 flex-col justify-center gap-6 px-4 py-6 sm:gap-8 sm:px-8 sm:py-8 lg:col-span-6 lg:min-h-dvh lg:justify-between lg:px-10 lg:py-8 xl:col-span-5 xl:px-12 xl:py-10">
                <div className="mx-auto flex w-full max-w-md items-center justify-between gap-3 pb-1 lg:border-b lg:border-border lg:pb-4">
                    <Link href={home()} className="flex items-center gap-3">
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
                    </Link>
                    <span className="text-xs font-medium text-muted-foreground">
                        UP Kendari
                    </span>
                </div>

                <div className="mx-auto flex w-full max-w-md items-center lg:flex-1">
                    <Card className="w-full gap-0 border-border bg-card p-6 sm:p-8">
                        <CardHeader className="mb-6 gap-1.5 border-b border-border p-0 pb-5">
                            <p className="text-xs font-semibold tracking-wide text-primary uppercase">
                                KIT-SIPP
                            </p>
                            <CardTitle className="text-xl font-semibold tracking-tight text-foreground">
                                Masuk ke Aplikasi
                            </CardTitle>
                            <CardDescription className="text-[13px] text-muted-foreground">
                                Digitalisasi pelaporan pembangkit lingkup PT PLN
                                Nusantara Power UP Kendari.
                            </CardDescription>
                        </CardHeader>

                        <CardContent className="p-0">
                            {maintenance?.enabled && (
                                <div
                                    role="status"
                                    className="mb-5 flex items-start gap-2.5 rounded-md border border-amber-400/70 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950"
                                >
                                    <Wrench className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            Mode Maintenance Sedang Aktif
                                        </p>
                                        <p className="mt-0.5 text-xs opacity-90">
                                            Saat ini hanya akun Super Admin yang
                                            dapat mengakses aplikasi.
                                        </p>
                                    </div>
                                </div>
                            )}

                            {expiredNotice && (
                                <div
                                    role="alert"
                                    className="mb-5 flex items-start gap-2.5 rounded-md border border-amber-400/70 bg-amber-50 px-3.5 py-3 text-[13px] text-amber-950"
                                    data-test="session-expired-alert"
                                >
                                    <ClockAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            Sesi Anda Telah Berakhir
                                        </p>
                                        <p className="mt-0.5 text-xs opacity-90">
                                            {expiredNotice}
                                        </p>
                                    </div>
                                </div>
                            )}

                            {status && (
                                <div className="mb-5 rounded-md border border-primary/30 bg-secondary px-3.5 py-2.5 text-[13px] text-secondary-foreground">
                                    {status}
                                </div>
                            )}

                            <Form
                                {...store.form()}
                                resetOnSuccess={['password']}
                                // The PLN logo animation plays after a successful login (LoginIntro).
                                onStart={markLoginIntro}
                                onError={clearLoginIntro}
                                className="flex flex-col gap-4"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <div className="flex flex-col gap-2">
                                            <Label htmlFor="email">
                                                Email{' '}
                                                <span className="text-destructive">
                                                    *
                                                </span>
                                            </Label>
                                            <div className="relative">
                                                <Mail className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                                <Input
                                                    id="email"
                                                    type="email"
                                                    name="email"
                                                    required
                                                    autoFocus
                                                    tabIndex={1}
                                                    autoComplete="email"
                                                    placeholder="nama@upkendari.co.id"
                                                    className="h-10 pl-9"
                                                />
                                            </div>
                                            <InputError
                                                message={errors.email}
                                            />
                                        </div>

                                        <div className="flex flex-col gap-2">
                                            <Label htmlFor="password">
                                                Kata Sandi{' '}
                                                <span className="text-destructive">
                                                    *
                                                </span>
                                            </Label>
                                            <div className="relative">
                                                <Lock className="pointer-events-none absolute top-1/2 left-3 z-10 size-4 -translate-y-1/2 text-muted-foreground" />
                                                <PasswordInput
                                                    id="password"
                                                    name="password"
                                                    required
                                                    tabIndex={2}
                                                    autoComplete="current-password"
                                                    placeholder="Masukkan kata sandi"
                                                    className="h-10 pl-9"
                                                />
                                            </div>
                                            <InputError
                                                message={errors.password}
                                            />
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                                            <div className="flex items-center gap-2">
                                                <Checkbox
                                                    id="remember"
                                                    name="remember"
                                                    tabIndex={3}
                                                />
                                                <Label
                                                    htmlFor="remember"
                                                    className="cursor-pointer font-normal text-muted-foreground"
                                                >
                                                    Ingat saya
                                                </Label>
                                            </div>
                                            {canResetPassword && (
                                                <TextLink
                                                    href={request()}
                                                    className="text-[13px]"
                                                    tabIndex={5}
                                                >
                                                    Lupa kata sandi?
                                                </TextLink>
                                            )}
                                        </div>

                                        <Button
                                            type="submit"
                                            className="mt-1 h-10 w-full"
                                            tabIndex={4}
                                            disabled={processing}
                                            data-test="login-button"
                                        >
                                            {processing ? (
                                                <>
                                                    <Spinner />
                                                    Memproses…
                                                </>
                                            ) : (
                                                'Masuk'
                                            )}
                                        </Button>
                                    </>
                                )}
                            </Form>

                            <div className="mt-6 flex flex-col gap-3 border-t border-border pt-5">
                                <InstallAppLink className="mt-0" />

                                {/* Phone: only the sign-in form (user, 2026-11-22). */}
                                <p className="hidden text-xs text-muted-foreground lg:block">
                                    Khusus personel terdaftar PT PLN Nusantara
                                    Power UP Kendari.
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <p className="mx-auto hidden w-full max-w-md border-t border-border pt-4 text-xs text-muted-foreground lg:block">
                    &copy; {currentYear} PT PLN Nusantara Power — Unit
                    Pembangkitan Kendari
                </p>
            </main>

            {/* Identity panel: the UP Kendari building under a solid brand overlay. */}
            <aside className="relative hidden flex-col overflow-hidden lg:col-span-6 lg:flex lg:min-h-dvh lg:px-12 lg:py-10 xl:col-span-7 xl:px-16 xl:py-12">
                <div
                    className="absolute inset-0 bg-cover bg-center"
                    style={{
                        backgroundImage: "url('/background/bg-login.jpeg')",
                    }}
                    aria-hidden
                />
                <div className="absolute inset-0 bg-chart-5/90" aria-hidden />

                <div className="relative mx-auto flex w-full max-w-xl flex-1 flex-col justify-between gap-8">
                    <div className="flex items-center justify-between gap-4 border-b border-white/15 pb-5">
                        <img
                            src="/logo/logo.png"
                            alt="PT PLN Nusantara Power"
                            className="h-7 w-auto"
                        />
                        <span className="text-xs font-medium text-white/75">
                            Unit Pembangkitan Kendari
                        </span>
                    </div>

                    <div className="my-auto">
                        <p className="text-xs font-semibold tracking-[0.14em] text-white/70 uppercase">
                            Digitalisasi Pelaporan Pembangkit
                        </p>
                        <h1 className="mt-3 text-[28px] leading-tight font-semibold tracking-tight text-white xl:text-[32px]">
                            Sistem Informasi Pelaporan Pembangkit
                        </h1>
                        <p className="mt-3 text-sm leading-relaxed text-white/80">
                            Pencatatan operasional harian, konsolidasi laporan
                            bulanan, dan pengesahan berjenjang untuk seluruh
                            unit pembangkit lingkup Unit Pembangkitan Kendari.
                        </p>

                        <div className="mt-10">
                            <p className="mb-2 text-xs font-semibold tracking-[0.12em] text-white/60 uppercase">
                                Bidang Pelaporan
                            </p>
                            <dl className="divide-y divide-white/15 border-y border-white/15">
                                {DIVISIONS.map((division) => (
                                    <div
                                        key={division.code}
                                        className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-[11.5rem_1fr] sm:items-baseline sm:gap-4"
                                    >
                                        <dt className="flex items-baseline gap-2.5 text-[13px] font-medium text-white">
                                            <span className="font-mono text-xs text-white/50">
                                                {division.code}
                                            </span>
                                            <span>{division.title}</span>
                                        </dt>
                                        <dd className="text-[13px] leading-relaxed text-white/75">
                                            {division.description}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </div>

                    {serviceUnits.length > 0 && (
                        <p className="border-t border-white/15 pt-4 text-xs leading-relaxed text-white/70">
                            <span className="font-medium text-white">
                                Lingkup Unit Layanan:
                            </span>{' '}
                            {serviceUnits.join(' · ')}
                        </p>
                    )}
                </div>
            </aside>
        </div>
    );
}

// Full-screen split layout, without the narrow auth wrapper.
Login.layout = (page: React.ReactNode) => page;
