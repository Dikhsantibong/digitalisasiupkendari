export type Facing = 'environment' | 'user';

/** The app's own upload limit (see lib/image-upload.ts) and more detail than a report prints. */
const MAX_BYTES = 1400 * 1024;
const LONGEST_SIDE = 1920;

export const canOpenCamera = (): boolean =>
    typeof navigator !== 'undefined' &&
    typeof navigator.mediaDevices?.getUserMedia === 'function';

export function startCamera(facing: Facing): Promise<MediaStream> {
    return navigator.mediaDevices.getUserMedia({
        audio: false,
        video: {
            facingMode: { ideal: facing },
            width: { ideal: 1920 },
            height: { ideal: 1440 },
        },
    });
}

export function stopCamera(stream: MediaStream | null) {
    stream?.getTracks().forEach((track) => track.stop());
}

export async function hasSeveralCameras(): Promise<boolean> {
    const devices = await navigator.mediaDevices.enumerateDevices();

    return devices.filter(({ kind }) => kind === 'videoinput').length > 1;
}

/** `torch` is missing from TypeScript's own list of camera settings. */
export function hasTorch(stream: MediaStream): boolean {
    const track = stream.getVideoTracks()[0];
    const abilities = track?.getCapabilities?.() as
        { torch?: boolean } | undefined;

    return abilities?.torch === true;
}

export async function setTorch(stream: MediaStream, on: boolean) {
    await stream.getVideoTracks()[0]?.applyConstraints({
        advanced: [{ torch: on } as MediaTrackConstraintSet],
    });
}

function photoName(): string {
    const now = new Date();
    const two = (value: number) => String(value).padStart(2, '0');

    return `foto-${now.getFullYear()}${two(now.getMonth() + 1)}${two(now.getDate())}-${two(now.getHours())}${two(now.getMinutes())}${two(now.getSeconds())}.jpg`;
}

/** Draws the picture turned by `turns` quarters and returns it as a JPG under the upload limit. */
async function toPhoto(
    source: CanvasImageSource,
    width: number,
    height: number,
    turns: number,
    name: string,
): Promise<File> {
    const scale = Math.min(1, LONGEST_SIDE / Math.max(width, height));
    const drawnWidth = Math.round(width * scale);
    const drawnHeight = Math.round(height * scale);
    const canvas = document.createElement('canvas');
    canvas.width = turns % 2 ? drawnHeight : drawnWidth;
    canvas.height = turns % 2 ? drawnWidth : drawnHeight;

    const context = canvas.getContext('2d');
    context?.translate(canvas.width / 2, canvas.height / 2);
    context?.rotate((turns * Math.PI) / 2);
    context?.drawImage(
        source,
        -drawnWidth / 2,
        -drawnHeight / 2,
        drawnWidth,
        drawnHeight,
    );

    let photo: Blob | null = null;

    for (const quality of [0.9, 0.8, 0.7, 0.55]) {
        photo = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', quality),
        );

        if (photo && photo.size <= MAX_BYTES) {
            break;
        }
    }

    if (!context || !photo) {
        throw new Error('photo-failed');
    }

    return new File([photo], name, { type: 'image/jpeg' });
}

/** What the camera shows now. The photo stays in the app: nothing is written to the phone. */
export function takePhoto(video: HTMLVideoElement): Promise<File> {
    return toPhoto(video, video.videoWidth, video.videoHeight, 0, photoName());
}

/** For a phone held sideways while its screen does not turn. */
export async function rotatePhoto(photo: File): Promise<File> {
    const image = await createImageBitmap(photo);

    try {
        return await toPhoto(image, image.width, image.height, 1, photo.name);
    } finally {
        image.close();
    }
}
