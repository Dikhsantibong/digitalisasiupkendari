/**
 * Small polyfills so the app also opens on older browsers — Safari / iOS 15.4+,
 * Firefox, Samsung Internet (user, 2026-12-07: "di browser lain tampilannya hanya
 * hitam atau putih"). Inertia v3 calls `Array.prototype.toSorted`, which Safari
 * only has since 16 and older Firefox lacks; one missing method stops the app
 * before it draws, leaving only the page background. Syntax is lowered by
 * `build.target` in vite.config.ts; this file only adds missing methods and
 * never replaces a native one. Imported first in app.tsx.
 */

type Mutable<T> = { -readonly [K in keyof T]: T[K] };

const define = (target: object, name: string, value: unknown): void => {
    if (name in target) {
        return;
    }

    Object.defineProperty(target, name, {
        value,
        writable: true,
        configurable: true,
        enumerable: false,
    });
};

const arrayProto = Array.prototype as unknown as Mutable<
    Record<string, unknown>
>;

define(arrayProto, 'at', function at<T>(this: T[], index: number):
    T | undefined {
    const length = this.length;
    const relative = Math.trunc(index) || 0;
    const k = relative >= 0 ? relative : length + relative;

    return k < 0 || k >= length ? undefined : this[k];
});

define(arrayProto, 'findLast', function findLast<
    T,
>(this: T[], predicate: (value: T, index: number, array: T[]) => unknown, thisArg?: unknown):
    T | undefined {
    for (let i = this.length - 1; i >= 0; i--) {
        if (predicate.call(thisArg, this[i], i, this)) {
            return this[i];
        }
    }

    return undefined;
});

define(arrayProto, 'findLastIndex', function findLastIndex<
    T,
>(this: T[], predicate: (value: T, index: number, array: T[]) => unknown, thisArg?: unknown): number {
    for (let i = this.length - 1; i >= 0; i--) {
        if (predicate.call(thisArg, this[i], i, this)) {
            return i;
        }
    }

    return -1;
});

define(arrayProto, 'toSorted', function toSorted<
    T,
>(this: T[], compare?: (a: T, b: T) => number): T[] {
    return Array.prototype.slice.call(this).sort(compare) as T[];
});

define(arrayProto, 'toReversed', function toReversed<T>(this: T[]): T[] {
    return Array.prototype.slice.call(this).reverse() as T[];
});

define(arrayProto, 'toSpliced', function toSpliced<
    T,
>(this: T[], start: number, deleteCount?: number, ...items: T[]): T[] {
    const copy = Array.prototype.slice.call(this) as T[];

    if (arguments.length === 1) {
        copy.splice(start);
    } else {
        copy.splice(start, deleteCount ?? 0, ...items);
    }

    return copy;
});

define(arrayProto, 'with', function withValue<
    T,
>(this: T[], index: number, value: T): T[] {
    const length = this.length;
    const relative = Math.trunc(index) || 0;
    const k = relative >= 0 ? relative : length + relative;

    if (k < 0 || k >= length) {
        throw new RangeError('Invalid index');
    }

    const copy = Array.prototype.slice.call(this) as T[];
    copy[k] = value;

    return copy;
});

define(String.prototype, 'at', function at(this: string, index: number):
    string | undefined {
    const length = this.length;
    const relative = Math.trunc(index) || 0;
    const k = relative >= 0 ? relative : length + relative;

    return k < 0 || k >= length ? undefined : this.charAt(k);
});

define(Object, 'hasOwn', (object: object, key: PropertyKey): boolean =>
    Object.prototype.hasOwnProperty.call(object, key),
);

export {};
