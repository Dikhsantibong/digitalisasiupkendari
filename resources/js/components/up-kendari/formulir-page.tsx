import { Head } from '@inertiajs/react';
import { FormulirList } from '@/components/up-kendari/formulir-list';
import { FormulirSheet } from '@/components/up-kendari/formulir-sheet';
import type {
    FormulirDefinition,
    FormulirListItem,
    FormulirMachine,
    FormulirRecord,
    FormulirSite,
} from '@/lib/up-kendari-formulir';

export type FormulirPageProps = {
    formulir: FormulirDefinition;
    can_write: boolean;
    /** The opened (or new) formulir; null on the list. */
    record: FormulirRecord | null;
    records?: FormulirListItem[];
    filters?: { year: number; unit_id: number | null };
    options: {
        sites: FormulirSite[];
        years?: number[];
        machines?: Record<number, FormulirMachine[]>;
    };
};

/** One CBM/PDM formulir of UP Kendari: the list of a year, or the sheet itself. */
export function UpKendariFormulirPage(props: FormulirPageProps) {
    const { formulir, record, options } = props;

    return (
        <>
            <Head title={formulir.title} />
            {record ? (
                <FormulirSheet
                    // Another record (or the new one once saved) starts from its own data.
                    key={record.id ?? 'baru'}
                    formulir={formulir}
                    record={record}
                    sites={options.sites}
                    machines={options.machines ?? {}}
                    canWrite={props.can_write}
                />
            ) : (
                <FormulirList
                    formulir={formulir}
                    records={props.records ?? []}
                    filters={props.filters ?? { year: 0, unit_id: null }}
                    sites={options.sites}
                    years={options.years ?? []}
                    canWrite={props.can_write}
                />
            )}
        </>
    );
}
