import { BellRing } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { SettingText } from '@/lib/notification-settings';
import type { NotificationCode } from '@/lib/notification-text';
import { previewText, unknownCodes } from '@/lib/notification-text';
import { jsonRequest } from '@/lib/notifications';
import { cn } from '@/lib/utils';
import customNotifications from '@/routes/admin/custom-notifications';

/** What is wrong with a text, before the server says so. */
export function textProblem(
    text: string,
    limit: number,
    codes: NotificationCode[],
): string | null {
    if (text.trim() === '') {
        return 'Harus diisi.';
    }

    if (text.length > limit) {
        return `Paling banyak ${limit} huruf, sekarang ${text.length}.`;
    }

    const unknown = unknownCodes(text, codes);

    return unknown.length > 0
        ? `Kode ${unknown.map((code) => `{${code}}`).join(', ')} tidak dikenal di teks ini.`
        : null;
}

/**
 * Judul and isi of one notification, with the data that can be put into them, a
 * preview with examples, and "Kirim contoh ke saya".
 */
export function NotificationTextEditor({
    value,
    codes,
    limits,
    errors = {},
    onChange,
    reminder,
    url,
    untouched = false,
}: {
    /** body null: this text has a title only. */
    value: SettingText;
    codes: NotificationCode[];
    limits: { title: number; body: number };
    errors?: { title?: string; body?: string };
    onChange: (value: SettingText) => void;
    /** The built-in notification it belongs to; none for an own one. */
    reminder?: string;
    url?: string;
    /** Nobody tried to save yet: an empty field is not marked red. */
    untouched?: boolean;
}) {
    const title = useRef<HTMLInputElement>(null);
    const body = useRef<HTMLTextAreaElement>(null);
    const last = useRef<'title' | 'body'>(
        value.body === null ? 'title' : 'body',
    );
    const [sending, setSending] = useState(false);

    const empty = !value.title.trim() || value.body?.trim() === '';
    const shown = (text: string | null, problem: string | null) =>
        untouched && !text?.trim() ? null : problem;
    const titleProblem = textProblem(value.title, limits.title, codes);
    const bodyProblem =
        value.body === null
            ? null
            : textProblem(value.body, limits.body, codes);

    /** Where the cursor was, in the field typed in last. */
    const insert = (code: string) => {
        const part = value.body === null ? 'title' : last.current;
        const field = part === 'title' ? title.current : body.current;
        const text = value[part] ?? '';
        const from = field?.selectionStart ?? text.length;
        const to = field?.selectionEnd ?? from;
        const typed = `{${code}}`;

        onChange({
            ...value,
            [part]: text.slice(0, from) + typed + text.slice(to),
        });
        window.requestAnimationFrame(() => {
            field?.focus();
            field?.setSelectionRange(from + typed.length, from + typed.length);
        });
    };

    const sendSample = async () => {
        setSending(true);

        try {
            const { phone } = await jsonRequest<{ phone: boolean }>(
                'POST',
                customNotifications.sample().url,
                { title: value.title, body: value.body, reminder, url },
            );
            toast.success(
                phone
                    ? 'Contoh terkirim ke lonceng dan HP Anda.'
                    : 'Contoh terkirim ke lonceng Anda. Untuk HP, nyalakan dulu notifikasi di halaman Notifikasi.',
            );
        } catch {
            toast.error(
                'Contoh gagal dikirim. Periksa teksnya lalu coba lagi.',
            );
        } finally {
            setSending(false);
        }
    };

    return (
        <div className="grid gap-3">
            <label className="grid gap-1">
                <span className="text-xs font-medium">Judul</span>
                <Input
                    ref={title}
                    value={value.title}
                    onFocus={() => {
                        last.current = 'title';
                    }}
                    onChange={(e) =>
                        onChange({ ...value, title: e.target.value })
                    }
                    aria-invalid={
                        shown(value.title, titleProblem) !== null || undefined
                    }
                />
                <Problem
                    text={shown(value.title, titleProblem) ?? errors.title}
                />
            </label>
            {value.body !== null && (
                <label className="grid gap-1">
                    <span className="text-xs font-medium">Isi pesan</span>
                    <Textarea
                        ref={body}
                        rows={4}
                        value={value.body}
                        onFocus={() => {
                            last.current = 'body';
                        }}
                        onChange={(e) =>
                            onChange({ ...value, body: e.target.value })
                        }
                        aria-invalid={
                            shown(value.body, bodyProblem) !== null || undefined
                        }
                    />
                    <Problem
                        text={shown(value.body, bodyProblem) ?? errors.body}
                    />
                </label>
            )}
            <div>
                <p className="text-xs text-muted-foreground">
                    Sisipkan data, terisi sendiri saat dikirim:
                </p>
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                    {codes.map((code) => (
                        <button
                            key={code.code}
                            type="button"
                            onClick={() => insert(code.code)}
                            title={`{${code.code}} — contoh: ${code.example}`}
                            className="min-h-8 cursor-pointer rounded border border-border bg-secondary px-2 text-xs text-foreground hover:border-primary md:min-h-6"
                        >
                            {code.label}
                        </button>
                    ))}
                </div>
                {`${value.title}${value.body ?? ''}`.includes('[') && (
                    <p className="mt-1.5 text-xs text-muted-foreground">
                        Bagian di dalam [kurung siku] tidak ikut bila datanya
                        kosong.
                    </p>
                )}
            </div>
            <div className="rounded-md border border-border bg-muted/40 px-3 py-2.5">
                <div className="flex items-center justify-between gap-2">
                    <p className="text-xs text-muted-foreground">
                        Contoh hasilnya
                    </p>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="-mr-1.5 h-8 px-1.5 text-xs md:h-6"
                        disabled={
                            sending ||
                            titleProblem !== null ||
                            bodyProblem !== null
                        }
                        onClick={sendSample}
                    >
                        <BellRing className="size-3.5" />
                        {sending ? 'Mengirim…' : 'Kirim contoh ke saya'}
                    </Button>
                </div>
                {empty && (
                    <p className="mt-0.5 text-[13px] text-muted-foreground">
                        Tulis judul dan isinya untuk melihat hasilnya.
                    </p>
                )}
                <p className="mt-0.5 text-[13px] leading-snug font-semibold break-words">
                    {previewText(value.title, codes)}
                </p>
                {value.body !== null && (
                    <p className="mt-0.5 text-[13px] leading-snug break-words whitespace-pre-line">
                        {previewText(value.body, codes)}
                    </p>
                )}
            </div>
        </div>
    );
}

export function Problem({
    text,
    className,
}: {
    text?: string | null;
    className?: string;
}) {
    return text ? (
        <span className={cn('text-xs text-destructive', className)}>
            {text}
        </span>
    ) : null;
}
