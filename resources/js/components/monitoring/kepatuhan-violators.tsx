import { ChevronDown, ChevronUp, Search } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';

export type ViolationCategory =
    'logsheet' | 'jadwal' | 'penjadwalan' | 'mutasi';

export type ViolatorRow = {
    key: string;
    kind: 'regu' | 'person' | 'team';
    name: string | null;
    members: string[];
    role: string;
    regu: string | null;
    unit_id: number;
    unit_name: string;
    counts: Record<ViolationCategory, number>;
    total: number;
    shifts: { label: string; count: number }[];
    details: { category: ViolationCategory; text: string }[];
    /** Every finding in full (jam logsheet, nama jadwal, shift mutasi), for the WhatsApp message. */
    findings?: { category: ViolationCategory; text: string }[];
};

export type ViolatorsData = {
    summary: {
        rows: number;
        named: number;
        unnamed: number;
        regus: number;
        people: number;
    };
    rows: ViolatorRow[];
};

const CATEGORIES: { key: ViolationCategory; label: string }[] = [
    { key: 'logsheet', label: 'Logsheet' },
    { key: 'mutasi', label: 'Lembar Mutasi' },
    { key: 'jadwal', label: 'Tugas Jadwal' },
    { key: 'penjadwalan', label: 'Buat Jadwal' },
];

const CATEGORY_LABEL: Record<ViolationCategory, string> = {
    logsheet: 'Logsheet',
    mutasi: 'Mutasi',
    jadwal: 'Tugas',
    penjadwalan: 'Jadwal',
};

const FIRST_PAGE = 20;

/**
 * "Siapa yang belum patuh" (user, 2026-12-21): one row per regu (named by its
 * Leader Shift, with the members) or person, worst first — readable at a glance.
 */
export function KepatuhanViolators({
    data,
    windowLabel,
}: {
    data: ViolatorsData;
    windowLabel: string;
}) {
    const [search, setSearch] = useState('');
    const [showAll, setShowAll] = useState(false);
    const [open, setOpen] = useState<string | null>(null);

    const normalized = search.trim().toLowerCase();
    const rows = useMemo(
        () =>
            normalized === ''
                ? data.rows
                : data.rows.filter((row) =>
                      [
                          row.name ?? '',
                          row.role,
                          row.unit_name,
                          row.regu ? `regu ${row.regu}` : '',
                          ...row.members,
                      ]
                          .join(' ')
                          .toLowerCase()
                          .includes(normalized),
                  ),
        [data.rows, normalized],
    );
    const visible = showAll ? rows : rows.slice(0, FIRST_PAGE);

    return (
        <section className="rounded-lg border border-border bg-card">
            <div className="flex flex-col gap-3 border-b border-border px-4 py-3 md:flex-row md:items-end md:justify-between">
                <div>
                    <h2 className="text-base font-semibold text-foreground">
                        Siapa yang Belum Patuh
                    </h2>
                    <p className="text-[13px] text-muted-foreground">
                        {data.summary.rows === 0
                            ? `Tidak ada temuan pada ${windowLabel}.`
                            : `${data.summary.regus} regu dan ${data.summary.people} orang punya temuan pada ${windowLabel}${data.summary.unnamed > 0 ? `; ${data.summary.unnamed} baris belum bisa ditunjuk namanya (jadwal / PIC kosong)` : ''}. Diurutkan dari temuan terbanyak.`}
                    </p>
                </div>
                <div className="relative w-full md:w-72">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari nama, regu, atau unit"
                        className="h-9 pl-8"
                    />
                </div>
            </div>

            {data.summary.rows > 0 && (
                <p className="border-b border-border px-4 py-2 text-[12px] text-muted-foreground">
                    Logsheet dan Lembar Mutasi ditujukan ke regu yang terjadwal
                    di shift tersebut (Jadwal Shift). Jam saat mesin tercatat
                    stop di Start Stop Engine tidak dihitung sebagai tidak
                    input, kecuali lembar yang tetap diisi saat standby (mis.
                    CCR 2 PLTD Poasia).
                </p>
            )}

            <div className="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-10 text-xs">No</TableHead>
                            <TableHead className="text-xs">
                                Nama / Penanggung Jawab
                            </TableHead>
                            <TableHead className="text-xs">Unit</TableHead>
                            <TableHead className="text-xs">
                                Regu &amp; Shift
                            </TableHead>
                            {CATEGORIES.map((category) => (
                                <TableHead
                                    key={category.key}
                                    className="text-center text-xs"
                                >
                                    {category.label}
                                </TableHead>
                            ))}
                            <TableHead className="text-center text-xs">
                                Total
                            </TableHead>
                            <TableHead className="w-24" />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {visible.length === 0 ? (
                            <TableRow>
                                <TableCell
                                    colSpan={9}
                                    className="py-6 text-center text-[13px] text-muted-foreground"
                                >
                                    {data.summary.rows === 0
                                        ? 'Semua regu dan petugas patuh.'
                                        : 'Tidak ada nama yang cocok.'}
                                </TableCell>
                            </TableRow>
                        ) : (
                            visible.map((row, index) => {
                                const isOpen = open === row.key;

                                return (
                                    <Fragment key={row.key}>
                                        <TableRow className="align-top">
                                            <TableCell className="text-[12px] text-muted-foreground tabular-nums">
                                                {index + 1}
                                            </TableCell>
                                            <TableCell className="max-w-80 text-[13px]">
                                                {row.name ? (
                                                    <span className="font-semibold text-foreground">
                                                        {row.name}
                                                    </span>
                                                ) : (
                                                    <span className="font-semibold text-red-700 dark:text-red-400">
                                                        {row.kind === 'regu'
                                                            ? 'Leader Shift belum ditetapkan'
                                                            : row.role}
                                                    </span>
                                                )}
                                                <span className="block text-[11px] text-muted-foreground">
                                                    {row.name ||
                                                    row.kind === 'regu'
                                                        ? row.role
                                                        : row.role ===
                                                            'Jadwal Shift belum diisi'
                                                          ? 'Regu bertugas tidak diketahui — isi Jadwal Shift unit ini'
                                                          : 'Belum ada nama yang ditunjuk'}
                                                </span>
                                                {row.members.length > 0 && (
                                                    <span className="block text-[11px] text-muted-foreground">
                                                        Anggota:{' '}
                                                        {row.members.join(', ')}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-[12px] whitespace-nowrap">
                                                {row.unit_name}
                                            </TableCell>
                                            <TableCell className="text-[12px]">
                                                {row.regu ? (
                                                    <span className="font-medium">
                                                        Regu {row.regu}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                                {row.shifts.length > 0 && (
                                                    <span className="block text-[11px] text-muted-foreground">
                                                        {row.shifts
                                                            .map(
                                                                (shift) =>
                                                                    `${shift.label.split(' ')[0]} ${shift.count}×`,
                                                            )
                                                            .join(', ')}
                                                    </span>
                                                )}
                                            </TableCell>
                                            {CATEGORIES.map((category) => (
                                                <TableCell
                                                    key={category.key}
                                                    className={cn(
                                                        'text-center text-[13px] tabular-nums',
                                                        row.counts[
                                                            category.key
                                                        ] > 0
                                                            ? 'font-semibold text-red-700 dark:text-red-400'
                                                            : 'text-muted-foreground/60',
                                                    )}
                                                >
                                                    {row.counts[category.key] >
                                                    0
                                                        ? row.counts[
                                                              category.key
                                                          ]
                                                        : '–'}
                                                </TableCell>
                                            ))}
                                            <TableCell className="text-center text-[13px] font-bold tabular-nums">
                                                {row.total}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setOpen(
                                                            isOpen
                                                                ? null
                                                                : row.key,
                                                        )
                                                    }
                                                    className="inline-flex cursor-pointer items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                >
                                                    Rincian
                                                    {isOpen ? (
                                                        <ChevronUp className="size-3.5" />
                                                    ) : (
                                                        <ChevronDown className="size-3.5" />
                                                    )}
                                                </button>
                                            </TableCell>
                                        </TableRow>
                                        {isOpen && (
                                            <TableRow className="bg-muted/40 hover:bg-muted/40">
                                                <TableCell />
                                                <TableCell
                                                    colSpan={8}
                                                    className="text-[12px]"
                                                >
                                                    <ul className="flex flex-col gap-1">
                                                        {row.details.map(
                                                            (detail, i) => (
                                                                <li
                                                                    key={i}
                                                                    className="flex gap-2"
                                                                >
                                                                    <span className="w-14 shrink-0 font-medium text-muted-foreground">
                                                                        {
                                                                            CATEGORY_LABEL[
                                                                                detail
                                                                                    .category
                                                                            ]
                                                                        }
                                                                    </span>
                                                                    <span>
                                                                        {
                                                                            detail.text
                                                                        }
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                    {row.total >
                                                        row.details.length && (
                                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                                            {row.total -
                                                                row.details
                                                                    .length}{' '}
                                                            temuan lain ada di
                                                            tabel Rincian Temuan
                                                            di bawah.
                                                        </p>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </Fragment>
                                );
                            })
                        )}
                    </TableBody>
                </Table>
            </div>

            {rows.length > FIRST_PAGE && (
                <div className="border-t border-border px-4 py-2 text-center">
                    <button
                        type="button"
                        onClick={() => setShowAll(!showAll)}
                        className="cursor-pointer text-[12px] font-medium text-primary hover:underline"
                    >
                        {showAll
                            ? 'Tampilkan lebih sedikit'
                            : `Tampilkan semua (${rows.length})`}
                    </button>
                </div>
            )}
        </section>
    );
}
