import * as DialogPrimitive from '@radix-ui/react-dialog';
import {
    Camera,
    CameraOff,
    Images,
    RotateCw,
    SwitchCamera,
    X,
    Zap,
    ZapOff,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { BarButton } from '@/components/photo-viewer';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useBlackStatusBar } from '@/hooks/use-black-status-bar';
import {
    canOpenCamera,
    hasSeveralCameras,
    hasTorch,
    rotatePhoto,
    setTorch,
    startCamera,
    stopCamera,
    takePhoto,
} from '@/lib/camera';
import type { Facing } from '@/lib/camera';
import {
    cancelPicking,
    givePhotos,
    installPhotoPicker,
    notPicking,
    openCamera,
    openGallery,
    openPhoneCamera,
    photoPicking,
    subscribePicking,
} from '@/lib/photo-picker';
import { cn } from '@/lib/utils';

/**
 * "Kamera" or "Galeri" for every photo field on a phone, and the camera inside
 * the app (user, 2026-12-24). See lib/photo-picker.ts for how a field gets here.
 */
export function PhotoPicker() {
    const { step, multiple, documents } = useSyncExternalStore(
        subscribePicking,
        photoPicking,
        notPicking,
    );

    useEffect(() => installPhotoPicker(), []);

    const onOpenChange = (open: boolean) => {
        if (!open) {
            cancelPicking();
        }
    };

    return (
        <>
            <Sheet open={step === 'choose'} onOpenChange={onOpenChange}>
                <SheetContent
                    side="bottom"
                    className="mx-auto max-w-lg gap-0 rounded-t-2xl pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-none data-[state=closed]:duration-200 data-[state=open]:duration-300"
                >
                    <SheetHeader className="pb-2">
                        <SheetTitle>Tambah foto</SheetTitle>
                        <SheetDescription className="sr-only">
                            Pilih sumber foto
                        </SheetDescription>
                    </SheetHeader>
                    <Source
                        icon={Camera}
                        title="Kamera"
                        hint={
                            canOpenCamera()
                                ? 'Foto langsung, tidak tersimpan di galeri HP'
                                : 'Ambil foto langsung'
                        }
                        onClick={openCamera}
                    />
                    <Source
                        icon={Images}
                        title={documents ? 'Galeri atau PDF' : 'Galeri'}
                        hint={
                            documents
                                ? 'Pilih foto atau berkas PDF yang sudah ada di HP'
                                : 'Pilih foto yang sudah ada di HP'
                        }
                        onClick={openGallery}
                    />
                </SheetContent>
            </Sheet>

            <DialogPrimitive.Root
                open={step === 'camera'}
                onOpenChange={onOpenChange}
            >
                <DialogPrimitive.Portal>
                    <DialogPrimitive.Content
                        aria-describedby={undefined}
                        className="photo-screen fixed inset-0 z-[80] flex animate-in flex-col overflow-hidden bg-black text-white duration-200 fade-in-0 outline-none select-none print:hidden"
                        onOpenAutoFocus={(event) => {
                            event.preventDefault();
                            (event.currentTarget as HTMLElement).focus();
                        }}
                    >
                        <CameraScreen
                            open={step === 'camera'}
                            multiple={multiple}
                        />
                    </DialogPrimitive.Content>
                </DialogPrimitive.Portal>
            </DialogPrimitive.Root>
        </>
    );
}

function Source({
    icon: Icon,
    title,
    hint,
    onClick,
}: {
    icon: LucideIcon;
    title: string;
    hint: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="flex min-h-16 items-center gap-4 px-4 py-2 text-left outline-none focus-visible:bg-muted active:bg-muted"
        >
            <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                <Icon className="size-5" />
            </span>
            <span className="min-w-0">
                <span className="block text-sm font-medium">{title}</span>
                <span className="block text-xs text-muted-foreground">
                    {hint}
                </span>
            </span>
        </button>
    );
}

type Shot = { photo: File; url: string };

const PROBLEMS: Record<string, [title: string, hint: string]> = {
    NotAllowedError: [
        'Kamera belum diizinkan',
        'Izinkan kamera untuk KIT-SIPP di pengaturan browser, lalu coba lagi. Anda juga bisa memakai pilihan di bawah.',
    ],
    NotReadableError: [
        'Kamera sedang dipakai aplikasi lain',
        'Tutup aplikasi yang memakai kamera, lalu coba lagi.',
    ],
    NotFoundError: [
        'Kamera tidak ditemukan',
        'Pilih foto dari galeri sebagai gantinya.',
    ],
};

function CameraScreen({
    open,
    multiple,
}: {
    open: boolean;
    multiple: boolean;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const stream = useRef<MediaStream | null>(null);
    const urls = useRef(new Set<string>());
    const [facing, setFacing] = useState<Facing>('environment');
    const [attempt, setAttempt] = useState(0);
    const [live, setLive] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const [torch, setTorchState] = useState<'none' | 'off' | 'on'>('none');
    const [several, setSeveral] = useState(false);
    const [shots, setShots] = useState<Shot[]>([]);
    const [reviewing, setReviewing] = useState(false);
    const [busy, setBusy] = useState(false);
    const last = shots.at(-1);

    useBlackStatusBar(open);

    // The camera runs only while this screen is open and in front.
    useEffect(() => {
        let run = 0;

        const stop = () => {
            run += 1;
            stopCamera(stream.current);
            stream.current = null;
            setLive(false);
            setTorchState('none');
        };

        const start = async () => {
            stop();

            const mine = run;

            try {
                const next = await startCamera(facing);

                if (mine !== run || !video.current) {
                    stopCamera(next);

                    return;
                }

                stream.current = next;
                video.current.srcObject = next;
                setTorchState(hasTorch(next) ? 'off' : 'none');
                setSeveral(await hasSeveralCameras());
            } catch (error) {
                if (mine === run) {
                    setProblem(error instanceof Error ? error.name : 'Error');
                }
            }
        };

        const onVisibility = () => (document.hidden ? stop() : void start());

        if (open) {
            void start();
            document.addEventListener('visibilitychange', onVisibility);
        }

        return () => {
            document.removeEventListener('visibilitychange', onVisibility);
            stop();
        };
    }, [open, facing, attempt]);

    useEffect(() => {
        const made = urls.current;

        return () => made.forEach((url) => URL.revokeObjectURL(url));
    }, []);

    const shotOf = (photo: File): Shot => {
        const url = URL.createObjectURL(photo);
        urls.current.add(url);

        return { photo, url };
    };

    const work = async (task: () => Promise<void>) => {
        if (busy) {
            return;
        }

        setBusy(true);

        try {
            await task();
        } catch {
            toast.error('Foto gagal diambil. Silakan ulangi.');
        }

        setBusy(false);
    };

    const shoot = () =>
        work(async () => {
            if (video.current) {
                const shot = shotOf(await takePhoto(video.current));
                setShots((taken) => [...taken, shot]);
                setReviewing(true);
            }
        });

    const rotate = () =>
        work(async () => {
            if (last) {
                const turned = shotOf(await rotatePhoto(last.photo));
                setShots((taken) => [...taken.slice(0, -1), turned]);
            }
        });

    const toggleTorch = async () => {
        const next = torch === 'on' ? 'off' : 'on';

        if (stream.current) {
            await setTorch(stream.current, next === 'on').then(
                () => setTorchState(next),
                () => setTorchState('none'),
            );
        }
    };

    const [problemTitle, problemHint] = PROBLEMS[problem ?? ''] ?? [
        'Kamera tidak dapat dibuka',
        'Coba lagi, atau pakai pilihan di bawah.',
    ];

    return (
        <>
            <header className="flex shrink-0 items-center gap-1 px-2 pt-[env(safe-area-inset-top)]">
                <div className="flex h-14 min-w-0 flex-1 flex-col justify-center pl-2">
                    <DialogPrimitive.Title className="text-sm font-medium">
                        {reviewing ? 'Periksa foto' : 'Kamera'}
                    </DialogPrimitive.Title>
                    <p aria-live="polite" className="text-xs text-white/70">
                        {multiple && shots.length > 0
                            ? `${shots.length} foto diambil`
                            : !problem && 'Tidak tersimpan di galeri HP'}
                    </p>
                </div>
                {reviewing ? (
                    <BarButton
                        label="Putar foto"
                        disabled={busy}
                        onClick={() => void rotate()}
                    >
                        <RotateCw className="size-5" />
                    </BarButton>
                ) : (
                    torch !== 'none' && (
                        <BarButton
                            label={
                                torch === 'on'
                                    ? 'Matikan lampu'
                                    : 'Nyalakan lampu'
                            }
                            onClick={() => void toggleTorch()}
                        >
                            {torch === 'on' ? (
                                <Zap className="size-5 fill-current" />
                            ) : (
                                <ZapOff className="size-5" />
                            )}
                        </BarButton>
                    )
                )}
                <BarButton label="Tutup kamera" onClick={cancelPicking}>
                    <X className="size-6" />
                </BarButton>
            </header>

            <div className="relative min-h-0 flex-1">
                {problem ? (
                    <div className="flex h-full flex-col items-center justify-center gap-2 px-8 text-center">
                        <CameraOff className="mb-1 size-9 text-white/60" />
                        <p className="font-medium">{problemTitle}</p>
                        <p className="max-w-xs text-sm text-white/70">
                            {problemHint}
                        </p>
                    </div>
                ) : (
                    <video
                        ref={video}
                        autoPlay
                        muted
                        playsInline
                        aria-label="Tampilan kamera"
                        onLoadedData={() => setLive(true)}
                        className={cn(
                            'absolute inset-0 size-full object-contain transition-opacity duration-150',
                            facing === 'user' && '-scale-x-100',
                            !live && 'opacity-0',
                            busy && 'opacity-50',
                        )}
                    />
                )}
                {!live && !problem && (
                    <div className="shimmer absolute inset-x-0 top-1/2 mx-auto aspect-[3/4] max-h-full max-w-full -translate-y-1/2 bg-white/10" />
                )}
                {reviewing && last && (
                    <img
                        src={last.url}
                        alt="Foto yang baru diambil"
                        className="absolute inset-0 size-full bg-black object-contain"
                    />
                )}
            </div>

            <footer className="flex min-h-32 shrink-0 items-center justify-center gap-2 px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                {problem ? (
                    <div className="grid w-full max-w-xs gap-2">
                        <Action
                            primary
                            onClick={() => {
                                setProblem(null);
                                setAttempt((count) => count + 1);
                            }}
                        >
                            Coba lagi
                        </Action>
                        <Action onClick={openPhoneCamera}>
                            Pakai kamera bawaan HP
                        </Action>
                        <Action onClick={openGallery}>Pilih dari galeri</Action>
                    </div>
                ) : reviewing ? (
                    <>
                        <Action
                            onClick={() => {
                                setShots((taken) => taken.slice(0, -1));
                                setReviewing(false);
                            }}
                        >
                            Ulangi
                        </Action>
                        {multiple && (
                            <Action onClick={() => setReviewing(false)}>
                                Foto lagi
                            </Action>
                        )}
                        <Action
                            primary
                            onClick={() =>
                                void givePhotos(shots.map(({ photo }) => photo))
                            }
                        >
                            {shots.length > 1
                                ? `Pakai ${shots.length} foto`
                                : 'Pakai foto'}
                        </Action>
                    </>
                ) : (
                    <div className="grid w-full max-w-sm grid-cols-3 items-center justify-items-center">
                        {last ? (
                            <button
                                type="button"
                                aria-label="Lihat foto terakhir"
                                onClick={() => setReviewing(true)}
                                className="size-12 overflow-hidden rounded-md border border-white/60 outline-none focus-visible:ring-2 focus-visible:ring-white"
                            >
                                <img
                                    src={last.url}
                                    alt=""
                                    className="size-full object-cover"
                                />
                            </button>
                        ) : (
                            <span />
                        )}
                        <button
                            type="button"
                            aria-label="Ambil foto"
                            disabled={!live || busy}
                            onClick={() => void shoot()}
                            className="group size-[4.5rem] rounded-full border-4 border-white p-1 outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-4 focus-visible:ring-offset-black disabled:opacity-40"
                        >
                            <span className="block size-full rounded-full bg-white transition-transform duration-100 group-active:scale-90" />
                        </button>
                        {several && (
                            <BarButton
                                label="Ganti kamera depan / belakang"
                                onClick={() =>
                                    setFacing(
                                        facing === 'user'
                                            ? 'environment'
                                            : 'user',
                                    )
                                }
                                className="bg-white/10"
                            >
                                <SwitchCamera className="size-6" />
                            </BarButton>
                        )}
                    </div>
                )}
            </footer>
        </>
    );
}

function Action({
    primary,
    onClick,
    children,
}: {
    primary?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={cn(
                'h-12 min-w-0 flex-1 rounded-md px-2 text-sm font-medium whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-white',
                primary
                    ? 'bg-primary text-primary-foreground active:bg-primary/80'
                    : 'border border-white/40 active:bg-white/15',
            )}
        >
            {children}
        </button>
    );
}
