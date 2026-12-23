import * as DialogPrimitive from '@radix-ui/react-dialog';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    ImageOff,
    X,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import {
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import type { ReactNode } from 'react';
import { useBlackStatusBar } from '@/hooks/use-black-status-bar';
import { attachPhotoGestures } from '@/lib/photo-gestures';
import type { PhotoGestures } from '@/lib/photo-gestures';
import {
    closePhotos,
    installPhotoLinks,
    photoViewing,
    subscribePhotos,
} from '@/lib/photo-viewer';
import type { Photo, PhotoViewing } from '@/lib/photo-viewer';
import { cn } from '@/lib/utils';

type Size = { width: number; height: number };

/**
 * One photo viewer for the whole app, phone and desktop (user, 2026-12-24): the
 * photo grows out of its thumbnail over a black screen. Close with the button,
 * the phone's back button, Esc, a tap beside the photo or a swipe down.
 * See lib/photo-viewer.ts for how a page's photos get here.
 */
export function PhotoViewer() {
    const viewing = useSyncExternalStore(
        subscribePhotos,
        photoViewing,
        () => null,
    );

    useEffect(() => installPhotoLinks(), []);

    return viewing ? (
        // A Radix dialog, so it also works from inside another dialog.
        <DialogPrimitive.Root
            key={viewing.id}
            open={viewing.open}
            onOpenChange={(open) => {
                if (!open) {
                    closePhotos();
                }
            }}
        >
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-[80]" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    className="photo-screen fixed inset-0 z-[80] overflow-hidden text-white outline-none select-none print:hidden"
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        (event.currentTarget as HTMLElement).focus();
                    }}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        viewing.origins[viewing.index]
                            ?.closest<HTMLElement>('a, button')
                            ?.focus({ preventScroll: true });
                    }}
                >
                    <Screen viewing={viewing} />
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    ) : null;
}

/** The size a thumbnail already knows of its photo, so the photo opens without a wait. */
function knownSize(origin: Element | undefined, photo: Photo): Size | null {
    return origin instanceof HTMLImageElement &&
        origin.naturalWidth > 0 &&
        origin.src === new URL(photo.url, window.location.href).href
        ? { width: origin.naturalWidth, height: origin.naturalHeight }
        : null;
}

/** As large as fits; a small picture is enlarged at most twice, or it turns to blur. */
function fitted(size: Size, room: Size): Size {
    const scale = Math.min(
        room.width / size.width,
        room.height / size.height,
        2,
    );

    return { width: size.width * scale, height: size.height * scale };
}

/** Tells the animation where the thumbnail is; without one the photo only fades. */
function aimAtThumbnail(
    frame: HTMLElement,
    stage: HTMLElement,
    origin: Element | undefined,
) {
    const thumb = origin?.isConnected ? origin.getBoundingClientRect() : null;
    const visible =
        thumb !== null &&
        thumb.width > 0 &&
        thumb.bottom > 0 &&
        thumb.right > 0 &&
        thumb.top < window.innerHeight &&
        thumb.left < window.innerWidth;

    if (!visible) {
        frame.style.setProperty('--photo-from', 'scale(0.94)');
        frame.style.setProperty('--photo-crop', 'none');
        frame.style.setProperty('--photo-whole', 'none');
        frame.style.setProperty('--photo-fade', '0');

        return;
    }

    const area = stage.getBoundingClientRect();
    const { offsetWidth: width, offsetHeight: height } = frame;
    const scale = Math.max(thumb.width / width, thumb.height / height);
    const cut = (part: number, whole: number) =>
        `${Math.max(0, 50 - (part / (whole * scale)) * 50)}%`;
    const x = thumb.left + thumb.width / 2 - area.left - area.width / 2;
    const y = thumb.top + thumb.height / 2 - area.top - area.height / 2;

    frame.style.setProperty(
        '--photo-from',
        `translate(${x}px, ${y}px) scale(${scale})`,
    );
    frame.style.setProperty(
        '--photo-crop',
        `inset(${cut(thumb.height, height)} ${cut(thumb.width, width)} round ${6 / scale}px)`,
    );
    frame.style.setProperty('--photo-whole', 'inset(0 round 0px)');
    frame.style.setProperty('--photo-fade', '1');
}

function Screen({ viewing }: { viewing: NonNullable<PhotoViewing> }) {
    const { open, photos, origins, index: start } = viewing;
    const [index, setIndex] = useState(start);
    const [zoomed, setZoomed] = useState(false);
    const [room, setRoom] = useState<Size | null>(null);
    const surface = useRef<HTMLDivElement>(null);
    const stage = useRef<HTMLDivElement>(null);
    const track = useRef<HTMLDivElement>(null);
    const backdrop = useRef<HTMLDivElement>(null);
    const gestures = useRef<PhotoGestures | null>(null);
    const photo = photos[index];
    const count = photos.length;

    useLayoutEffect(() => {
        const area = stage.current;

        if (!area || !surface.current || !track.current || !backdrop.current) {
            return;
        }

        const measure = () =>
            setRoom({ width: area.clientWidth, height: area.clientHeight });
        const resized = new ResizeObserver(measure);
        const attached = attachPhotoGestures({
            surface: surface.current,
            stage: area,
            track: track.current,
            backdrop: backdrop.current,
            count,
            start,
            onIndex: setIndex,
            onZoom: setZoomed,
            onClose: closePhotos,
        });

        measure();
        resized.observe(area);
        gestures.current = attached;

        return () => {
            resized.disconnect();
            attached.detach();
        };
    }, [count, start]);

    // Before the first frame of opening and of closing.
    const measured = room !== null;
    useLayoutEffect(() => {
        const frame = track.current?.children[index]?.firstElementChild;
        // An enlarged photo only fades: its thumbnail shows another part of it.
        const enlarged = !open && gestures.current?.reset();

        if (measured && stage.current && frame instanceof HTMLElement) {
            aimAtThumbnail(
                frame,
                stage.current,
                enlarged ? undefined : origins[index],
            );
        }
    }, [open, index, origins, measured]);

    useBlackStatusBar(open);

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                gestures.current?.go(event.key === 'ArrowLeft' ? -1 : 1);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    return (
        <>
            <div
                ref={backdrop}
                className="photo-backdrop absolute inset-0 bg-black"
            />
            <div ref={surface} className="absolute inset-0 touch-none">
                <div
                    ref={stage}
                    className="absolute inset-x-0 top-[calc(3.5rem+env(safe-area-inset-top))] bottom-[max(1rem,env(safe-area-inset-bottom))] md:inset-x-16"
                >
                    <div ref={track} className="flex h-full gap-6">
                        {photos.map((item, position) => (
                            <div
                                key={item.url}
                                className="flex size-full shrink-0 items-center justify-center"
                                aria-hidden={position !== index}
                            >
                                {room && Math.abs(position - index) <= 1 && (
                                    <Picture
                                        photo={item}
                                        known={knownSize(
                                            origins[position],
                                            item,
                                        )}
                                        room={room}
                                        zoomed={zoomed && position === index}
                                        motion={
                                            position !== index
                                                ? undefined
                                                : !open
                                                  ? 'photo-shrink'
                                                  : position === start
                                                    ? 'photo-grow'
                                                    : undefined
                                        }
                                    />
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            <header className="photo-bar absolute inset-x-0 top-0 flex items-center gap-1 bg-black/50 px-2 pt-[env(safe-area-inset-top)]">
                <div className="flex h-14 min-w-0 flex-1 flex-col justify-center pl-2">
                    <DialogPrimitive.Title className="truncate text-sm font-medium">
                        {photo.title}
                    </DialogPrimitive.Title>
                    {count > 1 && (
                        <p
                            aria-live="polite"
                            className="text-xs text-white/70 tabular-nums"
                        >
                            {index + 1} dari {count}
                        </p>
                    )}
                </div>
                <BarButton
                    label={zoomed ? 'Perkecil foto' : 'Perbesar foto'}
                    onClick={() => gestures.current?.toggleZoom()}
                >
                    {zoomed ? (
                        <ZoomOut className="size-5" />
                    ) : (
                        <ZoomIn className="size-5" />
                    )}
                </BarButton>
                {/* A photo that is not saved yet is still on the device itself. */}
                {!photo.url.startsWith('blob:') && (
                    <a
                        href={photo.url}
                        download
                        aria-label="Unduh foto"
                        title="Unduh foto"
                        className={BAR_BUTTON}
                    >
                        <Download className="size-5" />
                    </a>
                )}
                <BarButton label="Tutup foto" onClick={closePhotos}>
                    <X className="size-6" />
                </BarButton>
            </header>

            {count > 1 && (
                <>
                    <BarButton
                        label="Foto sebelumnya"
                        disabled={index === 0}
                        onClick={() => gestures.current?.go(-1)}
                        className="photo-bar absolute top-1/2 left-3 hidden md:flex"
                    >
                        <ChevronLeft className="size-7" />
                    </BarButton>
                    <BarButton
                        label="Foto berikutnya"
                        disabled={index === count - 1}
                        onClick={() => gestures.current?.go(1)}
                        className="photo-bar absolute top-1/2 right-3 hidden md:flex"
                    >
                        <ChevronRight className="size-7" />
                    </BarButton>
                </>
            )}
        </>
    );
}

const BAR_BUTTON =
    'flex size-11 shrink-0 items-center justify-center rounded-full text-white outline-none hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white disabled:opacity-30';

/** Icon button on the black screens (photo, camera). */
export function BarButton({
    label,
    onClick,
    disabled,
    className,
    children,
}: {
    label: string;
    onClick: () => void;
    disabled?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            disabled={disabled}
            onClick={onClick}
            className={cn(BAR_BUTTON, className)}
        >
            {children}
        </button>
    );
}

/** One photo at the largest size that fits, shimmering until it is there. */
function Picture({
    photo,
    known,
    room,
    zoomed,
    motion,
}: {
    photo: Photo;
    known: Size | null;
    room: Size;
    zoomed: boolean;
    motion?: string;
}) {
    const [size, setSize] = useState(known);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const box = fitted(size ?? { width: 400, height: 300 }, room);

    if (failed) {
        return (
            <div
                className={cn(
                    'flex flex-col items-center gap-3 text-center',
                    motion,
                )}
            >
                <ImageOff className="size-9 text-white/60" />
                <p className="text-sm text-white/80">
                    Foto tidak dapat dimuat.
                </p>
                <button
                    type="button"
                    onClick={() => {
                        setFailed(false);
                        setAttempt((count) => count + 1);
                    }}
                    className="h-11 rounded-md border border-white/40 px-4 text-sm font-medium hover:bg-white/15"
                >
                    Coba lagi
                </button>
            </div>
        );
    }

    return (
        <div className={cn('shrink-0', motion)} style={box}>
            <div
                data-picture
                className={cn(
                    'relative size-full will-change-transform',
                    zoomed ? 'cursor-grab' : 'cursor-zoom-in',
                )}
            >
                {!size && (
                    <div className="shimmer absolute inset-0 rounded-md bg-white/10" />
                )}
                <img
                    key={attempt}
                    src={photo.url}
                    alt={photo.title}
                    draggable={false}
                    onLoad={({ currentTarget }) =>
                        setSize({
                            width: currentTarget.naturalWidth,
                            height: currentTarget.naturalHeight,
                        })
                    }
                    onError={() => setFailed(true)}
                    className={cn(
                        'size-full transition-opacity duration-200',
                        // White behind drawings with a clear background.
                        size ? 'bg-white' : 'opacity-0',
                    )}
                />
            </div>
        </div>
    );
}
