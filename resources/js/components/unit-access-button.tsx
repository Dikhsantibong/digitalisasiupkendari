import { router } from '@inertiajs/react';
import { Lock, LockOpen } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/lib/confirm-dialog';
import units from '@/routes/admin/units';
import type { UnitRow } from '@/types';

/**
 * Buka / Tutup Akses of a unit (Super Admin only). A closed unit, its data and
 * its accounts are hidden in the whole application; nothing is deleted.
 */
export function UnitAccessButton({
    unit,
    inline = false,
}: {
    unit: Pick<UnitRow, 'id' | 'name' | 'is_active'>;
    /** A text link under the status in a table, so the row stays narrow. */
    inline?: boolean;
}) {
    const [processing, setProcessing] = useState(false);
    const open = !unit.is_active;
    const Icon = open ? LockOpen : Lock;

    const submit = async () => {
        const agreed = await confirmAction(
            open
                ? {
                      title: `Buka akses ${unit.name}?`,
                      description:
                          'Unit, data, dan akunnya langsung tampil dan dapat digunakan.',
                      confirmLabel: 'Buka Akses',
                  }
                : {
                      title: `Tutup akses ${unit.name}?`,
                      description:
                          'Unit dan datanya tidak tampil lagi, dan akunnya tidak dapat masuk. Data tidak dihapus dan tampil kembali saat aksesnya dibuka.',
                      confirmLabel: 'Tutup Akses',
                      destructive: true,
                  },
        );

        if (!agreed) {
            return;
        }

        router.patch(
            units.access(unit.id).url,
            { is_active: open },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <Button
            type="button"
            variant={inline ? 'link' : 'outline'}
            className={inline ? 'h-auto p-0 text-xs' : undefined}
            disabled={processing}
            aria-label={`${open ? 'Buka' : 'Tutup'} akses ${unit.name}`}
            onClick={() => void submit()}
        >
            {!inline && <Icon className="size-4" />}
            {open ? 'Buka Akses' : 'Tutup Akses'}
        </Button>
    );
}
