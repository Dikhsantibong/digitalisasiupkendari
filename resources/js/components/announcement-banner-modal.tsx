import { usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Info,
    Megaphone,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { jsonRequest } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import announcementRoutes from '@/routes/announcements';

export type AnnouncementTone = 'info' | 'warning' | 'danger' | 'success';
export type AnnouncementContentType = 'text' | 'image' | 'both';

export type AnnouncementBannerItem = {
    id: number;
    token: string;
    title: string;
    content_type: AnnouncementContentType;
    message: string | null;
    image_url: string | null;
    tone: AnnouncementTone;
    starts_at?: string | null;
    ends_at?: string | null;
};

export const ANNOUNCEMENT_TONES: Record<
    AnnouncementTone,
    {
        label: string;
        bar: string;
        iconBox: string;
        badge: string;
        Icon: typeof Info;
    }
> = {
    info: {
        label: 'Informasi',
        bar: 'bg-primary',
        iconBox:
            'border-sky-300 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300',
        badge: 'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-700 dark:bg-sky-950/50 dark:text-sky-300',
        Icon: Info,
    },
    warning: {
        label: 'Peringatan',
        bar: 'bg-amber-500',
        iconBox:
            'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
        badge: 'border-amber-400 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
        Icon: AlertTriangle,
    },
    danger: {
        label: 'Penting',
        bar: 'bg-destructive',
        iconBox:
            'border-rose-300 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-300',
        badge: 'border-rose-400 bg-rose-50 text-rose-800 dark:border-rose-700 dark:bg-rose-950/50 dark:text-rose-300',
        Icon: Megaphone,
    },
    success: {
        label: 'Info Layanan',
        bar: 'bg-emerald-600',
        iconBox:
            'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
        badge: 'border-emerald-400 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
        Icon: CheckCircle2,
    },
};

type CardProps = {
    banner: Pick<
        AnnouncementBannerItem,
        'title' | 'content_type' | 'message' | 'image_url' | 'tone'
    >;
    index?: number;
    total?: number;
    viewport?: 'auto' | 'mobile' | 'desktop';
    onPrev?: () => void;
    onNext?: () => void;
    onClose?: () => void;
    inDialog?: boolean;
};

/**
 * Shared announcement presentation used both in the post-login modal (automatically
 * responsive across Desktop & Handphone) and in Super Admin's desktop/phone preview.
 */
export function AnnouncementBannerCard({
    banner,
    index = 0,
    total = 1,
    viewport = 'auto',
    onPrev,
    onNext,
    onClose,
    inDialog = false,
}: CardProps) {
    const toneMeta = ANNOUNCEMENT_TONES[banner.tone] ?? ANNOUNCEMENT_TONES.info;
    const ToneIcon = toneMeta.Icon;
    const hasMultiple = total > 1;
    const isLast = index >= total - 1;
    const showImage =
        Boolean(banner.image_url) && banner.content_type !== 'text';
    const showMessage =
        Boolean(banner.message?.trim()) && banner.content_type !== 'image';

    const headerPadding =
        viewport === 'mobile'
            ? 'px-4 pt-3.5 pr-11 pb-3'
            : viewport === 'desktop'
              ? 'px-6 pt-4 pr-12 pb-3.5'
              : 'px-4 pt-3.5 pr-11 pb-3 sm:px-6 sm:pt-4 sm:pr-12 sm:pb-3.5';

    const bodyPadding =
        viewport === 'mobile'
            ? 'px-4 py-3.5'
            : viewport === 'desktop'
              ? 'px-6 py-5'
              : 'px-4 py-3.5 sm:px-6 sm:py-5';

    const footerPadding =
        viewport === 'mobile'
            ? 'px-4 py-3'
            : viewport === 'desktop'
              ? 'px-6 py-3.5'
              : 'px-4 py-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-6 sm:py-3.5';

    const imageHeightClass =
        banner.content_type === 'image'
            ? viewport === 'mobile'
                ? 'max-h-[52dvh]'
                : viewport === 'desktop'
                  ? 'max-h-[64vh]'
                  : 'max-h-[54dvh] sm:max-h-[64vh]'
            : viewport === 'mobile'
              ? 'max-h-[36dvh]'
              : viewport === 'desktop'
                ? 'max-h-[48vh]'
                : 'max-h-[38dvh] sm:max-h-[48vh]';

    const TitleTag = inDialog ? DialogTitle : 'h3';

    return (
        <div className="flex min-h-0 flex-1 flex-col bg-background">
            <div
                className={cn('h-1.5 w-full shrink-0', toneMeta.bar)}
                aria-hidden
            />

            <div
                className={cn(
                    'flex shrink-0 items-start gap-3 border-b border-border bg-card',
                    headerPadding,
                )}
            >
                <span
                    className={cn(
                        'mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md border',
                        toneMeta.iconBox,
                    )}
                >
                    <ToneIcon className="size-4.5" />
                </span>

                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Badge
                            variant="outline"
                            className={cn(
                                'text-[10.5px] font-semibold',
                                toneMeta.badge,
                            )}
                        >
                            {toneMeta.label}
                        </Badge>
                        {hasMultiple && (
                            <span className="rounded border border-border bg-muted px-1.5 py-0.5 text-[10.5px] font-medium text-muted-foreground">
                                {index + 1} / {total}
                            </span>
                        )}
                    </div>

                    <TitleTag
                        className={cn(
                            'font-semibold tracking-tight break-words text-foreground',
                            viewport === 'mobile'
                                ? 'text-[15px] leading-snug'
                                : viewport === 'desktop'
                                  ? 'text-lg leading-snug'
                                  : 'text-[15px] leading-snug sm:text-lg',
                        )}
                    >
                        {banner.title}
                    </TitleTag>

                    {inDialog && (
                        <DialogDescription className="sr-only">
                            Pemberitahuan sistem dari Super Admin.
                        </DialogDescription>
                    )}
                </div>
            </div>

            <div
                className={cn(
                    'min-h-0 flex-1 space-y-3.5 overflow-y-auto overscroll-contain',
                    bodyPadding,
                )}
            >
                {showImage && banner.image_url && (
                    <div className="flex items-center justify-center overflow-hidden rounded-lg border border-border bg-muted/30">
                        <img
                            src={banner.image_url}
                            alt={banner.title}
                            className={cn(
                                'block h-auto w-full object-contain',
                                imageHeightClass,
                            )}
                        />
                    </div>
                )}

                {showMessage && banner.message && (
                    <div
                        className={cn(
                            'leading-relaxed break-words whitespace-pre-line text-foreground',
                            viewport === 'mobile'
                                ? 'text-[13.5px]'
                                : viewport === 'desktop'
                                  ? 'text-sm'
                                  : 'text-[13.5px] sm:text-sm',
                        )}
                    >
                        {banner.message}
                    </div>
                )}
            </div>

            <div
                className={cn(
                    'flex shrink-0 border-t border-border bg-card',
                    viewport === 'mobile'
                        ? 'flex-col gap-2'
                        : viewport === 'desktop'
                          ? 'flex-row items-center justify-between gap-3'
                          : 'flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3',
                    footerPadding,
                )}
            >
                {hasMultiple ? (
                    <div
                        className={cn(
                            'flex items-center gap-2',
                            viewport === 'mobile'
                                ? 'w-full'
                                : viewport === 'desktop'
                                  ? 'w-auto'
                                  : 'w-full sm:w-auto',
                        )}
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={index <= 0}
                            onClick={onPrev}
                            className={cn(
                                'h-9 gap-1',
                                viewport === 'mobile'
                                    ? 'flex-1'
                                    : viewport === 'desktop'
                                      ? ''
                                      : 'flex-1 sm:flex-none',
                            )}
                        >
                            <ChevronLeft className="size-4" />
                            Sebelumnya
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={isLast}
                            onClick={onNext}
                            className={cn(
                                'h-9 gap-1',
                                viewport === 'mobile'
                                    ? 'flex-1'
                                    : viewport === 'desktop'
                                      ? ''
                                      : 'flex-1 sm:flex-none',
                            )}
                        >
                            Berikutnya
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>
                ) : (
                    <span className="hidden text-xs text-muted-foreground sm:inline">
                        Pemberitahuan resmi KIT-SIPP
                    </span>
                )}

                <Button
                    type="button"
                    onClick={
                        hasMultiple && !isLast && onNext ? onNext : onClose
                    }
                    className={cn(
                        viewport === 'mobile'
                            ? 'h-10 w-full'
                            : viewport === 'desktop'
                              ? 'h-9 w-auto px-5'
                              : 'h-10 w-full sm:h-9 sm:w-auto sm:px-5',
                    )}
                >
                    {hasMultiple && !isLast ? 'Lanjut' : 'Saya Mengerti'}
                </Button>
            </div>
        </div>
    );
}

/**
 * Post-login announcement modal displayed across desktop, mobile shell, and Portal Pemantauan.
 */
export function AnnouncementBannerModal() {
    const { component, props } = usePage();
    const announcements = (
        Array.isArray(props.announcements) ? props.announcements : []
    ) as AnnouncementBannerItem[];

    const [dismissedTokens, setDismissedTokens] = useState<string[]>([]);
    const [activeIndex, setActiveIndex] = useState(0);

    const visible = announcements.filter(
        (item) => !dismissedTokens.includes(item.token),
    );

    const isManagingPage = component === 'admin/announcements/index';
    const open = !isManagingPage && visible.length > 0;

    if (!open) {
        return null;
    }

    const safeIndex = Math.min(activeIndex, Math.max(0, visible.length - 1));
    const current = visible[safeIndex];
    const hasVisualMedia =
        Boolean(current.image_url) && current.content_type !== 'text';

    const dismissAll = () => {
        const tokens = visible.map((item) => item.token);

        if (tokens.length === 0) {
            return;
        }

        setDismissedTokens((prev) => Array.from(new Set([...prev, ...tokens])));
        setActiveIndex(0);
        void jsonRequest('POST', announcementRoutes.dismiss().url, {
            tokens,
        }).catch(() => undefined);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen) {
                    dismissAll();
                }
            }}
        >
            <DialogContent
                className={cn(
                    'flex max-h-[88dvh] w-[calc(100vw-1.5rem)] max-w-[440px] flex-col gap-0 overflow-hidden rounded-xl p-0 sm:max-h-[90vh] sm:w-full',
                    hasVisualMedia ? 'sm:max-w-2xl' : 'sm:max-w-lg',
                )}
            >
                <AnnouncementBannerCard
                    banner={current}
                    index={safeIndex}
                    total={visible.length}
                    viewport="auto"
                    inDialog
                    onPrev={() => setActiveIndex((i) => Math.max(0, i - 1))}
                    onNext={() =>
                        setActiveIndex((i) =>
                            Math.min(visible.length - 1, i + 1),
                        )
                    }
                    onClose={dismissAll}
                />
            </DialogContent>
        </Dialog>
    );
}
