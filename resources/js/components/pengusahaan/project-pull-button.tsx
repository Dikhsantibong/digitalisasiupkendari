import { router } from '@inertiajs/react';
import { DownloadCloud } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/lib/confirm-dialog';
import { cn } from '@/lib/utils';

/** The sheet pulled from the Input Project K3 (App\Services\K3\PengusahaanProjectPull). */
export type ProjectPull<TItem = Record<string, unknown>> = {
    source: string;
    count: number;
    items: TItem[];
    header: Record<string, unknown>;
};

/**
 * "Tarik dari Input K3" (user, 2026-12-11): loads the optional `project_pull`
 * prop of an Akses 2 — Pengusahaan K3 sheet and hands it to the page, which
 * drops it into its own form in its own format. Nothing is saved — the user
 * adjusts the sheet and presses Simpan.
 */
export function ProjectPullButton<TItem>({
    onPull,
    dirty = false,
    className,
    size = 'sm',
}: {
    onPull: (pull: ProjectPull<TItem>) => void;
    /** Ask before replacing unsaved edits. */
    dirty?: boolean;
    className?: string;
    size?: 'sm' | 'default';
}) {
    const [loading, setLoading] = useState(false);

    const pull = async () => {
        if (
            dirty &&
            !(await confirmAction({
                title: 'Ganti isian di layar?',
                description:
                    'Isian yang belum disimpan akan diganti dengan data dari Input Laporan Project K3.',
                confirmLabel: 'Ganti',
                destructive: true,
            }))
        ) {
            return;
        }

        setLoading(true);
        router.reload({
            only: ['project_pull'],
            onSuccess: (page) => {
                const data = page.props.project_pull as
                    ProjectPull<TItem> | null | undefined;

                if (!data || data.count === 0) {
                    toast.info(
                        `Belum ada data ${data?.source ?? 'Input Laporan Project K3'} pada periode ini.`,
                    );

                    return;
                }

                onPull(data);
                toast.success(
                    `${data.count} data ditarik dari ${data.source}. Sesuaikan bila perlu, lalu Simpan.`,
                );
            },
            onError: () =>
                toast.error(
                    'Gagal menarik data dari Input Laporan Project K3.',
                ),
            onFinish: () => setLoading(false),
        });
    };

    return (
        <Button
            type="button"
            variant="outline"
            size={size}
            onClick={pull}
            disabled={loading}
            className={cn('gap-1.5', className)}
            title="Isi lembar ini dari Input Laporan Project K3 bulan yang sama (belum tersimpan sampai Anda menekan Simpan)"
        >
            <DownloadCloud className="size-4 text-primary" />
            {loading ? 'Menarik…' : 'Tarik dari Input Project'}
        </Button>
    );
}
