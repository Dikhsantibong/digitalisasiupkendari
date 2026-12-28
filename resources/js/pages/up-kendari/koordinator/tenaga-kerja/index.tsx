import { Head, router } from '@inertiajs/react';
import { Fragment, useMemo, useState } from 'react';
import { ExportActions, PhoneExportActions } from '@/components/export-actions';
import { MobileRecordList } from '@/components/mobile/record-list';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    KoordinatorFilterCard,
    matchesSearch,
    PhoneUnitSection,
    SearchFilter,
    UnitFilter,
} from '@/components/up-kendari/koordinator-parts';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import tenagaKerja from '@/routes/up-kendari/koordinator/tenaga-kerja';
import type { IdName } from '@/types';

type Certificate = {
    name: string;
    valid_until: string | null;
    expired: boolean;
};

type EmployeeRow = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    contract_status: string | null;
    address: string | null;
    id_card_number: string | null;
    npwp: string | null;
    personal_email: string | null;
    phone: string | null;
    education_level: string | null;
    notes: string | null;
    bpjs_kpj: string | null;
    bpjs_member_code: string | null;
    bpjs_health_number: string | null;
    dplk_account_number: string | null;
    certificates: Certificate[];
};

type Props = {
    filters: { unit_id: number | 'all' };
    options: { units: IdName[] };
    groups: { unit: IdName; employees: EmployeeRow[] }[];
};

const NO_STATUS = 'Status belum diisi';

export default function KoordinatorTenagaKerja({
    filters,
    options,
    groups,
}: Props) {
    const compact = useCompactLayout();
    const [search, setSearch] = useState('');
    const [detail, setDetail] = useState<EmployeeRow | null>(null);
    const pdfUrl = tenagaKerja.pdf({ query: filters }).url;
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

    return (
        <>
            <Head title="Rincian Tenaga Kerja" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Rincian Tenaga Kerja"
                    description={`${summary(groups.flatMap((group) => group.employees))} Data diambil dari Master Pegawai.`}
                    actions={
                        compact ? (
                            <PhoneExportActions
                                pdfUrl={pdfUrl}
                                name="Rincian Tenaga Kerja"
                            />
                        ) : undefined
                    }
                />

                <KoordinatorFilterCard>
                    <UnitFilter
                        units={options.units}
                        value={filters.unit_id}
                        onChange={(unit_id) =>
                            router.get(
                                tenagaKerja.index().url,
                                { unit_id },
                                {
                                    preserveState: true,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            )
                        }
                    />
                    <SearchFilter value={search} onChange={setSearch} />
                    {!compact && (
                        <ExportActions
                            pdfUrl={pdfUrl}
                            name="Rincian Tenaga Kerja"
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
                              detail={`${group.employees.length} orang`}
                              forceOpen={
                                  groups.length === 1 || search.trim() !== ''
                              }
                          >
                              <MobileRecordList
                                  records={group.employees.map((employee) => ({
                                      key: employee.id,
                                      title: employee.name,
                                      meta: [
                                          ['Jabatan', employee.position],
                                          ['Status', employee.contract_status],
                                          [
                                              'Pendidikan',
                                              employee.education_level,
                                          ],
                                          ['No. HP', employee.phone],
                                          [
                                              'Sertifikat',
                                              employee.certificates.length >
                                              0 ? (
                                                  <Certificates
                                                      certificates={
                                                          employee.certificates
                                                      }
                                                  />
                                              ) : null,
                                          ],
                                      ],
                                      actions: (
                                          <Button
                                              type="button"
                                              variant="outline"
                                              size="sm"
                                              onClick={() =>
                                                  setDetail(employee)
                                              }
                                          >
                                              Data lengkap
                                          </Button>
                                      ),
                                  }))}
                                  empty={
                                      <p className="px-1 text-[13px] text-muted-foreground">
                                          Belum ada pegawai aktif di unit ini.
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
                                          <th className="min-w-44 px-3 py-2.5 font-semibold">
                                              Nama
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Jabatan
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Status
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Pendidikan
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              No. HP
                                          </th>
                                          <th className="min-w-36 px-3 py-2.5 font-semibold">
                                              Sertifikat
                                          </th>
                                          <th className="px-3 py-2.5 font-semibold">
                                              Keterangan
                                          </th>
                                          <th className="w-24 px-3 py-2.5">
                                              <span className="sr-only">
                                                  Aksi
                                              </span>
                                          </th>
                                      </tr>
                                  </thead>
                                  <tbody>
                                      {shown.map((group) => (
                                          <Fragment key={group.unit.id}>
                                              <tr className="border-b border-border bg-secondary font-semibold text-foreground">
                                                  <td
                                                      colSpan={9}
                                                      className="px-3 py-2"
                                                  >
                                                      {group.unit.name}{' '}
                                                      <span className="font-normal text-muted-foreground">
                                                          (
                                                          {
                                                              group.employees
                                                                  .length
                                                          }{' '}
                                                          orang)
                                                      </span>
                                                  </td>
                                              </tr>
                                              {group.employees.length === 0 && (
                                                  <tr className="border-b border-border last:border-0">
                                                      <td
                                                          colSpan={9}
                                                          className="px-3 py-3 text-muted-foreground"
                                                      >
                                                          Belum ada pegawai
                                                          aktif di unit ini.
                                                      </td>
                                                  </tr>
                                              )}
                                              {group.employees.map(
                                                  (employee, index) => (
                                                      <tr
                                                          key={employee.id}
                                                          className="border-b border-border align-top last:border-0 hover:bg-muted/30"
                                                      >
                                                          <td className="px-3 py-2 text-center text-muted-foreground tabular-nums">
                                                              {index + 1}
                                                          </td>
                                                          <td className="px-3 py-2">
                                                              <span className="block font-medium text-foreground">
                                                                  {
                                                                      employee.name
                                                                  }
                                                              </span>
                                                              {employee.nip && (
                                                                  <span className="block text-[12px] whitespace-nowrap text-muted-foreground">
                                                                      NID{' '}
                                                                      {
                                                                          employee.nip
                                                                      }
                                                                  </span>
                                                              )}
                                                          </td>
                                                          <td className="px-3 py-2 text-muted-foreground">
                                                              {employee.position ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-2">
                                                              {employee.contract_status ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-2">
                                                              {employee.education_level ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                                              {employee.phone ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-2">
                                                              <Certificates
                                                                  certificates={
                                                                      employee.certificates
                                                                  }
                                                              />
                                                          </td>
                                                          <td className="px-3 py-2 text-muted-foreground">
                                                              {employee.notes ??
                                                                  '—'}
                                                          </td>
                                                          <td className="px-3 py-1.5 text-right">
                                                              <Button
                                                                  type="button"
                                                                  variant="outline"
                                                                  size="sm"
                                                                  onClick={() =>
                                                                      setDetail(
                                                                          employee,
                                                                      )
                                                                  }
                                                              >
                                                                  Detail
                                                              </Button>
                                                          </td>
                                                      </tr>
                                                  ),
                                              )}
                                          </Fragment>
                                      ))}
                                  </tbody>
                              </table>
                          </div>
                      )}
            </div>

            <Dialog
                open={detail !== null}
                onOpenChange={(open) => !open && setDetail(null)}
            >
                {detail && (
                    <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>{detail.name}</DialogTitle>
                            <DialogDescription>
                                {detail.position ?? 'Jabatan belum diisi'}.
                                Perubahan data dilakukan di Master Pegawai.
                            </DialogDescription>
                        </DialogHeader>
                        <dl className="grid grid-cols-1 gap-x-6 gap-y-2.5 text-[13px] sm:grid-cols-2">
                            {details(detail).map(([label, value]) => (
                                <div key={label} className="min-w-0">
                                    <dt className="text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="break-words text-foreground">
                                        {value || 'Belum diisi'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        <div className="text-[13px]">
                            <p className="mb-1 text-muted-foreground">
                                Sertifikat
                            </p>
                            {detail.certificates.length > 0 ? (
                                <Certificates
                                    certificates={detail.certificates}
                                />
                            ) : (
                                'Belum ada'
                            )}
                        </div>
                    </DialogContent>
                )}
            </Dialog>
        </>
    );
}

function details(employee: EmployeeRow): [string, string | null][] {
    return [
        ['NID', employee.nip],
        ['Status kontrak', employee.contract_status],
        ['No. KTP', employee.id_card_number],
        ['NPWP', employee.npwp],
        ['No. HP', employee.phone],
        ['Email', employee.personal_email],
        ['Pendidikan', employee.education_level],
        ['Alamat', employee.address],
        ['BPJS Ketenagakerjaan (KPJ)', employee.bpjs_kpj],
        ['BPJS Ketenagakerjaan (kode peserta)', employee.bpjs_member_code],
        ['BPJS Kesehatan', employee.bpjs_health_number],
        ['Rekening DPLK', employee.dplk_account_number],
        ['Keterangan', employee.notes],
    ];
}

/** "72 orang: 60 PKWT, 12 Status belum diisi." */
function summary(employees: EmployeeRow[]): string {
    const counts = new Map<string, number>();

    for (const { contract_status } of employees) {
        const key = contract_status ?? NO_STATUS;
        counts.set(key, (counts.get(key) ?? 0) + 1);
    }

    const parts = [...counts]
        .sort(([a], [b]) => Number(a === NO_STATUS) - Number(b === NO_STATUS))
        .map(
            ([label, count]) => `${count} ${label.replace('Status', 'status')}`,
        );

    return parts.length > 0
        ? `${employees.length} orang: ${parts.join(', ')}.`
        : 'Belum ada pegawai aktif.';
}

function Certificates({ certificates }: { certificates: Certificate[] }) {
    if (certificates.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <ul className="flex flex-col gap-0.5">
            {certificates.map((certificate, index) => (
                <li key={index} className="leading-snug">
                    {certificate.name}
                    {certificate.valid_until && (
                        <span
                            className={cn(
                                'block text-[12px]',
                                certificate.expired
                                    ? 'font-medium text-amber-700 dark:text-amber-300'
                                    : 'text-muted-foreground',
                            )}
                        >
                            {certificate.expired
                                ? 'Kadaluarsa'
                                : 'Berlaku s.d.'}{' '}
                            {formatDate(certificate.valid_until)}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}

KoordinatorTenagaKerja.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Rincian Tenaga Kerja', href: tenagaKerja.index() },
    ],
};
