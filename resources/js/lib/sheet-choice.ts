/**
 * What a dropdown in a table cell offers to a block pasted from Excel. Radix
 * draws a button, not a field, so components/ui/select.tsx registers its value
 * and items here and lib/sheet-clipboard.ts chooses one, exactly as a click on
 * the item would. (Radix's own hidden <select> is not used: it reports '' for a
 * value that is not among its items yet and so empties the page's value.)
 */
export type SheetChoice = {
    value: string;
    disabled: boolean;
    options: { value: string; text: string }[];
    choose: (value: string) => void;
};

const CHOICES = new WeakMap<Element, () => SheetChoice>();

/** `read` is only called when something is pasted. */
export const offerChoice = (trigger: Element, read: () => SheetChoice): void =>
    void CHOICES.set(trigger, read);

/** The choice behind a dropdown button, or behind a tick box drawn as a button. */
export function choiceOf(element: Element): SheetChoice | null {
    if (element.getAttribute('role') === 'checkbox') {
        const box = element as HTMLButtonElement;
        const value = box.getAttribute('aria-checked') === 'true' ? 'on' : '';

        return {
            value,
            disabled: box.disabled,
            options: [],
            choose: (next) => next !== value && box.click(),
        };
    }

    return CHOICES.get(element)?.() ?? null;
}
