import { Head, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { EvidenceInput } from '@/hooks/use-evidence-required';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import evidenceSettings from '@/routes/admin/evidence-settings';

type Input = {
    key: EvidenceInput;
    label: string;
    condition: string;
    required: boolean;
};

type Group = { label: string; inputs: Input[] };

type Props = {
    groups: Group[];
    last_change: { at: string | null; by: string | null } | null;
};

/**
 * Administrasi → Pengaturan Eviden (user, 2027-01-02: "bagian eviden di seluruh
 * bagian, bisa di atur di wajibkan dan tidak wajib"): one tick per foto eviden,
 * saved at once and for every unit.
 */
export default function EvidenceSettingsPage({ groups, last_change }: Props) {
    const compact = useCompactLayout();
    // What is being saved already shows its new value.
    const [saving, setSaving] = useState<Partial<
        Record<EvidenceInput, boolean>
    > | null>(null);

    const shown = groups.map((group) => ({
        ...group,
        inputs: group.inputs.map((input) => ({
            ...input,
            required: saving?.[input.key] ?? input.required,
        })),
    }));

    const save = (inputs: Partial<Record<EvidenceInput, boolean>>) => {
        setSaving(inputs);
        router.put(
            evidenceSettings.update().url,
            { inputs },
            {
                preserveScroll: true,
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(null),
            },
        );
    };

    const checkbox = (input: Input, division: string) => (
        <Checkbox
            checked={input.required}
            disabled={saving !== null}
            onCheckedChange={(checked) =>
                save({ [input.key]: checked === true })
            }
            aria-label={`Wajibkan foto eviden ${input.label} (${division})`}
        />
    );

    const status = (input: Input) => (
        <span
            className={cn(
                'text-[13px]',
                input.required
                    ? 'font-medium text-foreground'
                    : 'text-muted-foreground',
            )}
        >
            {input.required ? 'Wajib' : 'Tidak wajib'}
        </span>
    );

    const setAll = (group: Group) => {
        const all = group.inputs.every((input) => input.required);

        return (
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={saving !== null}
                onClick={() =>
                    save(
                        Object.fromEntries(
                            group.inputs.map((input) => [input.key, !all]),
                        ),
                    )
                }
                className="h-8 bg-card normal-case"
            >
                {all ? 'Tidak wajibkan semua' : 'Wajibkan semua'}
            </Button>
        );
    };

    const count = (group: Group) =>
        `${group.inputs.filter((input) => input.required).length} dari ${group.inputs.length} wajib`;

    return (
        <>
            <Head title="Pengaturan Eviden" />
            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Pengaturan Eviden"
                    description="Centang foto eviden yang harus ada sebelum isian bisa disimpan. Langsung berlaku untuk semua unit."
                />

                {compact ? (
                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        {shown.map((group) => (
                            <section
                                key={group.label}
                                className="border-border not-first:border-t"
                            >
                                <div className="flex items-center justify-between gap-3 border-b border-border bg-muted/60 px-4 py-2">
                                    <div className="min-w-0">
                                        <h2 className="text-[13px] font-semibold text-foreground">
                                            {group.label}
                                        </h2>
                                        <p className="text-xs text-muted-foreground">
                                            {count(group)}
                                        </p>
                                    </div>
                                    {setAll(group)}
                                </div>
                                <div className="divide-y divide-border">
                                    {group.inputs.map((input) => (
                                        <label
                                            key={input.key}
                                            className="flex min-h-14 items-center gap-3 px-4 py-2.5"
                                        >
                                            <span className="min-w-0 flex-1">
                                                <span className="block text-sm font-medium text-foreground">
                                                    {input.label}
                                                </span>
                                                <span className="block text-xs leading-snug text-muted-foreground">
                                                    {input.condition}
                                                </span>
                                            </span>
                                            <span className="shrink-0">
                                                {status(input)}
                                            </span>
                                            {checkbox(input, group.label)}
                                        </label>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                ) : (
                    <div className="overflow-hidden rounded-md border border-border bg-card">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-secondary/60 hover:bg-secondary/60">
                                    <TableHead className="w-44">
                                        Foto eviden
                                    </TableHead>
                                    <TableHead>Isian</TableHead>
                                    <TableHead>Kapan diminta</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {shown.map((group) => (
                                    <Fragment key={group.label}>
                                        <TableRow className="bg-muted/60 hover:bg-muted/60">
                                            <TableCell
                                                colSpan={2}
                                                className="py-1.5 text-[13px] font-semibold text-foreground"
                                            >
                                                {group.label}
                                                <span className="ml-2 font-normal text-muted-foreground">
                                                    {count(group)}
                                                </span>
                                            </TableCell>
                                            <TableCell className="py-1.5 text-right">
                                                {setAll(group)}
                                            </TableCell>
                                        </TableRow>
                                        {group.inputs.map((input) => (
                                            <TableRow key={input.key}>
                                                <TableCell className="py-1.5">
                                                    <label className="flex w-fit cursor-pointer items-center gap-2.5 py-0.5">
                                                        {checkbox(
                                                            input,
                                                            group.label,
                                                        )}
                                                        {status(input)}
                                                    </label>
                                                </TableCell>
                                                <TableCell className="py-1.5 font-medium text-foreground">
                                                    {input.label}
                                                </TableCell>
                                                <TableCell className="py-1.5 whitespace-normal text-muted-foreground">
                                                    {input.condition}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </Fragment>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <p className="text-[12.5px] text-muted-foreground">
                    Foto yang tidak wajib tetap bisa diunggah. Bila diwajibkan
                    lagi, data yang sudah tersimpan tanpa foto tetap bisa
                    diubah; data baru harus memakai foto.{' '}
                    {last_change
                        ? `Terakhir diubah ${last_change.at} WITA${last_change.by ? ` oleh ${last_change.by}` : ''}.`
                        : 'Semua foto eviden masih wajib seperti bawaan.'}
                </p>
            </div>
        </>
    );
}

EvidenceSettingsPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Pengaturan Eviden', href: evidenceSettings.index() },
    ],
};
