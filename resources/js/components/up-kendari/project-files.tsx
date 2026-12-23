import { FilePlus2, FileText, X } from 'lucide-react';
import { useEffect, useMemo, useRef } from 'react';
import { toast } from 'sonner';
import { prepareImageFile } from '@/lib/image-upload';
import type { ProjectFile, ProjectLimits } from '@/lib/up-kendari-project';
import { cn } from '@/lib/utils';

const isPdf = (file: File) =>
    file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

/**
 * The photos of a record, and its PDF files where the input takes them: the
 * thumbnails of {@link KegiatanPhotos}, with a PDF as a tile with its name.
 */
export function ProjectFiles({
    saved,
    added,
    onChange,
    pdf,
    limits,
    disabled = false,
}: {
    saved: ProjectFile[];
    added: File[];
    onChange: (saved: ProjectFile[], added: File[]) => void;
    /** PDF files may be added too. */
    pdf: boolean;
    limits: ProjectLimits;
    disabled?: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const previews = useMemo(
        () =>
            added.map((file) => ({
                name: file.name,
                pdf: isPdf(file),
                url: URL.createObjectURL(file),
            })),
        [added],
    );

    useEffect(
        () => () => previews.forEach(({ url }) => URL.revokeObjectURL(url)),
        [previews],
    );

    const room = limits.files - saved.length - added.length;

    const accept = async (picked: File[]) => {
        if (picked.length > room) {
            toast.error(
                `Berkas paling banyak ${limits.files} untuk satu data.`,
            );
        }

        const ready: File[] = [];
        // Some room is left for the other fields of the form.
        let left =
            (limits.request_kb - 512) * 1024 -
            added.reduce((sum, file) => sum + file.size, 0);

        for (const file of picked.slice(0, room)) {
            const prepared =
                pdf && isPdf(file) ? file : await prepareImageFile(file);

            if (!prepared) {
                continue;
            }

            if (prepared.size > limits.file_kb * 1024) {
                toast.error(
                    `${file.name} terlalu besar. Maksimal ${(limits.file_kb / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB per berkas.`,
                );
                continue;
            }

            if (prepared.size > left) {
                toast.error(
                    'Total berkas dalam sekali simpan terlalu besar. Simpan dulu, lalu tambahkan berkas berikutnya.',
                );
                break;
            }

            left -= prepared.size;
            ready.push(prepared);
        }

        if (ready.length > 0) {
            onChange(saved, [...added, ...ready]);
        }
    };

    const tile = (
        file: { name: string; url: string; pdf: boolean },
        onRemove: () => void,
    ) => (
        <div
            key={file.url}
            className={cn(
                'relative h-20 shrink-0 overflow-hidden rounded-md border border-border bg-muted',
                file.pdf ? 'w-32' : 'w-20',
            )}
        >
            <a
                href={file.url}
                target="_blank"
                rel="noreferrer"
                title={file.name}
                className="flex size-full flex-col items-center justify-center gap-1"
            >
                {file.pdf ? (
                    <>
                        <FileText className="size-5 text-rose-600" />
                        <span className="line-clamp-2 px-1.5 text-center text-[10px] leading-tight break-all text-foreground">
                            {file.name}
                        </span>
                    </>
                ) : (
                    <img
                        src={file.url}
                        alt={file.name}
                        className="size-full object-cover"
                    />
                )}
            </a>
            {!disabled && (
                <button
                    type="button"
                    onClick={onRemove}
                    className="absolute top-0.5 right-0.5 flex size-5 items-center justify-center rounded-full bg-black/60 text-white"
                    aria-label={`Hapus ${file.name}`}
                >
                    <X className="size-3" />
                </button>
            )}
        </div>
    );

    if (disabled && saved.length === 0) {
        return <span className="text-[13px] text-muted-foreground">-</span>;
    }

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <input
                ref={input}
                type="file"
                accept={
                    pdf
                        ? 'application/pdf,image/jpeg,image/png,image/webp'
                        : 'image/*'
                }
                multiple
                className="hidden"
                onChange={(event) => {
                    const picked = Array.from(event.target.files ?? []);
                    event.target.value = '';
                    void accept(picked);
                }}
            />
            {saved.map((file) =>
                tile(file, () =>
                    onChange(
                        saved.filter((other) => other.path !== file.path),
                        added,
                    ),
                ),
            )}
            {previews.map((file, index) =>
                tile(file, () =>
                    onChange(
                        saved,
                        added.filter((_, i) => i !== index),
                    ),
                ),
            )}
            {!disabled && room > 0 && (
                <button
                    type="button"
                    onClick={() => input.current?.click()}
                    className="flex size-20 shrink-0 flex-col items-center justify-center gap-0.5 rounded-md border border-dashed border-border text-[10px] text-muted-foreground transition hover:bg-muted/50"
                    title={`Maksimal ${limits.files} berkas`}
                >
                    <FilePlus2 className="size-4" />
                    {pdf ? 'Foto/PDF' : 'Foto'}
                </button>
            )}
        </div>
    );
}
