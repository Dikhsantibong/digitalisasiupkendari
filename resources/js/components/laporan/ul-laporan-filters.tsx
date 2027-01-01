import { ReportPeriodNotice } from '@/components/laporan/report-period-notice';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { useReportPeriodLock } from '@/hooks/use-report-period-lock';
import type { IdName } from '@/types';

/**
 * Filters of a Laporan landing page (user, 2026-12-04): the laporan per
 * bidang (Laporan Operasi / Pemeliharaan / K3 & KAM) is filed per UL and
 * combines every unit of the UL, so the page filters by UL; the Laporan
 * Project stays per unit and picks its unit inside its own card.
 */
export type UlLaporanFilters = {
    service_unit_id: number | null;
    unit_id: number;
    month: number;
    year: number;
};

/** Query of the laporan per bidang: the UL, or the unit when it has none. */
export function ulReportQuery(filters: UlLaporanFilters) {
    return filters.service_unit_id !== null
        ? {
              service_unit_id: filters.service_unit_id,
              month: filters.month,
              year: filters.year,
          }
        : {
              unit_id: filters.unit_id,
              month: filters.month,
              year: filters.year,
          };
}

/** Query of the Laporan Project and the Resume: one unit. */
export function unitReportQuery(filters: UlLaporanFilters) {
    return {
        unit_id: filters.unit_id,
        month: filters.month,
        year: filters.year,
    };
}

export function UlPeriodFilterBar({
    filters,
    uls,
    units,
    years,
    onChange,
}: {
    filters: UlLaporanFilters;
    uls: IdName[];
    units: IdName[];
    years: number[];
    onChange: (patch: Partial<UlLaporanFilters>) => void;
}) {
    const period = useReportPeriodLock();

    return (
        <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
            {uls.length > 0 ? (
                <OperasiSelect
                    label="Unit Layanan (UL)"
                    className="w-56"
                    value={String(filters.service_unit_id ?? '')}
                    onChange={(value) =>
                        onChange({ service_unit_id: Number(value) })
                    }
                    options={uls.map((ul) => ({
                        value: String(ul.id),
                        label: ul.name,
                    }))}
                />
            ) : (
                <OperasiSelect
                    label="Unit"
                    value={String(filters.unit_id)}
                    onChange={(value) => onChange({ unit_id: Number(value) })}
                    options={units.map((u) => ({
                        value: String(u.id),
                        label: u.name,
                    }))}
                />
            )}
            <OperasiSelect
                label="Bulan"
                value={String(filters.month)}
                onChange={(value) => onChange({ month: Number(value) })}
                options={period.monthOptions(filters.year)}
            />
            <OperasiSelect
                label="Tahun"
                value={String(filters.year)}
                onChange={(value) =>
                    onChange(period.inYear(Number(value), filters.month))
                }
                options={period.yearOptions(years)}
            />
            <ReportPeriodNotice />
        </div>
    );
}

/**
 * Unit of the Laporan Project inside its card, shown when the UL has more
 * than one unit the user may open.
 */
export function ProjectUnitSelect({
    filters,
    uls,
    units,
    onChange,
}: {
    filters: UlLaporanFilters;
    uls: IdName[];
    units: IdName[];
    onChange: (patch: Partial<UlLaporanFilters>) => void;
}) {
    if (uls.length === 0 || units.length < 2) {
        return null;
    }

    return (
        <OperasiSelect
            label="Unit Pembangkit"
            className="w-64 max-w-full"
            value={String(filters.unit_id)}
            onChange={(value) => onChange({ unit_id: Number(value) })}
            options={units.map((u) => ({
                value: String(u.id),
                label: u.name,
            }))}
        />
    );
}
