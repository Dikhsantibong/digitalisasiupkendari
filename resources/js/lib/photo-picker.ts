import { toast } from 'sonner';
import { canOpenCamera } from '@/lib/camera';
import { closeScreen, openScreen } from '@/lib/screen-history';

/**
 * On a phone every photo field asks "Kamera" or "Galeri" (user, 2026-12-24:
 * photos taken for a report must not fill the phone's memory).
 *
 * A page needs no code: the tap on any `<input type="file">` that accepts JPG is
 * caught here, and the photos taken in the app are handed to that same input, so
 * the page's own `onChange` gets them as if they were picked.
 */
export type PhotoPicking = {
    step: 'choose' | 'camera' | null;
    multiple: boolean;
    /** The field takes PDF files as well. */
    documents: boolean;
};

const IDLE: PhotoPicking = { step: null, multiple: false, documents: false };

let current = IDLE;
let field: HTMLInputElement | null = null;
/** The phone's own chooser is being opened: let the tap through. */
let passing = false;
const listeners = new Set<() => void>();

function set(next: PhotoPicking) {
    current = next;
    listeners.forEach((listener) => listener());
}

export function subscribePicking(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export const photoPicking = (): PhotoPicking => current;
export const notPicking = (): PhotoPicking => IDLE;

const takesPhotos = (accept: string): boolean =>
    /image\/(?:\*|jpe?g)|\.jpe?g/i.test(accept);

/** Phones and tablets; a computer keeps its file window. */
const onPhone = (): boolean =>
    window.matchMedia('(max-width: 767px), (pointer: coarse)').matches;

export function cancelPicking() {
    if (current.step) {
        void closeScreen();
    }
}

/** The phone's own chooser. It must open within the tap itself. */
function openChooser(camera: boolean) {
    const input = field;

    cancelPicking();

    if (!input) {
        return;
    }

    if (camera) {
        input.setAttribute('capture', 'environment');
    }

    passing = true;
    input.click();
    passing = false;
    input.removeAttribute('capture');
}

export const openGallery = () => openChooser(false);

/** For a phone whose browser does not let the app use the camera itself. */
export const openPhoneCamera = () => openChooser(true);

export function openCamera() {
    if (canOpenCamera()) {
        set({ ...current, step: 'camera' });
    } else {
        openPhoneCamera();
    }
}

/** Hands the photos to the field; after closing, so the page saves on its own history entry. */
export async function givePhotos(photos: File[]) {
    const input = field;

    await closeScreen();

    if (!input?.isConnected) {
        toast.error('Isian foto sudah tidak terbuka. Silakan ulangi.');

        return;
    }

    const files = new DataTransfer();
    photos.forEach((photo) => files.items.add(photo));
    input.files = files.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

/** Watches every photo field of the app; returns the function that stops it. */
export function installPhotoPicker(): () => void {
    const onClick = (event: MouseEvent) => {
        const input = event.target;

        if (
            passing ||
            !(input instanceof HTMLInputElement) ||
            input.type !== 'file' ||
            !takesPhotos(input.accept) ||
            !onPhone() ||
            !openScreen(() => set({ ...current, step: null }))
        ) {
            return;
        }

        event.preventDefault();
        field = input;
        set({
            step: 'choose',
            multiple: input.multiple,
            documents: /pdf/i.test(input.accept),
        });
    };

    document.addEventListener('click', onClick, true);

    return () => document.removeEventListener('click', onClick, true);
}
