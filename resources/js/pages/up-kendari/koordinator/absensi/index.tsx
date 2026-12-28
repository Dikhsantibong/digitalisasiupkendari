import { Head, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { MobileRecordList } from '@/components/mobile/record-list';
import { PercentPill } from '@/components/monitoring/shared';
import { OPERASI_MONTHS } from '@/components/operasi/filter-select';
import { PageHeader } from '@/components/page-header';
import {
    KoordinatorFilterCard,
    matchesSearch,
    PeriodFilter,
    PhoneUnitSection,
    SearchFilter,
    UnitFilter,
} from '@/components/up-kendari/koordinator-parts';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import absensi from '@/routes/up-kendari/koordinator/absensi';
import type { IdName } from '@/types';

type Counts = {
    jadwal_kerja: number;
    hadir: number;
    terlambat: number;
    tidak_hadir: number;
    sakit: number;
    izin: number;
    cuti: number;
    alpha: number;
    percent: number | null;
};

type Totals = Counts & { pegawai: number };

type EmployeeRow = Counts & {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    regu: string | null;
    group_label: string;
};

type Filters = { unit_id: number | 'all'; month: number; year: number };

type Props = {
    filters: Filters;
    options: { units: IdName[]; years: number[] };
    groups: { unit: IdName; totals: Totals; employees: EmployeeRow[] }[];
    totals: Totals;
};

const COLUMNS: [key: Exclude<keyof Counts, 'percent'>, label: string][] = [
    ['jadwal_kerja', 'Jadwal Kerja'],
    ['hadir', 'Hadir'],
    ['terlambat', 'Terlambat'],
    ['tidak_hadir', 'Tidak Hadir'],
    ['sakit', 'Sakit'],
    ['izin', 'Izin'],
    ['cuti', 'Cuti'],
    ['alpha', 'Alpha'],
];

export default function KoordinatorAbsensi({
    filters,
    options,
    groups,
    totals,
}: Props) {
    const compact = useCompactLayout();
    const [search, setSearch] = useState('');
    const period = `${OPERASI_MONTHS[filters.month - 1]} ${filters.year}`;
    const pdfUrl = absensi.pdf({ query: filters }).url;
    const shown = useMemo(
        () =>
            groups
                .map((group) => ({
                    ...group,
                    employees: group.employees.filter((employee) =>
                        matchesSearch(search, employee),
                    ),
                }))
                .filter(
                    (group) =>
                        search.trim() === '' || group.employees.length > 0,
                ),
        [groups, search],
    );

    const visit = (patch: Partial<Filters>) =>
        router.get(
            absensi.index().url,
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const dailyUrl = (unit: IdName) =>
        absensi.harian({
            query: {
                unit_id: unit.id,
                month: filters.month,
                year: filters.year,
            },
        }).url;

    const filterFields = (
        <>
            <UnitFilter
                units={options.units}
                value={filters.unit_id}
                onChange={(unit_id) => visit({ unit_id })}
            />
            <PeriodFilter
                month={filters.month}
                year={filters.year}
                years={options.years}
                onChange={visit}
            />
            <SearchFilter value={search} onChange={setSearch} />
        </>
    );

    return (
        <>
            <Head title="Absensi Tenaga Kerja" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Absensi Tenaga Kerja"
                    description={`Rekap ${period} dari Jadwal Shift dan absen masuk pegawai. ${totals.pegawai} orang, kehadiran ${totals.percent === null ? 'belum terhitung' : `${totals.percent}%`}.`}
                    actions={
                        compact ? (
                            <PhoneExportActions
                                pdfUrl={pdfUrl}
                                name="Absensi Tenaga Kerja"
                            />
                        ) : undefined
                    }
                />

                <KoordinatorFilterCard>
                    {filterFields}
                    {!compact && (
                        <ExportActions
                            pdfUrl={pdfUrl}
                            name="Absensi Tenaga Kerja"
                        />
                    )}
                </KoordinatorFilterCard>

                {shown.length === 0 && (
                    <p className="rounded-md border border-dashed border-border p-6 text-center text-[13px] text-muted-foreground">
                        Tidak ada pegawai yang cocok dengan “{search}”.
                    </p>
                )}

                {compact
                    ? shown.map((group) => (
                          <PhoneUnitSection
                              key={group.unit.id}
                              name={group.unit.name}
                              detail={`${group.totals.pegawai} orang, tidak hadir ${group.totals.tidak_hadir}`}
                              badge={
                                  <PercentPill percent={group.totals.percent} />
                              }
                              forceOpen={
                                  groups.length === 1 || search.trim() !== ''
                              }
                          >
                              <a
                                  href={dailyUrl(group.unit)}
                                  target="_blank"
                                  rel="noreferrer"
                                  className="flex items-center gap-1.5 px-1 text-[13px] font-medium text-primary"
                              >
                                  <FileText className="size-4" /> Absensi harian
                                  (PDF)
                              </a>
                              <MobileRecordList
                                  records={group.employees.map((employee) => ({
                                      key: employee.id,
                                      title: employee.name,
                                      badge: (
                                          <PercentPill
                                              percent={employee.percent}
                                          />
                                      ),
                                      meta: [
                                          ['Jabatan', employee.position],
                                          [
                                              'Kelompok',
                                              kelompok(employee) || null,
                                          ],
                                          [
                                              'Hadir',
                                              `${employee.hadir} dari ${employee.jadwal_kerja}`,
                                          ],
                                          ['Tidak hadir', employee.tidak_hadir],
                                          ['Terlambat', employee.terlambat],
                                          [
                                              'Sakit, izin, cuti, alpha',
                                              `${employee.sakit}, ${employee.izin}, ${employee.cuti}, ${employee.alpha}`,
                                          ],
                                      ],
                                  }))}
                                  empty={
                                      <p className="px-1 text-[13px] text-muted-foreground">
                                          Belum ada pegawai pada jadwal unit
                                          ini.
                                      </p>
                                  }
                              />
                          </PhoneUnitSection>
                      ))
                    : shown.length > 0 && (
                          <div className="overflow-x-auto rounded-md border border-border bg-card">
                              <table className="w-full border-collapse text-[13px]">
                                  <thead>
                                      <tr className="border-b border-border bg-muted/50 text-left text-[12px] text-muted-foreground">
                                          <th className="w-10 px-3 py-2.5 text-center font-semibold">
                                              No
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Pegawai
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Jabatan
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Kelompok
                                          </th>
                                          {COLUMNS.map(([key, label]) => (
                                              <th
                                                  key={key}
                                                  className="px-2 py-2.5 text-center font-semibold"
                                              >
                                                  {label}
                                              </th>
                                          ))}
                                          <th className="px-3 py-2.5 text-center font-semibold">
                                              % Hadir
                                          </th>
                                      </tr>
                                  </thead>
                                  <tbody>
                                      {shown.map((group) => (
                                          <Fragment key={group.unit.id}>
                                              <tr className="border-b border-border bg-secondary font-semibold text-foreground">
                                                  <td
                                                      colSpan={4}
                                                      className="px-3 py-2"
                                                  >
                                                      <span className="flex flex-wrap items-center justify-between gap-x-3">
                                                          <span>
                                                              {group.unit.name}{' '}
                                                              <span className="font-normal text-muted-foreground">
                                                                  (
                                                                  {
                                                                      group
                                                                          .totals
                                                                          .pegawai
                                                                  }{' '}
                                                                  orang)
                                                              </span>
                                                          </span>
                                                          <a
                                                              href={dailyUrl(
                                                                  group.unit,
                                                              )}
                                                              target="_blank"
                                                              rel="noreferrer"
                                                              title={`Jadwal dan absen tiap tanggal ${group.unit.name}, ${period}`}
                                                              className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                          >
                                                              <FileText className="size-3.5" />
                                                              Absensi harian
                                                          </a>
                                                      </span>
                                                  </td>
                                                  <CountCells
                                                      counts={group.totals}
                                                  />
                                              </tr>
                                              {group.employees.length === 0 && (
                                                  <tr className="border-b border-border last:border-0">
                                                      <td
                                                          colSpan={13}
                                                          className="px-3 py-3 text-muted-foreground"
                                                      >
                                                          Belum ada pegawai pada
                                                          jadwal unit ini.
                                                      </td>
                                                  </tr>
                                              )}
                                              {group.employees.map(
                                                  (employee, index) => (
                                                      <tr
                                                          key={employee.id}
                                                          className="border-b border-border last:border-0 hover:bg-muted/30"
                                                      >
                                                          <td className="px-3 py-1.5 text-center text-muted-foreground tabular-nums">
                                                              {index + 1}
                                                          </td>
                                                          <td className="px-3 py-1.5 font-medium text-foreground">
                                                              {employee.name}
                                                          </td>
                                                          <td className="px-3 py-1.5 text-muted-foreground">
                                                              {employee.position ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-1.5 whitespace-nowrap text-muted-foreground">
                                                              {kelompok(
                                                                  employee,
                                                              )}
                                                          </td>
                                                          <CountCells
                                                              counts={employee}
                                                          />
                                                      </tr>
                                                  ),
                                              )}
                                          </Fragment>
                                      ))}
                                      {groups.length > 1 &&
                                          search.trim() === '' && (
                                              <tr className="border-t-2 border-border bg-secondary font-semibold text-foreground">
                                                  <td
                                                      colSpan={4}
                                                      className="px-3 py-2"
                                                  >
                                                      Jumlah seluruh unit (
                                                      {totals.pegawai} orang)
                                                  </td>
                                                  <CountCells counts={totals} />
                                              </tr>
                                          )}
                                  </tbody>
                              </table>
                          </div>
                      )}

                <p className="text-[12px] text-muted-foreground">
                    Persen hadir dihitung dari jadwal kerja yang diabsen dibagi
                    jadwal kerja yang sudah lewat.
                </p>
            </div>
        </>
    );
}

function kelompok(employee: EmployeeRow): string {
    return employee.regu ? `Regu ${employee.regu}` : employee.group_label;
}

function CountCells({ counts }: { counts: Counts }) {
    return (
        <>
            {COLUMNS.map(([key]) => (
                <td
                    key={key}
                    className={cn(
                        'px-2 py-1.5 text-center tabular-nums',
                        (key === 'tidak_hadir' || key === 'alpha') &&
                            counts[key] > 0 &&
                            'font-semibold text-red-700 dark:text-red-300',
                    )}
                >
                    {counts[key]}
                </td>
            ))}
            <td className="px-3 py-1.5 text-center">
                <PercentPill percent={counts.percent} />
            </td>
        </>
    );
}

KoordinatorAbsensi.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Absensi Tenaga Kerja', href: absensi.index() },
    ],
};
