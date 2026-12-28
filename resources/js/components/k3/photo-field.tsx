import { Camera, Loader2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { prepareImageFile } from '@/lib/image-upload';
import { REQUIRED_BOX } from '@/lib/required-mark';
import { cn } from '@/lib/utils';

/**
 * Photo of a K3 input row, uploaded instead of typed as a link (user,
 * 2026-12-03 — Daftar CCTV, eviden Inspeksi Fire Alarm). The picked image is
 * compressed, posted to the page's upload route and its URL stored in the row;
 * the thumbnail opens the full photo. `size="sm"` fits a desktop table cell,
 * `md` the phone form screen.
 */
export function K3PhotoField({
    value,
    onChange,
    uploadUrl,
    label,
    canWrite,
    size = 'md',
    required = false,
}: {
    value: string | null | undefined;
    onChange: (url: string) => void;
    uploadUrl: string;
    label: string;
    canWrite: boolean;
    size?: 'sm' | 'md';
    /** This row needs the photo now: the empty button turns red. */
    required?: boolean;
}) {
    const fileRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const small = size === 'sm';

    const reset = () => {
        if (fileRef.current) {
            fileRef.current.value = '';
        }
    };

    const handleFile = async (event: React.ChangeEvent<HTMLInputElement>) => {
        const picked = event.target.files?.[0];

        if (!picked) {
            return;
        }

        setUploading(true);
        const file = await prepareImageFile(picked);

        if (!file) {
            setUploading(false);
            reset();

            return;
        }

        const formData = new FormData();
        formData.append('file', file);

        try {
            const response = await fetch(uploadUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': decodeURIComponent(
                        document.cookie
                            .split('; ')
                            .find((row) => row.startsWith('XSRF-TOKEN='))
                            ?.split('=')[1] ?? '',
                    ),
                },
                body: formData,
            });

            if (!response.ok) {
                const body = (await response.json().catch(() => null)) as {
                    message?: string;
                    errors?: Record<string, string[]>;
                } | null;
                const serverMessage =
                    body?.errors?.file?.[0] ?? body?.message ?? null;

                throw new Error(serverMessage || 'Upload failed');
            }

            const data = (await response.json()) as { url: string };
            onChange(data.url);
            toast.success(`${label} berhasil diunggah.`);
        } catch (err) {
            const message =
                err instanceof Error &&
                err.message &&
                err.message !== 'Upload failed'
                    ? err.message
                    : `Gagal mengunggah ${label}. Gunakan gambar JPG/PNG/WEBP (maks 10MB).`;
            toast.error(message);
        } finally {
            setUploading(false);
            reset();
        }
    };

    const picker = (
        <input
            ref={fileRef}
            type="file"
            accept="image/*"
            onChange={handleFile}
            className="hidden"
        />
    );

    if (value) {
        return (
            <div className="flex items-center gap-2">
                <a
                    href={value}
                    target="_blank"
                    rel="noreferrer"
                    title={`Lihat ${label}`}
                    className={cn(
                        'block shrink-0 overflow-hidden rounded-md border border-border bg-muted/40',
                        small ? 'size-10' : 'size-20',
                    )}
                >
                    <img
                        src={value}
                        alt={label}
                        className="size-full object-cover"
                    />
                </a>
                {canWrite && (
                    <div
                        className={cn(
                            'flex gap-1',
                            small ? 'flex-col' : 'flex-col items-start',
                        )}
                    >
                        {picker}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={uploading}
                            onClick={() => fileRef.current?.click()}
                            className={cn(
                                'gap-1',
                                small
                                    ? 'h-6 px-1.5 text-[10px]'
                                    : 'h-8 text-xs',
                            )}
                        >
                            {uploading ? (
                                <Loader2 className="size-3 animate-spin" />
                            ) : (
                                <Camera className="size-3" />
                            )}
                            Ganti
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => onChange('')}
                            className={cn(
                                'gap-1 text-muted-foreground hover:text-rose-600',
                                small
                                    ? 'h-6 px-1.5 text-[10px]'
                                    : 'h-8 text-xs',
                            )}
                        >
                            <X className="size-3" />
                            Hapus
                        </Button>
                    </div>
                )}
            </div>
        );
    }

    if (!canWrite) {
        return <span className="text-xs text-muted-foreground">-</span>;
    }

    return (
        <>
            {picker}
            <Button
                type="button"
                variant="outline"
                disabled={uploading}
                onClick={() => fileRef.current?.click()}
                className={cn(
                    'gap-1.5 border-dashed text-muted-foreground',
                    small ? 'h-8 px-2 text-[11px]' : 'h-20 w-full text-xs',
                    required && REQUIRED_BOX,
                )}
            >
                {uploading ? (
                    <Loader2 className="size-4 animate-spin" />
                ) : (
                    <Camera className="size-4" />
                )}
                {uploading
                    ? 'Mengunggah…'
                    : small
                      ? 'Unggah'
                      : 'Ambil / Pilih Foto'}
            </Button>
        </>
    );
}
