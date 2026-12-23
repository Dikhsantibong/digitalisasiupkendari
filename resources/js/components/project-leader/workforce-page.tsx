import { router } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';
import { InputSheet } from '@/components/input-sheet';
import {
    EntryBadge,
    entryDate,
    MobileRowFlow,
} from '@/components/mobile/entry-flow';
import type { RowField } from '@/components/mobile/row-editor';
import { ProjectSheetFrame } from '@/components/project-leader/sheet-frame';
import type { ProjectFilters } from '@/components/project-leader/sheet-frame';
import { useInputSheet } from '@/hooks/use-input-sheet';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import type { SheetColumn, SheetOption } from '@/lib/input-sheet';
import tenagaKerja from '@/routes/project-leader/tenaga-kerja';
import type { IdName } from '@/types';

/** The columns of Master Pegawai filled in here. */
const PERSONAL = [
    'contract_status',
    'address',
    'id_card_number',
    'npwp',
    'personal_email',
    'phone',
    'education_level',
    'notes',
    'bpjs_kpj',
    'bpjs_member_code',
    'bpjs_health_number',
    'dplk_account_number',
] as const;

type Personal = Record<(typeof PERSONAL)[number], string | null>;

type Employee = Personal & {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    /** Only when the employee belongs to another unit. */
    unit: string | null;
    certificates: {
        name: string;
        valid_until: string | null;
        expired: boolean;
    }[];
};

type Row = Omit<Employee, 'certificates'> & {
    _key: number;
    certificates: string;
};

export type WorkforceProps = {
    employees: Employee[];
    filters: ProjectFilters;
    options: {
        units: IdName[];
        years: number[];
        contract_statuses: SheetOption[];
        education_levels: SheetOption[];
    };
    can_write: boolean;
};

const EXPIRED = 'kadaluarsa';

const hydrate = (employees: Employee[]): Row[] =>
    employees.map((employee) => ({
        ...employee,
        _key: employee.id,
        position: [employee.position, employee.unit]
            .filter(Boolean)
            .join(' · '),
        certificates: employee.certificates
            .map(
                ({ name, valid_until: until, expired }) =>
                    `${name}${until ? ` (${expired ? EXPIRED : 's.d.'} ${entryDate(until)})` : ''}`,
            )
            .join('\n'),
    }));

const MEMBER = /^[A-Za-z0-9][A-Za-z0-9 ./-]*$/;

/** Spellings of the user's Excel that are not the label of the option itself. */
const EDUCATION_ALIASES: Record<string, string[]> = {
    sma: ['SMA', 'SMK', 'SMA/SMK', 'STM', 'MA', 'SLTA', 'SMU'],
    d3: ['DIII', 'D-III', 'D3'],
    d4: ['D4', 'DIV', 'D-IV'],
    s1: ['S1', 'S-1', 'Sarjana'],
};
const CONTRACT_ALIASES: Record<string, string[]> = {
    alih_daya: ['Alih Daya', 'Outsourcing'],
};

const withAliases = (
    options: SheetOption[],
    aliases: Record<string, string[]>,
): SheetOption[] =>
    options.map((option) => ({ ...option, aliases: aliases[option.value] }));

const never = () => undefined;

/**
 * Data Tenaga Kerja (user, 2026-12-24): the data pribadi, BPJS and DPLK of the
 * unit's people in one sheet, stored in Master Pegawai itself, so it is typed
 * once for the Master and for the laporan. A block of the user's Excel is laid
 * over the people by name. No draft is kept on the device: these are personal
 * numbers.
 */
export function WorkforcePage(props: WorkforceProps) {
    return <Workforce key={props.filters.unit_id} {...props} />;
}

function Workforce({
    employees,
    filters,
    options,
    can_write: canWrite,
}: WorkforceProps) {
    const compact = useCompactLayout();
    const [stored, setStored] = useState(() => hydrate(employees));
    const [rows, setRows] = useState<Row[]>(stored);
    const [saving, setSaving] = useState(false);

    const columns = useMemo<SheetColumn[]>(() => {
        const member = (label: string) => ({
            test: MEMBER,
            message: `${label} hanya boleh berisi huruf dan angka`,
        });

        return [
            {
                key: 'name',
                label: 'Nama Karyawan',
                type: 'text',
                width: 190,
                readOnly: true,
                aliases: ['Nama', 'Nama Tenaga Kerja'],
            },
            {
                key: 'nip',
                label: 'NIP / NID',
                type: 'text',
                width: 110,
                readOnly: true,
            },
            {
                key: 'position',
                label: 'Jabatan',
                type: 'text',
                width: 170,
                readOnly: true,
            },
            {
                key: 'contract_status',
                label: 'Status Kontrak TK',
                type: 'select',
                width: 150,
                options: withAliases(
                    options.contract_statuses,
                    CONTRACT_ALIASES,
                ),
                aliases: ['Status Kontrak', 'Status'],
            },
            {
                key: 'address',
                label: 'Alamat',
                type: 'multiline',
                width: 240,
                maxLength: 500,
            },
            {
                key: 'id_card_number',
                label: 'No KTP',
                type: 'text',
                width: 150,
                pattern: {
                    // Spaces and dots are taken off when it is saved.
                    test: /^(?:[\s.-]*\d){16}[\s.-]*$/,
                    message:
                        'No. KTP harus 16 angka (di Excel, ubah dulu format selnya ke Teks)',
                },
                aliases: ['KTP', 'NIK'],
            },
            {
                key: 'npwp',
                label: 'No NPWP',
                type: 'text',
                width: 160,
                pattern: {
                    test: /^(?:\D*\d){15,16}\D*$/,
                    message: 'No. NPWP harus 15 atau 16 angka',
                },
                aliases: ['NPWP'],
            },
            {
                key: 'personal_email',
                label: 'Email',
                type: 'text',
                width: 200,
                maxLength: 255,
                pattern: {
                    test: /^\S+@\S+\.\S+$/,
                    message: 'Email tidak dikenali',
                },
            },
            {
                key: 'phone',
                label: 'No HP',
                type: 'text',
                width: 130,
                maxLength: 32,
                pattern: {
                    test: /^\+?[\d\s().-]{8,}$/,
                    message: 'No. HP hanya boleh berisi angka, minimal 8 angka',
                },
                aliases: ['HP', 'No Telepon'],
            },
            {
                key: 'certificates',
                label: 'Sertifikat',
                type: 'multiline',
                width: 220,
                readOnly: true,
                tone: (value) =>
                    value.includes(`(${EXPIRED} `)
                        ? 'text-amber-700 dark:text-amber-400'
                        : '',
            },
            {
                key: 'education_level',
                label: 'Ijazah',
                type: 'select',
                width: 150,
                options: withAliases(
                    options.education_levels,
                    EDUCATION_ALIASES,
                ),
                aliases: ['Pendidikan'],
            },
            {
                key: 'notes',
                label: 'Keterangan',
                type: 'multiline',
                width: 220,
                maxLength: 2000,
            },
            {
                key: 'bpjs_kpj',
                label: 'BPJS TK: KPJ',
                type: 'text',
                width: 130,
                maxLength: 32,
                pattern: member('No. KPJ'),
                aliases: ['KPJ', 'No KPJ'],
            },
            {
                key: 'bpjs_member_code',
                label: 'BPJS TK: Kode TK',
                type: 'text',
                width: 150,
                maxLength: 32,
                pattern: member('Kode TK'),
                aliases: ['Kode TK'],
            },
            {
                key: 'bpjs_health_number',
                label: 'BPJS Kesehatan',
                type: 'text',
                width: 140,
                maxLength: 32,
                pattern: member('No. BPJS Kesehatan'),
                aliases: ['No BPJS Kesehatan'],
            },
            {
                key: 'dplk_account_number',
                label: 'Rekening DPLK',
                type: 'text',
                width: 140,
                maxLength: 32,
                pattern: member('No. Rekening DPLK'),
                aliases: ['No Rekening', 'No Rek'],
            },
        ];
    }, [options]);

    /** What differs from the Master, per employee: only this is sent. */
    const changes = useMemo(() => {
        const before = new Map(stored.map((row) => [row.id, row]));

        return rows.flatMap((row) => {
            const changed = PERSONAL.filter(
                (key) => (row[key] || null) !== before.get(row.id)?.[key],
            );

            return changed.length > 0
                ? [
                      {
                          id: row.id,
                          ...Object.fromEntries(
                              changed.map((key) => [key, row[key] || null]),
                          ),
                      },
                  ]
                : [];
        });
    }, [rows, stored]);
    const dirty = changes.length > 0;

    // Rows are never added here, so the hook's empty row is never used.
    const blank = useCallback(
        (key: number): Row => ({ ...stored[0], _key: key }),
        [stored],
    );
    const grid = useInputSheet<Row>({
        rows,
        setRows,
        onDirty: never,
        columns,
        numberKey: 'name',
        matching: rows,
        filterKey: 'all',
        blank,
        seed: useMemo(() => ({}), []),
        unique: false,
    });

    const save = (done?: () => void) => {
        if (!grid.rowsToSave() || !dirty) {
            return;
        }

        setSaving(true);
        router.put(
            tenagaKerja.update().url,
            { unit_id: filters.unit_id, rows: changes },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const next = hydrate(
                        (page.props as unknown as WorkforceProps).employees,
                    );
                    setStored(next);
                    setRows(next);
                    done?.();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const phoneFields = columns
        .filter((column) => column.key !== 'name')
        .map((column): RowField<Row> => ({
            key: column.key as keyof Row & string,
            label: column.label,
            type: column.readOnly
                ? 'display'
                : column.type === 'select'
                  ? 'dropdown'
                  : column.type === 'multiline'
                    ? 'textarea'
                    : 'text',
            options: column.options?.map((option) => option.value),
            optionLabels: column.options
                ? Object.fromEntries(
                      column.options.map((option) => [
                          option.value,
                          option.label,
                      ]),
                  )
                : undefined,
            group: /^(bpjs|dplk)/.test(column.key)
                ? 'BPJS & DPLK'
                : column.readOnly && column.key !== 'certificates'
                  ? 'Pegawai'
                  : 'Data pribadi',
            span:
                column.type === 'multiline' || column.key === 'personal_email'
                    ? 2
                    : 1,
            parse: (value) => (value === '' ? null : value),
        }));

    return (
        <ProjectSheetFrame
            title="Data Tenaga Kerja"
            description="Tersimpan langsung di Master Pegawai. Nama, jabatan, dan sertifikat diubah di Master Pegawai."
            pageUrl={tenagaKerja.edit().url}
            pdfUrl={tenagaKerja.pdf({ query: filters }).url}
            filters={filters}
            options={options}
            dirty={dirty}
            saving={saving}
            canSave={canWrite}
            onSave={() => save()}
            confirmLeave
        >
            {compact ? (
                <MobileRowFlow
                    rows={rows}
                    fields={phoneFields}
                    isFilled={() => true}
                    title={(row) => row.name}
                    subtitle={(row) => row.position}
                    badge={(row) => {
                        const missing = PERSONAL.filter(
                            (key) => key !== 'notes' && !row[key],
                        ).length;

                        return missing === 0 ? (
                            <EntryBadge tone="done">Lengkap</EntryBadge>
                        ) : (
                            <EntryBadge tone="open">
                                {missing} kosong
                            </EntryBadge>
                        );
                    }}
                    onChange={(index, key, value) =>
                        grid.patch(
                            new Map([[rows[index]._key, { [key]: value }]]),
                        )
                    }
                    canWrite={canWrite}
                    onSave={save}
                    saving={saving}
                    dirty={dirty}
                    heading="Tenaga kerja"
                    empty="Belum ada tenaga kerja aktif di unit ini."
                    formTitle={(row) => row.name}
                    formSubtitle="Data Tenaga Kerja"
                    rowKey={(row) => row.id}
                />
            ) : (
                <InputSheet
                    label="Data Tenaga Kerja"
                    columns={columns}
                    rows={rows}
                    nextKey={grid.nextKey}
                    blank={blank}
                    canWrite={canWrite}
                    problems={grid.problems}
                    onPatch={grid.patch}
                    onRemove={never}
                    fixed
                    matchBy="name"
                    empty="Belum ada tenaga kerja aktif di unit ini."
                />
            )}
        </ProjectSheetFrame>
    );
}
