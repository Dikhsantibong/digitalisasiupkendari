import { useState } from 'react';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

/*
 * Phone form fields of the Laporan Kegiatan pages (Pemeliharaan and PdM).
 */

/** Longest result shown as a chip on the phone card; a sentence gets its own line. */
export const SHORT_HASIL = 20;

/** The chip for a result written in the user's own words. */
const HASIL_OTHER = 'Lainnya';

/** The result line of a card, for a result too long for a chip. */
export function HasilLine({ hasil }: { hasil: string }) {
    return (
        <p className="line-clamp-2 text-[12px] break-words text-foreground">
            <span className="text-muted-foreground">Hasil: </span>
            {hasil}
        </p>
    );
}

/** Tap-to-pick options (phone): a value not in the list stays visible as its own selected chip. */
export function ChoiceChips({
    options,
    value,
    onChange,
    disabled,
}: {
    options: string[];
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
}) {
    const current = value.trim();
    const all =
        current !== '' && !options.includes(current)
            ? [current, ...options]
            : options;

    return (
        <div className="flex flex-wrap gap-1.5">
            {all.map((option) => {
                const active = option === current;

                return (
                    <button
                        key={option}
                        type="button"
                        aria-pressed={active}
                        disabled={disabled}
                        onClick={() => onChange(active ? '' : option)}
                        className={cn(
                            'min-h-9 rounded-full border px-3 text-[13px] font-medium transition disabled:opacity-60',
                            active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-foreground active:bg-muted',
                        )}
                    >
                        {option}
                    </button>
                );
            })}
        </div>
    );
}

/**
 * A text field (phone) as tall as its lines: these columns may hold a line per
 * material, and a one-line input would glue the lines together once edited.
 */
export function LinesInput({
    value,
    onChange,
    disabled,
    placeholder,
}: {
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    placeholder?: string;
}) {
    return (
        <Textarea
            value={value}
            onChange={(e) => onChange(e.target.value)}
            disabled={disabled}
            rows={value.split('\n').length}
            placeholder={placeholder}
            className="[field-sizing:content] min-h-11 resize-none py-[11px] text-sm leading-5"
        />
    );
}

/**
 * Hasil pekerjaan (phone): the usual results as chips; anything else, like the
 * sentences moved from the Log Kegiatan, is edited as text under Lainnya.
 */
export function HasilField({
    options,
    value,
    onChange,
    disabled,
    maxLength,
}: {
    /** The usual results; Lainnya is added here. */
    options: string[];
    value: string;
    onChange: (value: string) => void;
    disabled?: boolean;
    maxLength: number;
}) {
    const [other, setOther] = useState(
        value.trim() !== '' && !options.includes(value.trim()),
    );
    // Kept while another chip is tried, so a stray tap never loses the text.
    const [text, setText] = useState(other ? value : '');

    return (
        <>
            <ChoiceChips
                options={[...options, HASIL_OTHER]}
                value={other ? HASIL_OTHER : value}
                onChange={(next) => {
                    // '' = the active chip was tapped again.
                    if (other && next === '' && value.trim() !== '') {
                        return;
                    }

                    const toOther = next === HASIL_OTHER;
                    setOther(toOther);
                    onChange(toOther ? text : next);
                }}
                disabled={disabled}
            />
            {other && (
                <Textarea
                    value={value}
                    onChange={(e) => {
                        setText(e.target.value);
                        onChange(e.target.value);
                    }}
                    disabled={disabled}
                    rows={3}
                    maxLength={maxLength}
                    placeholder="Tulis hasil pekerjaan"
                    aria-label="Hasil pekerjaan lainnya"
                    className="text-sm font-normal text-foreground"
                />
            )}
        </>
    );
}
