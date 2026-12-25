import { closeScreen, openScreen } from '@/lib/screen-history';

/**
 * Questions of the app in its own dialog instead of the browser's
 * `window.confirm` / `prompt` (user, 2026-12-26). Any code can ask, no state or
 * dialog in the page needed:
 *
 *     if (dirty && !(await confirmDiscard())) {
 *         return;
 *     }
 *
 * The dialog itself is components/confirm-dialog.tsx, mounted once in app.tsx.
 */
export type ConfirmOptions = {
    /** The question, short: "Hapus jadwal Laporan Pagi?" */
    title: string;
    /** What happens then. */
    description?: string;
    /** A verb: "Hapus", "Kirim". */
    confirmLabel?: string;
    cancelLabel?: string;
    /** Something is lost: red button, and Enter does not confirm by accident. */
    destructive?: boolean;
    /** The action opens a new tab: browsers allow that only within the tap itself. */
    opensTab?: boolean;
};

export type PromptOptions = ConfirmOptions & {
    label: string;
    value?: string;
    placeholder?: string;
    /** Only shown to be copied. */
    readOnly?: boolean;
};

export type Question = ConfirmOptions & {
    id: number;
    field?: Pick<PromptOptions, 'label' | 'value' | 'placeholder' | 'readOnly'>;
};

type Asking = { open: boolean; question: Question | null };

const IDLE: Asking = { open: false, question: null };

/** Longest wait for the history before the answer is given anyway. */
const HISTORY_WAIT_MS = 400;

let current = IDLE;
let resolveAnswer: ((answer: string | null) => void) | null = null;
let askedFrom: Element | null = null;
let count = 0;
const listeners = new Set<() => void>();

function set(next: Asking) {
    current = next;
    listeners.forEach((listener) => listener());
}

export function subscribeQuestion(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export const askedQuestion = (): Asking => current;
export const noQuestion = (): Asking => IDLE;

/** Where the focus goes back to. */
export const askedFromElement = (): Element | null => askedFrom;

/** As the browser's own dialog: the phone's back button is "Batal". */
const onPhone = (): boolean =>
    window.matchMedia('(max-width: 767px), (pointer: coarse)').matches;

/** The text of the field (or ''), null for "Batal". */
export function answerQuestion(answer: string | null) {
    const resolve = resolveAnswer;

    if (!resolve) {
        return;
    }

    resolveAnswer = null;
    // The question stays while the dialog fades out.
    set({ ...current, open: false });

    const back = closeScreen();

    if (current.question?.opensTab) {
        resolve(answer);

        return;
    }

    // The page may go on to another address: first its own history entry is back.
    void Promise.race([
        back,
        new Promise((done) => window.setTimeout(done, HISTORY_WAIT_MS)),
    ]).then(() => resolve(answer));
}

function ask(question: Omit<Question, 'id'>): Promise<string | null> {
    // One question at a time: an unanswered one counts as "Batal".
    resolveAnswer?.(null);
    askedFrom = document.activeElement;

    if (!current.open && onPhone()) {
        openScreen(() => answerQuestion(null));
    }

    return new Promise((resolve) => {
        resolveAnswer = resolve;
        set({ open: true, question: { ...question, id: ++count } });
    });
}

/** True when the user agrees. */
export const confirmAction = async (
    options: ConfirmOptions,
): Promise<boolean> => (await ask(options)) !== null;

/** Before leaving a form or changing its period with unsaved changes. */
export const confirmDiscard = (
    description = 'Perubahan yang belum disimpan akan hilang.',
): Promise<boolean> =>
    confirmAction({
        title: 'Lanjutkan tanpa menyimpan?',
        description,
        confirmLabel: 'Lanjutkan',
        destructive: true,
    });

/** The same on a form that keeps its unsaved changes as a draft. */
export const confirmLeaveDraft = (): Promise<boolean> =>
    confirmAction({
        title: 'Lanjutkan tanpa menyimpan?',
        description:
            'Perubahan yang belum disimpan tetap tersimpan sebagai draft di perangkat ini.',
        confirmLabel: 'Lanjutkan',
    });

/** Before throwing away the changes on the screen and staying on the page. */
export const confirmReset = (): Promise<boolean> =>
    confirmAction({
        title: 'Kembalikan ke data tersimpan?',
        description: 'Seluruh perubahan yang belum disimpan akan hilang.',
        confirmLabel: 'Kembalikan',
        destructive: true,
    });

export const confirmDelete = (
    title: string,
    description?: string,
    confirmLabel = 'Hapus',
): Promise<boolean> =>
    confirmAction({
        title,
        description,
        confirmLabel,
        destructive: true,
    });

/** The text typed (may be empty), null for "Batal". */
export const promptText = ({
    label,
    value,
    placeholder,
    readOnly,
    ...options
}: PromptOptions): Promise<string | null> =>
    ask({ ...options, field: { label, value, placeholder, readOnly } });
