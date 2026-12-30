import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    ImagePlus,
    RotateCcw,
    Send,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Tone } from '@/types';

export type FeedbackChatMessage = {
    id: number;
    user_id: number | null;
    sender_name: string;
    is_admin: boolean;
    message: string;
    attachment_url: string | null;
    created_at: string | null;
};

export type FeedbackChatThreadData = {
    id: number;
    category: string;
    category_label: string;
    subject: string;
    message: string;
    attachment_url: string | null;
    status: 'open' | 'closed';
    sender_name: string;
    role_label: string | null;
    unit_name: string | null;
    closed_by_name: string | null;
    closed_at: string | null;
    created_at: string | null;
    messages: FeedbackChatMessage[];
};

const categoryTone = (category: string): Tone => {
    switch (category) {
        case 'kendala':
            return 'danger';
        case 'saran':
            return 'info';
        default:
            return 'neutral';
    }
};

export function FeedbackChatView({
    thread,
    viewerRole,
    replyActionUrl,
    canReply,
    compact = false,
    errors,
    onCloseThread,
    onReopenThread,
    togglingStatus = false,
}: {
    thread: FeedbackChatThreadData;
    viewerRole: 'user' | 'admin';
    replyActionUrl: string;
    canReply: boolean;
    compact?: boolean;
    errors?: Record<string, string>;
    onCloseThread?: () => void;
    onReopenThread?: () => void;
    togglingStatus?: boolean;
}) {
    const [text, setText] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [sending, setSending] = useState(false);

    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const endRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        return () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        };
    }, [preview]);

    // Scroll to the latest message when opening or receiving a new reply.
    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [thread.id, thread.messages.length]);

    const handleFileChange = (nextFile: File | null) => {
        if (preview) {
            URL.revokeObjectURL(preview);
        }

        setFile(nextFile);
        setPreview(nextFile ? URL.createObjectURL(nextFile) : null);
    };

    const clearComposer = () => {
        setText('');
        handleFileChange(null);

        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const hasContent = text.trim() !== '' || file !== null;

    const sendReply = (closeAfter = false) => {
        if (!canReply || !hasContent || sending) {
            return;
        }

        setSending(true);

        const payload: {
            message: string;
            attachment: File | null;
            close?: boolean;
        } = {
            message: text.trim(),
            attachment: file,
        };

        if (viewerRole === 'admin' && closeAfter) {
            payload.close = true;
        }

        router.post(replyActionUrl, payload, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => clearComposer(),
            onFinish: () => setSending(false),
        });
    };

    const handleSubmit = (event: FormEvent) => {
        event.preventDefault();
        sendReply(false);
    };

    const handleKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (!compact && event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendReply(false);
        }
    };

    const renderBubble = ({
        key,
        isMine,
        senderName,
        isAdminSender,
        message,
        attachmentUrl,
        createdAt,
        photoTitle,
    }: {
        key: string;
        isMine: boolean;
        senderName: string;
        isAdminSender: boolean;
        message: string;
        attachmentUrl: string | null;
        createdAt: string | null;
        photoTitle: string;
    }) => (
        <div
            key={key}
            className={cn(
                'flex w-full flex-col',
                isMine ? 'items-end' : 'items-start',
            )}
        >
            <div className="mb-1 flex flex-wrap items-center gap-1.5 px-1 text-[11px] text-muted-foreground">
                <span className="font-medium text-foreground/80">
                    {isMine ? 'Anda' : senderName}
                </span>
                {isAdminSender && (
                    <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-semibold text-primary">
                        Pengelola
                    </span>
                )}
                {createdAt && (
                    <span className="tabular-nums">
                        {formatDateTime(createdAt)}
                    </span>
                )}
            </div>

            <div
                className={cn(
                    'max-w-[85%] rounded-2xl px-3.5 py-2 text-[13px] leading-relaxed sm:max-w-[78%]',
                    isMine
                        ? 'rounded-br-sm bg-primary text-primary-foreground shadow-xs'
                        : 'rounded-bl-sm border border-border bg-secondary/80 text-foreground',
                )}
            >
                {attachmentUrl && (
                    <button
                        type="button"
                        data-photo={attachmentUrl}
                        data-photo-title={photoTitle}
                        className={cn(
                            'block overflow-hidden rounded-lg border',
                            isMine
                                ? 'border-primary-foreground/20'
                                : 'border-border bg-card',
                            message ? 'mb-2' : '',
                        )}
                    >
                        <img
                            src={attachmentUrl}
                            alt={photoTitle}
                            className="max-h-48 w-auto max-w-[240px] object-cover"
                        />
                    </button>
                )}
                {message && (
                    <p className="break-words whitespace-pre-wrap">{message}</p>
                )}
            </div>
        </div>
    );

    const senderSubtitle = [thread.role_label, thread.unit_name]
        .filter(Boolean)
        .join(' · ');

    return (
        <div className="flex min-h-0 flex-1 flex-col overflow-hidden bg-background">
            {/* Compact metadata strip */}
            <div className="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-border bg-muted/35 px-4 py-2">
                <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                    <StatusBadge
                        tone={thread.status === 'open' ? 'warning' : 'success'}
                    >
                        {thread.status === 'open' ? 'Open' : 'Closed'}
                    </StatusBadge>
                    <StatusBadge tone={categoryTone(thread.category)}>
                        {thread.category_label}
                    </StatusBadge>
                    {viewerRole === 'admin' && (
                        <span className="truncate text-xs text-muted-foreground">
                            {thread.sender_name}
                            {senderSubtitle ? ` · ${senderSubtitle}` : ''}
                        </span>
                    )}
                    {viewerRole === 'user' && thread.created_at && (
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {formatDateTime(thread.created_at)}
                        </span>
                    )}
                </div>

                {viewerRole === 'admin' && (
                    <div className="flex shrink-0 items-center gap-1.5">
                        {thread.status === 'open' && onCloseThread && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="h-7 gap-1 border-emerald-300 px-2.5 text-xs text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-400 dark:hover:bg-emerald-500/10"
                                onClick={onCloseThread}
                                disabled={togglingStatus || sending}
                            >
                                <CheckCircle2 className="size-3.5" />
                                Tutup
                            </Button>
                        )}
                        {thread.status === 'closed' && onReopenThread && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="h-7 gap-1 px-2.5 text-xs"
                                onClick={onReopenThread}
                                disabled={togglingStatus || sending}
                            >
                                <RotateCcw className="size-3.5" />
                                Buka Kembali
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {/* Scrollable chat transcript */}
            <div className="flex-1 space-y-3 overflow-y-auto overscroll-contain bg-muted/20 px-4 py-4">
                {renderBubble({
                    key: `opening-${thread.id}`,
                    isMine: viewerRole === 'user',
                    senderName: thread.sender_name,
                    isAdminSender: false,
                    message: thread.message,
                    attachmentUrl: thread.attachment_url,
                    createdAt: thread.created_at,
                    photoTitle: thread.subject,
                })}

                {thread.messages.map((msg) =>
                    renderBubble({
                        key: `msg-${msg.id}`,
                        isMine:
                            viewerRole === 'admin'
                                ? msg.is_admin
                                : !msg.is_admin,
                        senderName: msg.sender_name,
                        isAdminSender: msg.is_admin,
                        message: msg.message,
                        attachmentUrl: msg.attachment_url,
                        createdAt: msg.created_at,
                        photoTitle: `${thread.subject} — ${msg.sender_name}`,
                    }),
                )}

                {thread.messages.length === 0 &&
                    viewerRole === 'user' &&
                    thread.status === 'open' && (
                        <div className="flex justify-center pt-1">
                            <span className="rounded-full border border-border bg-background px-3 py-1 text-[11px] text-muted-foreground">
                                Menunggu balasan dari pengelola aplikasi…
                            </span>
                        </div>
                    )}

                {thread.status === 'closed' && (
                    <div className="flex justify-center pt-1">
                        <span className="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-center text-[11px] text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                            Feedback ditutup
                            {thread.closed_at
                                ? ` pada ${formatDateTime(thread.closed_at)}`
                                : ''}
                            {thread.closed_by_name
                                ? ` oleh ${thread.closed_by_name}`
                                : ''}
                            .
                        </span>
                    </div>
                )}

                <div ref={endRef} />
            </div>

            {/* Sticky bottom composer */}
            {canReply ? (
                <form
                    onSubmit={handleSubmit}
                    className={cn(
                        'shrink-0 border-t border-border bg-background/95 p-3 backdrop-blur',
                        compact
                            ? 'pb-[max(0.75rem,env(safe-area-inset-bottom))]'
                            : '',
                    )}
                >
                    {preview && (
                        <div className="mb-2 flex items-center gap-2 rounded-lg border border-border bg-secondary/40 p-1.5 pr-2">
                            <img
                                data-photo
                                src={preview}
                                alt="Pratinjau lampiran balasan"
                                className="size-11 rounded object-cover"
                            />
                            <div className="min-w-0 flex-1 text-xs">
                                <p className="truncate font-medium text-foreground">
                                    {file?.name}
                                </p>
                                <p className="text-muted-foreground">
                                    {file
                                        ? `${Math.max(1, Math.round(file.size / 1024))} KB`
                                        : ''}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => handleFileChange(null)}
                                className="rounded-full p-1 text-muted-foreground hover:bg-secondary hover:text-foreground"
                                aria-label="Hapus lampiran"
                            >
                                <X className="size-4" />
                            </button>
                        </div>
                    )}

                    {(errors?.message || errors?.attachment) && (
                        <p className="mb-1.5 text-xs text-destructive">
                            {errors.message ?? errors.attachment}
                        </p>
                    )}

                    <div className="flex items-end gap-2">
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="hidden"
                            onChange={(event) =>
                                handleFileChange(
                                    event.target.files?.[0] ?? null,
                                )
                            }
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            className="size-9 shrink-0"
                            onClick={() => fileInputRef.current?.click()}
                            disabled={sending}
                            title="Lampirkan foto (maks. 4 MB)"
                            aria-label="Lampirkan foto"
                        >
                            <ImagePlus className="size-4" />
                        </Button>

                        <Textarea
                            value={text}
                            onChange={(event) => setText(event.target.value)}
                            onKeyDown={handleKeyDown}
                            placeholder={
                                viewerRole === 'admin'
                                    ? 'Tulis balasan untuk pengguna…'
                                    : 'Tulis balasan untuk pengelola…'
                            }
                            rows={1}
                            maxLength={3000}
                            disabled={sending}
                            className="max-h-28 min-h-9 flex-1 resize-none py-2 text-[13px]"
                        />

                        {viewerRole === 'admin' &&
                            thread.status === 'open' &&
                            hasContent && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => sendReply(true)}
                                    disabled={sending}
                                    className="h-9 shrink-0 gap-1 bg-emerald-600 px-2.5 text-white hover:bg-emerald-700"
                                    title="Kirim balasan dan tutup feedback"
                                >
                                    <CheckCircle2 className="size-4" />
                                    <span className="hidden sm:inline">
                                        Kirim &amp; Close
                                    </span>
                                </Button>
                            )}

                        <Button
                            type="submit"
                            size="sm"
                            disabled={!hasContent || sending}
                            className="h-9 shrink-0 gap-1.5 px-3"
                            aria-label="Kirim balasan"
                        >
                            <Send className="size-3.5" />
                            <span className={compact ? 'sr-only' : ''}>
                                {sending ? 'Mengirim…' : 'Kirim'}
                            </span>
                        </Button>
                    </div>

                    {!compact && (
                        <p className="mt-1 px-11 text-[10.5px] text-muted-foreground">
                            Tekan Enter untuk kirim, Shift + Enter untuk baris
                            baru. Lampiran JPG/PNG/WEBP maks. 4 MB.
                        </p>
                    )}
                </form>
            ) : (
                <div
                    className={cn(
                        'flex shrink-0 items-center justify-between gap-3 border-t border-border bg-muted/40 px-4 py-3 text-xs text-muted-foreground',
                        compact
                            ? 'pb-[max(0.75rem,env(safe-area-inset-bottom))]'
                            : '',
                    )}
                >
                    <span>
                        {viewerRole === 'admin'
                            ? 'Percakapan ditutup. Buka kembali untuk melanjutkan balasan.'
                            : 'Percakapan ditutup. Kirim feedback baru jika ada kendala lain.'}
                    </span>
                    {viewerRole === 'admin' && onReopenThread && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={onReopenThread}
                            disabled={togglingStatus}
                            className="h-8 shrink-0 gap-1"
                        >
                            <RotateCcw className="size-3.5" />
                            Buka Kembali
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
