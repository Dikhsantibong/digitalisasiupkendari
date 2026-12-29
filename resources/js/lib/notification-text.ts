/**
 * The texts of a notification while they are being written: the same codes and
 * optional parts as App\Services\Notifications\NotificationText on the server.
 */
export type NotificationCode = {
    code: string;
    label: string;
    example: string;
};

const CODE = /\{([a-z_]+)\}/g;

export function codesIn(text: string): string[] {
    return [...new Set(Array.from(text.matchAll(CODE), (match) => match[1]))];
}

/** The codes typed that this text does not know: the server refuses them. */
export function unknownCodes(text: string, codes: NotificationCode[]) {
    return codesIn(text).filter(
        (code) => !codes.some((known) => known.code === code),
    );
}

/** The text with the examples filled in. */
export function previewText(text: string, codes: NotificationCode[]): string {
    const examples = new Map(codes.map(({ code, example }) => [code, example]));

    return text
        .replace(/\[([^[\]]*)\]/g, (whole, part: string) =>
            codesIn(part).some((code) => examples.has(code)) ? part : whole,
        )
        .replace(CODE, (whole, code: string) => examples.get(code) ?? whole)
        .trim();
}
