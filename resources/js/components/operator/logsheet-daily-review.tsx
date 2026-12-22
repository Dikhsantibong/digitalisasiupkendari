import { router } from '@inertiajs/react';
import { BadgeCheck, Clock3 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type LogsheetSigner = {
    key: 'manager_ul' | 'tl' | 'koordinator';
    caption: string;
    position: string;
    name: string | null;
    approved: boolean;
    always_visible: boolean;
    mode: string | null;
    qr: string | null;
    image: string | null;
    verify_url: string | null;
    signed_at: string | null;
    signed_at_label: string | null;
};

export type LogsheetDailyReviewStatus = {
    applies: boolean;
    koordinator: { name: string; at: string } | null;
    tl: { name: string; at: string } | null;
    can_review: boolean;
    stage: 'koordinator' | 'tl' | null;
    /** "TL Ophar" on a unit led by a TL Ophar (PLTD Langara), user 2026-12-22. */
    tl_label?: string;
    review_url: string;
    signers?: LogsheetSigner[];
};

function Mark({
    label,
    mark,
}: {
    label: string;
    mark: { name: string; at: string } | null;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-md border px-2 py-1 text-[12px]',
                mark
                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200'
                    : 'border-border bg-muted/40 text-muted-foreground',
            )}
        >
            {mark ? (
                <BadgeCheck className="size-3.5 shrink-0" />
            ) : (
                <Clock3 className="size-3.5 shrink-0" />
            )}
            <span>
                <b>{label}</b>
                {mark ? ` — ${mark.name} · ${mark.at}` : ' — belum direview'}
            </span>
        </span>
    );
}

/**
 * Daily Logsheet Operator review (user, 2026-12-11): the marks of the
 * Koordinator Operasi and the TL Operasi for the unit-day on the sheet, and the
 * "Tandai Sudah Direview" button for the reviewer whose turn it is.
 */
export function LogsheetDailyReview({
    review,
    unitId,
    logDate,
}: {
    review: LogsheetDailyReviewStatus | null | undefined;
    unitId: number;
    logDate: string;
}) {
    const [busy, setBusy] = useState(false);

    if (!review || !review.applies) {
        return null;
    }

    const tlLabel = review.tl_label ?? 'TL Operasi';
    const stageLabel =
        review.stage === 'koordinator' ? 'Koordinator Operasi' : tlLabel;

    const submit = () => {
        setBusy(true);
        router.post(
            review.review_url,
            { unit_id: unitId, log_date: logDate },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <div className="flex flex-col gap-2 rounded-md border border-border bg-card px-3 py-2 sm:flex-row sm:items-center">
            <div className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                <span className="mr-1 text-[12px] font-semibold text-foreground">
                    Review harian:
                </span>
                <Mark label="Koordinator Operasi" mark={review.koordinator} />
                <Mark label={tlLabel} mark={review.tl} />
            </div>
            {review.can_review && review.stage && (
                <Button
                    size="sm"
                    onClick={submit}
                    disabled={busy}
                    className="h-8 gap-1.5 text-xs"
                >
                    <BadgeCheck className="size-3.5" />
                    {busy
                        ? 'Menyimpan…'
                        : `Tandai Sudah Direview (${stageLabel})`}
                </Button>
            )}
        </div>
    );
}

/**
 * 3-column digital signature block for Logsheet Operator (Left → Center → Right):
 * Manager UL (always visible with QR barcode) · TL Operasi · Koordinator Operasi.
 */
export function LogsheetSignatureBlock({
    signers,
}: {
    signers?: LogsheetSigner[] | null;
}) {
    if (!signers || signers.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-1 gap-4 rounded-md border border-border bg-card px-4 py-4 sm:grid-cols-3">
            {signers.map((signer) => {
                const displayName = signer.name
                    ? signer.name.toUpperCase()
                    : '(...................................)';

                return (
                    <div
                        key={signer.key}
                        className="flex flex-col items-center justify-between gap-2 text-center text-xs"
                    >
                        <div className="space-y-0.5">
                            <div className="font-bold tracking-wide text-foreground uppercase">
                                {signer.caption}
                            </div>
                            <div className="font-semibold text-muted-foreground">
                                {signer.position}
                            </div>
                        </div>

                        <div className="flex h-20 items-center justify-center">
                            {signer.mode === 'text' && signer.signed_at ? (
                                <span className="text-[11px] leading-tight text-blue-700 italic dark:text-blue-300">
                                    Ditandatangani secara elektronik
                                    <br />
                                    {signer.signed_at_label ?? ''}
                                </span>
                            ) : signer.mode === 'image' && signer.image ? (
                                <img
                                    src={signer.image}
                                    alt={`Tanda tangan ${signer.position}`}
                                    className="max-h-16 max-w-36 object-contain"
                                />
                            ) : signer.qr ? (
                                signer.verify_url ? (
                                    <a
                                        href={signer.verify_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        title={`Verifikasi tanda tangan ${signer.position}`}
                                        className="inline-block rounded border border-border/60 bg-white p-1 transition hover:ring-2 hover:ring-primary/40"
                                    >
                                        <img
                                            src={signer.qr}
                                            alt={`QR Verifikasi ${signer.position}`}
                                            className="size-16"
                                        />
                                    </a>
                                ) : (
                                    <div className="inline-block rounded border border-border/60 bg-white p-1">
                                        <img
                                            src={signer.qr}
                                            alt={`QR Verifikasi ${signer.position}`}
                                            className="size-16"
                                        />
                                    </div>
                                )
                            ) : signer.image ? (
                                <img
                                    src={signer.image}
                                    alt={`Tanda tangan ${signer.position}`}
                                    className="max-h-16 max-w-36 object-contain"
                                />
                            ) : (
                                <div className="flex h-16 w-28 items-center justify-center rounded border border-dashed border-border bg-muted/30 px-2 text-[11px] text-muted-foreground">
                                    Menunggu persetujuan
                                </div>
                            )}
                        </div>

                        <div className="space-y-0.5">
                            <div className="font-bold text-foreground underline">
                                {displayName}
                            </div>
                            {signer.approved && signer.signed_at_label && (
                                <div className="text-[10.5px] text-muted-foreground">
                                    Disetujui · {signer.signed_at_label}
                                </div>
                            )}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}
