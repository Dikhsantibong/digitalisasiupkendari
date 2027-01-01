import { Head, router } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronRight,
    Circle,
    Clock,
    Eye,
    FileDown,
    ClipboardCopy,
    FileSpreadsheet,
    Lock,
    LockOpen,
    Plus,
    PowerOff,
    Save,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { InputDraftNotice } from '@/components/input-draft-notice';
import { OperasiSelect } from '@/components/operasi/filter-select';
import {
    CORRECTION_CLOSED,
    CorrectionNotice,
    useCorrectionToggle,
} from '@/components/operator/correction-mode';
import type { CorrectionMode } from '@/components/operator/correction-mode';
import type { LogsheetReviewTableData } from '@/components/operator/logsheet-approval-table';
import { LogsheetApprovalTable } from '@/components/operator/logsheet-approval-table';
import type { LogsheetDailyReviewStatus } from '@/components/operator/logsheet-daily-review';
import { LogsheetDailyReview } from '@/components/operator/logsheet-daily-review';
import { LogsheetExportDialog } from '@/components/operator/logsheet-export-dialog';
import type { ExportFormat } from '@/components/operator/logsheet-export-dialog';
import { LogsheetKindSwitch } from '@/components/operator/logsheet-kind-switch';
import type { UnitSheet } from '@/components/operator/logsheet-kind-switch';
import { LogsheetMonthList } from '@/components/operator/logsheet-month-list';
import { LogsheetReviewDetail } from '@/components/operator/logsheet-review-detail';
import { LogsheetReviewPanel } from '@/components/operator/logsheet-review-panel';
import {
    EmptyHoursCell,
    LogsheetReviewSheets,
} from '@/components/operator/logsheet-review-sheets';
import type { ReviewSheet } from '@/components/operator/logsheet-review-sheets';
import {
    sheetJamTh,
    sheetSubTh,
    sheetTd,
    sheetTh,
} from '@/components/operator/logsheet-sheet-style';
import {
    MachineStatusBadge,
    MachineStatusBar,
    MachineStatusStep,
} from '@/components/operator/machine-status-bar';
import type {
    MachineDayStatus,
    MachineStatusInfo,
} from '@/components/operator/machine-status-bar';
import { SheetNav } from '@/components/operator/month-list';
import { PageHeader } from '@/components/page-header';
import { SummaryCard } from '@/components/summary-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { confirmDiscard } from '@/lib/confirm-dialog';
import { copyTablesToClipboard } from '@/lib/copy-table-excel';
import { showValidationErrors } from '@/lib/form-errors';
import {
    headerRows,
    referenceCells,
    referenceRows,
    footerRows,
} from '@/lib/logsheet-layout';
import { addDays, todayWita } from '@/lib/month-list';
import { downloadLogsheetWorkbook } from '@/lib/operator-logsheet-excel';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import logsheet from '@/routes/operator/logsheet';
import type { IdName } from '@/types';

type Parameter = {
    id: number;
    name: string;
    sub_channel: string | null;
    label: string;
    unit_of_measure: string | null;
    group_label?: string | null;
    input_type?: 'number' | 'text' | 'choice';
    options?: string[];
    normal_value?: string | null;
    alarm_value?: string | null;
    trip_value?: string | null;
    /** TOTAL of the sheet for all mesin: the parameters it adds up. */
    sum_of?: number[];
};
type Values = Record<string, number | string | null>;
type Row = { time_slot: string; values: Values; filled: boolean };

type Stat = { label: string; value: string; unit?: string; hint?: string };

type UlScope = {
    enabled: boolean;
    service_unit_id: number | null;
    name: string;
    service_units: { id: number; name: string }[];
};

type Props = {
    filters: {
        unit_id: number;
        engine_id: number | null;
        log_date: string;
        lembar?: string | null;
        service_unit_id?: number | null;
        /** Set while the sheet for all mesin of the unit is open. */
        gabungan?: number | null;
    };
    /** PLTD Langara: one more logsheet, filled once per hour for all mesin (user, 2027-01-01). */
    unit_sheet?: UnitSheet | null;
    stats: Stat[];
    header: {
        shift: string | null;
        operator_shift?: string | null;
        status: string;
        input_by_name?: string | null;
        updated_at?: string | null;
    };
    parameters: Parameter[];
    rows: Row[];
    /** Every lembar with its readings, for a reviewer who picked none (user, 2027-01-01). */
    review_sheets?: ReviewSheet[];
    slots: string[];
    shifts: string[];
    options: {
        units: IdName[];
        machines: (IdName & { unit_id?: number; unit_name?: string | null })[];
    };
    /** Operator / corrector permission; readings additionally need status OPS. */
    can_write: boolean;
    /** Status mesin of the day (OPS / RSH / FO / MO / PO / MB), for every lembar. */
    machine_status?: MachineStatusInfo;
    /** Status mesin per jam ("HH:MM" => OPS/FO/...). */
    slot_statuses?: Record<string, string>;
    /** The status in effect at each reading hour (null = never recorded). */
    slot_status_at?: Record<string, string | null>;
    /** Langkah 1: the status of every machine that day (code null = not picked yet). */
    machine_statuses?: MachineDayStatus[];
    /** Super Admin, TL Operasi, TL Ophar, Koordinator Operasi & viewers open in review mode. */
    review_mode?: boolean;
    /** Operators on today's (or a later) date pick every status before the readings. */
    status_required?: boolean;
    is_submitted: boolean;
    /** The machine's logsheet template (jenis mesin); the default one keeps the original sheet. */
    template?: {
        id: number;
        name: string;
        is_default: boolean;
        /** Drawn like the default form (no grouped head). */
        flat_head: boolean;
    } | null;
    /** The lembar of the form (PLTD Poasia: Lokal 02 setiap jam, Lokal 03 & Cylinder Head setiap 2 jam). */
    sheets?: Sheet[];
    active_sheet?: Sheet | null;
    /** Whether a lembar was picked (the phone asks for one first when the form has several). */
    lembar_dipilih?: boolean;
    /** Hours whose reading time is over (slot + lock_after_minutes, WITA): read-only. */
    locked_slots?: string[];
    lock_after_minutes?: number;
    /** TL / Project Leader: locked hours stay open for corrections. */
    can_correct?: boolean;
    /** Mode koreksi opened by the Super Admin for every unit (user, 2026-12-24). */
    correction_mode?: CorrectionMode;
    /** Daily review marks (Koordinator Operasi → TL Operasi), user 2026-12-11. */
    daily_review?: LogsheetDailyReviewStatus | null;
    /** Monthly review & approval table for reviewers, user 2026-12-14. */
    review_table?: LogsheetReviewTableData | null;
    /** The month's list while the menu is opened without naming a day (shown on the desktop). */
    month_list?: { bulan: string; table: LogsheetReviewTableData } | null;
    /** Unified UL scope exclusively for TL Operasi & TL Pemeliharaan, user 2026-12-15. */
    ul_scope?: UlScope | null;
};

/**
 * The phone opens the logsheet on Langkah 1, Status Mesin, every time (user,
 * 2026-12-25). Once passed ("unit|tanggal") it stays passed across the Inertia
 * visits of the logsheet (another mesin / lembar); leaving the page or a reload
 * starts at Langkah 1 again.
 */
const statusPassed: { key: string | null } = { key: null };
let leaveListenerAttached = false;

/** Pages rendered before the status existed (older props) behave as OPS. */
const DEFAULT_MACHINE_STATUS: MachineStatusInfo = {
    code: 'OPS',
    label: 'Operasi',
    note: null,
    options: [],
};

type Sheet = {
    key: string;
    name: string;
    interval: string | null;
    summary: boolean;
    /** MAX / MIN rows under the hours (Logsheet CBM PLTD Langara). */
    min_max?: boolean;
    filled?: number;
    total?: number;
    /** Status mesin besides OPS in which this lembar is still filled (user, 2026-12-11: CCR 2 while RSH). */
    fill_statuses?: string[];
};

type Group = {
    name: string;
    group: string | null;
    members: Parameter[];
    hasSub: boolean;
};

/** One logsheet cell by the parameter's input type: a number, a short text or a choice. */
function CellInput({
    parameter,
    value,
    onChange,
    label,
    className,
}: {
    parameter: Parameter;
    value: string;
    onChange: (value: string) => void;
    label: string;
    className: string;
}) {
    if (
        parameter.input_type === 'choice' &&
        (parameter.options ?? []).length > 0
    ) {
        return (
            <select
                value={value}
                onChange={(e) => onChange(e.target.value)}
                aria-label={label}
                className={className}
            >
                <option value="">–</option>
                {(parameter.options ?? []).map((option) => (
                    <option key={option} value={option}>
                        {option}
                    </option>
                ))}
            </select>
        );
    }

    if (parameter.input_type === 'text') {
        return (
            <input
                value={value}
                maxLength={60}
                onChange={(e) => onChange(e.target.value)}
                aria-label={label}
                className={className}
            />
        );
    }

    return (
        <input
            inputMode="decimal"
            value={value}
            onChange={(e) => onChange(e.target.value.replace(',', '.'))}
            aria-label={label}
            className={className}
        />
    );
}

const toStr = (v: number | string | null | undefined) =>
    v === null || v === undefined ? '' : String(v);

const sheetInput =
    'h-7 w-full min-w-12 border-0 bg-transparent px-1 text-center text-xs tabular-nums outline-none focus:bg-yellow-50 focus:ring-0 dark:focus:bg-yellow-950/40';

/** Every hour's values as text, keyed by time slot then parameter key. */
const gridOf = (
    rows: Row[],
    parameters: Parameter[],
): Record<string, Record<string, string>> =>
    Object.fromEntries(
        rows.map((row) => [
            row.time_slot,
            Object.fromEntries(
                parameters.map((p) => [
                    `p_${p.id}`,
                    toStr(row.values[`p_${p.id}`]),
                ]),
            ),
        ]),
    );

/**
 * The desktop starts on the month's list and opens one day from it, whoever
 * the account (user, 2026-12-23); the phone goes straight to the sheet.
 */
export default function LogsheetInput(props: Props) {
    const compact = useCompactLayout();
    const { month_list, ul_scope, filters, options } = props;

    if (!compact && month_list) {
        const units = options.units.map(({ id, name }) => ({ id, name }));
        const serviceUnits = ul_scope?.service_units ?? [];
        const serviceUnitId = ul_scope?.service_unit_id ?? serviceUnits[0]?.id;

        return (
            <LogsheetMonthList
                table={month_list.table}
                bulan={month_list.bulan}
                canFill={props.can_write && !props.review_mode}
                notice={
                    props.can_write && props.correction_mode ? (
                        <CorrectionNotice
                            mode={props.correction_mode}
                            fills={!props.review_mode}
                            withAction
                        />
                    ) : null
                }
                scope={
                    ul_scope?.enabled && serviceUnitId
                        ? {
                              label: 'Unit Layanan (UL)',
                              name: ul_scope.name,
                              param: 'service_unit_id',
                              id: serviceUnitId,
                              unitId: filters.unit_id,
                              options: serviceUnits,
                          }
                        : {
                              label: 'Unit',
                              name:
                                  units.find((u) => u.id === filters.unit_id)
                                      ?.name ?? '',
                              param: 'unit_id',
                              id: filters.unit_id,
                              unitId: filters.unit_id,
                              options: units,
                          }
                }
            />
        );
    }

    return <LogsheetSheet {...props} />;
}

function LogsheetSheet({
    filters,
    unit_sheet = null,
    stats,
    header,
    parameters,
    rows,
    slots,
    shifts,
    options,
    can_write: canWritePermission,
    machine_status = DEFAULT_MACHINE_STATUS,
    slot_status_at = {},
    machine_statuses: machineStatusList = [],
    review_mode = false,
    status_required = false,
    is_submitted,
    template,
    sheets = [],
    review_sheets = [],
    active_sheet = null,
    lembar_dipilih = false,
    locked_slots = [],
    lock_after_minutes = 90,
    can_correct = false,
    correction_mode = CORRECTION_CLOSED,
    daily_review = null,
    review_table = null,
    ul_scope = null,
}: Props) {
    // Status mesin (user, 2026-12-02): readings only while OPS — every edit control below follows can_write.
    // In review mode (Super Admin, TL Operasi, Koordinator Operasi), the table opens read-only
    // unless the leader explicitly toggles "Buka Mode Koreksi".
    const isReview = review_mode;
    // The one sheet for all mesin (user, 2027-01-01) has no mesin and no status mesin:
    // Langkah 1, the status bars and the list of mesin belong to the logsheets per mesin.
    const forUnit = unit_sheet?.open ?? false;
    const machine_statuses = forUnit ? [] : machineStatusList;
    const isUlMode = Boolean(ul_scope?.enabled);
    // A lembar may stay fillable outside OPS (fill_statuses, e.g. CCR 2 while RSH — user, 2026-12-11).
    const operating =
        machine_status.code === 'OPS' ||
        (active_sheet?.fill_statuses ?? []).includes(machine_status.code);
    // Mode koreksi of the Super Admin is open for every unit (user, 2026-12-24): their own
    // button switches it for all, and operators are in it as long as it is open. A TL,
    // Koordinator or Project Leader still opens it for their own page only.
    const [ownCorrecting, setOwnCorrecting] = useState(false);
    const sharedCorrection = useCorrectionToggle(correction_mode);
    const openForAll = correction_mode.open && canWritePermission;
    const correcting = correction_mode.can_toggle
        ? openForAll
        : (openForAll && !isReview) || ownCorrecting;
    const toggleCorrecting = () =>
        correction_mode.can_toggle
            ? sharedCorrection.toggle()
            : setOwnCorrecting((on) => !on);
    // Mode koreksi (user, 2026-12-21): past hours are fixed whatever the day's status —
    // each hour gets its own status mesin, readings only in the hours it ran.
    const correctionOpen = correcting && (can_correct || openForAll);
    // An operator corrects only the hours already locked: the coming ones are filled as usual.
    const corrects = (slotValue: string) =>
        correctionOpen && (can_correct || locked_slots.includes(slotValue));
    const [showEmptyReviewTable, setShowEmptyReviewTable] = useState(false);
    const can_write = isReview
        ? canWritePermission && correctionOpen
        : canWritePermission && (operating || correctionOpen);
    const [statusEdits, setStatusEdits] = useState<Record<string, string>>({});
    const [bulkStatus, setBulkStatus] = useState('RSH');
    const statusOf = (slotValue: string): string | null =>
        statusEdits[slotValue] ?? slot_status_at[slotValue] ?? null;
    // A lembar may stay fillable outside OPS (fill_statuses); an unknown status counts as running.
    const slotRuns = (slotValue: string) => {
        const code = statusOf(slotValue);

        return (
            code === null ||
            code === 'OPS' ||
            (active_sheet?.fill_statuses ?? []).includes(code)
        );
    };
    const statusLabel = (code: string) =>
        machine_status.options.find((o) => o.code === code)?.label ?? code;
    // An operator correcting an earlier day leaves the shift on its sheet as it was.
    const operatorShift =
        openForAll && header.shift && filters.log_date < todayWita()
            ? header.shift
            : header.operator_shift;
    const defaultShift =
        !isReview && operatorShift ? operatorShift : (header.shift ?? '');
    const [shift, setShift] = useState(defaultShift);
    const [open, setOpen] = useState(false);
    const [slot, setSlot] = useState<string>(slots[0] ?? '');
    const [form, setForm] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const compact = useCompactLayout();
    const lockDurationLabel =
        lock_after_minutes >= 60
            ? lock_after_minutes % 60 === 0
                ? `${lock_after_minutes / 60} jam`
                : `${Math.floor(lock_after_minutes / 60)} jam ${lock_after_minutes % 60} menit`
            : `${lock_after_minutes} menit`;
    // Desktop: typed straight into the table; only the hours changed are sent on Simpan.
    const [grid, setGrid] = useState(() => gridOf(rows, parameters));
    const [dirtySlots, setDirtySlots] = useState<string[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const periodKey = `${filters.unit_id}-${filters.engine_id ?? ''}-${filters.log_date}-${filters.lembar ?? ''}${forUnit ? '-gabungan' : ''}`;
    const [prevPeriodKey, setPrevPeriodKey] = useState(periodKey);
    // Two steps (user, 2026-12-09): 1. Status Mesin Hari Ini — every machine;
    // 2. the readings, offered only for the OPS machines. The list can be reopened any time.
    const [statusListOpen, setStatusListOpen] = useState(false);
    const statusKey = `${filters.unit_id}|${filters.log_date}`;
    const [statusPassedKey, setStatusPassedKey] = useState(
        () => statusPassed.key,
    );

    useEffect(() => {
        if (leaveListenerAttached) {
            return;
        }

        leaveListenerAttached = true;
        router.on('navigate', (event) => {
            if (event.detail.page.component !== 'operator/logsheet/index') {
                statusPassed.key = null;
            }
        });
    }, []);

    if (periodKey !== prevPeriodKey) {
        setPrevPeriodKey(periodKey);
        setShift(defaultShift);
        setGrid(gridOf(rows, parameters));
        setDirtySlots([]);
        setErrors({});
        setShowEmptyReviewTable(false);
        setStatusEdits({});
    }

    const markDirty = (slotValue: string) =>
        setDirtySlots((current) =>
            current.includes(slotValue) ? current : [...current, slotValue],
        );

    /** Mode koreksi: re-mark the status mesin of an hour. */
    const setSlotStatus = (slotValue: string, code: string) => {
        setStatusEdits((current) => ({ ...current, [slotValue]: code }));
        markDirty(slotValue);
    };

    const rowEmpty = (slotValue: string) =>
        !Object.values(grid[slotValue] ?? {}).some((value) => value !== '');

    /** Mode koreksi: give every empty hour the same status at once (e.g. RSH all day). */
    const markEmptyHours = (code: string) => {
        const targets = rows
            .map((row) => row.time_slot)
            .filter((slotValue) => corrects(slotValue) && rowEmpty(slotValue))
            .filter((slotValue) => statusOf(slotValue) !== code);

        if (targets.length === 0) {
            toast.info('Tidak ada jam kosong yang perlu ditandai.');

            return;
        }

        setStatusEdits((current) => ({
            ...current,
            ...Object.fromEntries(
                targets.map((slotValue) => [slotValue, code]),
            ),
        }));
        setDirtySlots((current) => [
            ...current,
            ...targets.filter((slotValue) => !current.includes(slotValue)),
        ]);
    };

    /** The status of the hour: a picker in mode koreksi, else a tag when not OPS. */
    const slotStatusMark = (slotValue: string) => {
        if (forUnit) {
            return null;
        }

        const code = statusOf(slotValue);

        if (corrects(slotValue) && canWritePermission) {
            return (
                <Select
                    value={code ?? undefined}
                    onValueChange={(value) => setSlotStatus(slotValue, value)}
                >
                    <SelectTrigger
                        size="sm"
                        aria-label={`Status mesin jam ${slotValue}`}
                        className="mt-0.5 w-full gap-1 px-1.5 text-[10.5px] font-semibold data-[size=sm]:h-6"
                    >
                        <SelectValue placeholder="Status">{code}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        {machine_status.options.map((option) => (
                            <SelectItem key={option.code} value={option.code}>
                                {option.code} · {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            );
        }

        return code !== null && code !== 'OPS' ? (
            <MachineStatusBadge code={code} className="ml-1" />
        ) : null;
    };

    /** One cell across the empty hour of a machine not running: why it is empty. */
    const stoppedCell = (slotValue: string, span: number) => {
        const code = statusOf(slotValue) ?? '';

        return (
            <td
                colSpan={span}
                className={cn(
                    sheetTd,
                    'bg-muted/40 text-left text-[11px] text-muted-foreground',
                )}
            >
                {/* Stays in view next to JAM however wide the table scrolls. */}
                <span className="sticky left-24 inline-flex items-center gap-1.5 px-1">
                    <MachineStatusBadge code={code} />
                    {statusLabel(code)} · mesin tidak beroperasi
                </span>
            </td>
        );
    };

    /**
     * The TOTAL of the sheet for all mesin follows the loads typed in its hour;
     * a total typed by hand stays until one of those loads changes.
     */
    const withTotal = (values: Record<string, string>, key: string) => {
        const total = parameters.find((p) =>
            p.sum_of?.some((id) => `p_${id}` === key),
        );

        if (!total) {
            return values;
        }

        const loads = (total.sum_of ?? [])
            .map((id) => values[`p_${id}`] ?? '')
            .filter((value) => value !== '')
            .map(Number);
        const sum = loads.reduce((carry, load) => carry + load, 0);

        return Number.isFinite(sum)
            ? {
                  ...values,
                  [`p_${total.id}`]:
                      loads.length === 0 ? '' : String(Number(sum.toFixed(4))),
              }
            : values;
    };

    const setCell = (slotValue: string, key: string, value: string) => {
        setGrid((current) => ({
            ...current,
            [slotValue]: withTotal(
                { ...current[slotValue], [key]: value },
                key,
            ),
        }));
        setDirtySlots((current) =>
            current.includes(slotValue) ? current : [...current, slotValue],
        );
    };

    // Unsaved readings stay a draft on this device (user, 2026-12-16): the table
    // (Simpan) and the open hour dialog, per unit, mesin, tanggal and lembar.
    const draftEnabled = canWritePermission && operating && !isReview;
    const savedGrid = useMemo(
        () => ({ grid: gridOf(rows, parameters), dirtySlots: [] as string[] }),
        [rows, parameters],
    );
    const gridDraft = useInputDraft({
        key: `logsheet:${periodKey}`,
        value: { grid, dirtySlots },
        pristine: savedGrid,
        onRestore: (value) => {
            setGrid(value.grid);
            setDirtySlots(value.dirtySlots);
        },
        enabled: draftEnabled,
        dirty: dirtySlots.length > 0,
    });

    const saveGrid = () => {
        setSaving(true);
        setErrors({});
        router.post(
            logsheet.sheet().url,
            {
                unit_id: filters.unit_id,
                engine_id: filters.engine_id,
                ...(forUnit ? { gabungan: 1 } : {}),
                log_date: filters.log_date,
                lembar: active_sheet?.key ?? filters.lembar ?? null,
                shift: shift || operatorShift || null,
                sheet: Object.fromEntries(
                    dirtySlots.map((slotValue) => [slotValue, grid[slotValue]]),
                ),
                // Mode koreksi: every corrected hour is saved with its status mesin.
                ...(!forUnit && dirtySlots.some(corrects)
                    ? {
                          statuses: Object.fromEntries(
                              dirtySlots
                                  .filter(corrects)
                                  .map((slotValue) => [
                                      slotValue,
                                      statusOf(slotValue) ?? 'OPS',
                                  ]),
                          ),
                      }
                    : {}),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const props = page.props as unknown as Props;
                    setGrid(gridOf(props.rows, props.parameters));
                    setDirtySlots([]);
                    setStatusEdits({});
                    gridDraft.clear();
                },
                onError: (errs) => {
                    setErrors(errs);
                    showValidationErrors(errs);
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    const groups = useMemo<Group[]>(() => {
        const out: Group[] = [];

        for (const p of parameters) {
            const last = out[out.length - 1];

            if (
                last &&
                last.name === p.name &&
                last.group === (p.group_label ?? null)
            ) {
                last.members.push(p);
            } else {
                out.push({
                    name: p.name,
                    group: p.group_label ?? null,
                    members: [p],
                    hasSub: false,
                });
            }
        }

        for (const g of out) {
            g.hasSub = g.members.some((m) => m.sub_channel !== null);
        }

        return out;
    }, [parameters]);

    // Bearing Generator Temperatur is shown as its own block below the main
    // table (as in the Excel), not as an inline column.
    const BEARING = 'Bearing Generator Temperatur';
    const mainGroups = useMemo(
        () => groups.filter((g) => g.name !== BEARING),
        [groups],
    );
    const mainParameters = useMemo(
        () => parameters.filter((p) => p.name !== BEARING),
        [parameters],
    );
    const bearingParam = useMemo(
        () => parameters.find((p) => p.name === BEARING) ?? null,
        [parameters],
    );

    // Another jenis mesin (e.g. Mirrlees PLTD Poasia): its own grouped head + Normal / Alarm / Trip rows.
    const grouped = !!template && !template.flat_head;
    const head = useMemo(() => headerRows(parameters), [parameters]);
    const references = useMemo(() => referenceRows(parameters), [parameters]);
    const multiSheet = sheets.length > 1;
    // Hours past their time stay locked until a corrector (Super Admin, TL,
    // Koordinator Operasi, Project Leader) presses "Buka Akses Koreksi" (user, 2026-12-05).
    const isLocked = (slotValue: string) =>
        !correctionOpen && locked_slots.includes(slotValue);
    // The reviewer's desktop (user, 2027-01-01): all lembar under each other, or the one picked.
    const readsReview = isReview && !compact && !correcting;
    const showsAllSheets = readsReview && review_sheets.length > 0;
    const showsReviewSheets = readsReview && grouped && !forUnit;
    // Phone: a form with several lembar first shows the interval choice, then that lembar's hours.
    const choosingSheet = compact && multiSheet && !lembar_dipilih;
    // Logsheet Lokal 03 (MIN / MAX / RATA2) and CBM (MAX / MIN): live from what is typed.
    const summaries = useMemo(
        () => footerRows(active_sheet, parameters, grid),
        [active_sheet, parameters, grid],
    );

    const backToList = async () => {
        if (dirtySlots.length > 0 && !(await confirmDiscard())) {
            return;
        }

        router.get(logsheet.index().url, {
            ...(isUlMode && ul_scope?.service_unit_id
                ? { service_unit_id: ul_scope.service_unit_id }
                : { unit_id: filters.unit_id }),
            bulan: filters.log_date.slice(0, 7),
        });
    };

    const visit = async (
        patch: Omit<Partial<Props['filters']>, 'unit_id'> & {
            unit_id?: number | null;
        },
        onSuccess?: () => void,
    ) => {
        if (dirtySlots.length > 0 && !(await confirmDiscard())) {
            return;
        }

        const nextParams: Record<string, string | number | null | undefined> = {
            ...filters,
            ...(showsAllSheets ? { lembar: null } : {}),
            ...patch,
        };

        if (patch.unit_id === null) {
            delete nextParams.unit_id;
        }

        router.get(logsheet.index().url, nextParams, {
            preserveScroll: true,
            replace: true,
            onSuccess,
        });
    };

    // Build the form values for a given time slot from whatever is already saved
    // for that hour (empty when the hour has no data yet).
    const valuesForSlot = (slotValue: string): Record<string, string> => {
        const row = rows.find((r) => r.time_slot === slotValue);
        const next: Record<string, string> = {};

        for (const p of parameters) {
            next[`p_${p.id}`] = toStr(row?.values[`p_${p.id}`]);
        }

        return next;
    };

    // When the operator picks an hour in the dialog, load that hour's saved data.
    const selectSlot = (slotValue: string) => {
        setSlot(slotValue);
        setForm(valuesForSlot(slotValue));
    };

    const openFor = (row?: Row) => {
        const open = slots.filter((s) => !isLocked(s));
        const target =
            row?.time_slot ??
            open.find((s) => !rows.find((r) => r.time_slot === s)?.filled) ??
            open[0] ??
            '';
        setSlot(target);
        setForm(valuesForSlot(target));
        setOpen(true);
    };

    const save = () => {
        setSaving(true);
        router.post(
            logsheet.store().url,
            {
                unit_id: filters.unit_id,
                engine_id: filters.engine_id,
                ...(forUnit ? { gabungan: 1 } : {}),
                log_date: filters.log_date,
                lembar: active_sheet?.key ?? filters.lembar ?? null,
                shift:
                    (compact ? operatorShift : null) ||
                    shift ||
                    operatorShift ||
                    null,
                time_slot: slot,
                values: form,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    slotDraft.clear();
                },
                onError: (errs) => showValidationErrors(errs),
                onFinish: () => setSaving(false),
            },
        );
    };

    const savedSlot = useMemo(
        () => ({ slot, form: valuesForSlot(slot) }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [slot, rows, parameters],
    );
    const slotDraft = useInputDraft({
        key: `logsheet-jam:${periodKey}`,
        value: { slot, form },
        pristine: savedSlot,
        onRestore: (value) => {
            if (value === savedSlot) {
                setForm(valuesForSlot(slot));

                return;
            }

            setSlot(value.slot);
            setForm(value.form);
            setOpen(true);
        },
        enabled: draftEnabled,
        dirty: open && can_write && !isLocked(slot),
    });

    const noEngine = filters.engine_id === null && !forUnit;
    const runningMachines = machine_statuses.filter((m) => m.code === 'OPS');
    // OPS machines, plus stopped ones with a lembar still filled in that status.
    const canFill = (m: MachineDayStatus) =>
        m.code === 'OPS' || (m.fill_sheets?.length ?? 0) > 0;
    const fillableSheets = sheets.filter((s) =>
        (s.fill_statuses ?? []).includes(machine_status.code),
    );
    const selectedMachine =
        machine_statuses.find((m) => m.id === filters.engine_id) ?? null;
    // The last status entered stays in effect (user, 2026-12-23): on the desktop Langkah 1 only
    // comes up by itself while a machine was never marked. The phone always starts there, with
    // the last status picked already (user, 2026-12-25). "Ubah status" reopens it any time.
    const unpicked = machine_statuses.filter((m) => m.code === null).length;
    const statusStep =
        !isReview &&
        canWritePermission &&
        !noEngine &&
        machine_statuses.length > 0 &&
        (statusListOpen ||
            (status_required &&
                (unpicked > 0 || (compact && statusPassedKey !== statusKey))));
    // In mode koreksi the desktop table stays: its hours get their own status mesin.
    const stoppedHidden =
        !isReview &&
        canWritePermission &&
        !noEngine &&
        !operating &&
        (compact || !correctionOpen || locked_slots.length === 0);
    const formHidden = statusStep || stoppedHidden;
    const hasAnyFilledRow = rows.some((r) => r.filled);
    // A day without readings of a mesin that did not run is one line under the parameters.
    const emptyReviewDay =
        readsReview &&
        !forUnit &&
        !hasAnyFilledRow &&
        selectedMachine?.code !== 'OPS';
    // The phone keeps a short card instead of the empty hours; the desktop always shows every parameter.
    const reviewEmptyStopped =
        compact &&
        isReview &&
        !forUnit &&
        !correcting &&
        !showEmptyReviewTable &&
        selectedMachine?.code !== 'OPS' &&
        !hasAnyFilledRow;
    /** Langkah 2: open the readings of a running machine (the current one when it runs). */
    const openRunning = (list: MachineDayStatus[]) => {
        const running = list.filter(canFill);
        // Phone: a machine that runs comes before one on standby with a lembar still due.
        const first =
            (compact && running.find((m) => m.code === 'OPS')) || running[0];
        const target = running.find((m) => m.id === filters.engine_id) ?? first;

        setStatusListOpen(false);
        statusPassed.key = statusKey;
        setStatusPassedKey(statusKey);

        if (compact) {
            window.scrollTo({ top: 0 });
        }

        if (!target) {
            return;
        }

        const targetLembar =
            target.code === 'OPS' ? null : (target.fill_sheets?.[0] ?? null);

        if (
            target.id !== filters.engine_id ||
            (targetLembar !== null &&
                targetLembar !== (active_sheet?.key ?? null))
        ) {
            visit({
                engine_id: target.id,
                lembar: targetLembar,
            });
        }
    };
    // Operators get only the running machines (plus the open one); reviewers get every machine with its status.
    const machineOptions = isReview
        ? machine_statuses.length > 0
            ? machine_statuses.map((m) => {
                  const base = m.unit_name
                      ? `${m.unit_name} — ${m.name}`
                      : m.name;

                  return {
                      value: String(m.id),
                      label: m.code
                          ? `${base} (${m.code})`
                          : `${base} (Belum diisi)`,
                  };
              })
            : options.machines.map((m) => ({
                  value: String(m.id),
                  label: m.unit_name ? `${m.unit_name} — ${m.name}` : m.name,
              }))
        : canWritePermission && machine_statuses.length > 0
          ? machine_statuses
                .filter((m) => canFill(m) || m.id === filters.engine_id)
                .map((m) => ({
                    value: String(m.id),
                    label:
                        m.code && m.code !== 'OPS'
                            ? `${m.name} (${m.code})`
                            : m.name,
                }))
          : options.machines.map((m) => ({
                value: String(m.id),
                label: m.name,
            }));
    const [exportDialogOpen, setExportDialogOpen] = useState(false);
    const [exportInitialFormat, setExportInitialFormat] =
        useState<ExportFormat>('pdf');
    const openExport = (fmt: ExportFormat) => {
        setExportInitialFormat(fmt);
        setExportDialogOpen(true);
    };
    const engineName =
        (forUnit
            ? unit_sheet?.name
            : options.machines.find((m) => m.id === filters.engine_id)?.name) ??
        '';
    const unitName =
        options.units.find((u) => u.id === filters.unit_id)?.name ?? '';
    const scopeDisplayName = isUlMode ? (ul_scope?.name ?? unitName) : unitName;
    const selectMachine = (engineId: number) => {
        const target = machine_statuses.find((m) => m.id === engineId);
        const targetLembar =
            !isReview &&
            target &&
            target.code &&
            target.code !== 'OPS' &&
            (target.fill_sheets?.length ?? 0) > 0
                ? target.fill_sheets![0]
                : null;
        visit(
            {
                unit_id: target?.unit_id ?? filters.unit_id,
                engine_id: engineId,
                lembar: targetLembar,
            },
            () => {
                // A long list of mesin leaves the opened logsheet below the screen: bring it in view.
                const detail = document.getElementById('logsheet-mesin');

                if (
                    detail &&
                    detail.getBoundingClientRect().top >
                        window.innerHeight * 0.6
                ) {
                    detail.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start',
                    });
                }
            },
        );
    };
    const dateLabel = new Date(
        `${filters.log_date}T00:00:00`,
    ).toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
    const exportName =
        `Logsheet_${unitName}_${engineName}_${filters.log_date.replaceAll('-', '')}${multiSheet && active_sheet ? `_${active_sheet.name}` : ''}`.replace(
            /[\s#]+/g,
            '_',
        );

    /** Excel of the saved active sheet (quick single-sheet download). */
    const exportExcel = async () => {
        await downloadLogsheetWorkbook(
            {
                unit: unitName,
                engine: engineName,
                hariTanggal: dateLabel,
                shift: header.shift,
                operatorName: header.input_by_name,
                status: is_submitted ? 'Terkirim' : 'Draft',
                ...(forUnit
                    ? { unitSheet: unit_sheet }
                    : {
                          machineStatus: machine_status.code,
                          machineStatusLabel: machine_status.label,
                          machineStatusNote: machine_status.note,
                      }),
                parameters,
                rows,
                stats,
                grouped,
                templateName: template?.name,
                sheet: multiSheet ? active_sheet : null,
                summaries: footerRows(
                    active_sheet,
                    parameters,
                    gridOf(rows, parameters),
                ),
            },
            `${exportName}.xlsx`,
        );
    };
    /** Review: copy the logsheet as shown (merged headers, fills) to paste into Excel (user, 2026-12-11). */
    const copyToExcel = async () => {
        const tables = [
            ...document.querySelectorAll<HTMLTableElement>(
                'table[data-logsheet-copy]',
            ),
        ];
        const copied = await copyTablesToClipboard(tables, [
            `LOGSHEET ${engineName}${multiSheet && active_sheet && !showsReviewSheets ? ` — ${active_sheet.name}` : ''}`,
            `${unitName} · ${dateLabel}${header.shift ? ` · Shift ${header.shift}` : ''}`,
        ]);

        if (copied) {
            toast.success('Logsheet disalin. Tempel (Ctrl+V) di Excel.');
        } else {
            toast.error(
                tables.length === 0
                    ? 'Belum ada tabel logsheet untuk disalin.'
                    : 'Browser menolak akses clipboard. Gunakan Export Excel.',
            );
        }
    };
    const filledCount = (row: Row) =>
        parameters.filter((p) => toStr(row.values[`p_${p.id}`]) !== '').length;

    const dailyReview = (
        <LogsheetDailyReview
            review={daily_review}
            unitId={filters.unit_id}
            logDate={filters.log_date}
            unitName={isUlMode ? unitName : null}
        />
    );

    return (
        <>
            <Head
                title={
                    isReview ? 'Review Logsheet Operator' : 'Logsheet Operator'
                }
            />
            <div
                className={cn(
                    'flex flex-1 flex-col gap-4 p-4 md:p-6',
                    isReview && !compact && 'gap-2.5 p-3 md:px-5 md:py-3.5',
                    compact && 'gap-3 pb-28',
                )}
            >
                <InputDraftNotice draft={gridDraft} />
                {!compact && (
                    <SheetNav
                        bulan={filters.log_date.slice(0, 7)}
                        onBack={backToList}
                        onPrevious={() =>
                            visit({ log_date: addDays(filters.log_date, -1) })
                        }
                        onNext={
                            filters.log_date < todayWita()
                                ? () =>
                                      visit({
                                          log_date: addDays(
                                              filters.log_date,
                                              1,
                                          ),
                                      })
                                : null
                        }
                    />
                )}
                {!compact && isReview ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="mr-1 text-base font-bold tracking-tight text-foreground">
                                Review Logsheet Operator
                            </h1>
                            {isUlMode && ul_scope ? (
                                <Select
                                    value={String(
                                        ul_scope.service_unit_id ??
                                            ul_scope.service_units[0]?.id ??
                                            0,
                                    )}
                                    onValueChange={(value) =>
                                        visit({
                                            service_unit_id: Number(value),
                                            unit_id: null,
                                            engine_id: null,
                                            lembar: null,
                                        })
                                    }
                                >
                                    <SelectTrigger className="h-8 w-auto min-w-[160px] text-xs">
                                        <SelectValue placeholder="Pilih UL" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {ul_scope.service_units.map((su) => (
                                            <SelectItem
                                                key={su.id}
                                                value={String(su.id)}
                                            >
                                                {su.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : (
                                <Select
                                    value={String(filters.unit_id)}
                                    onValueChange={(value) =>
                                        visit({
                                            unit_id: Number(value),
                                            engine_id: null,
                                            lembar: null,
                                        })
                                    }
                                >
                                    <SelectTrigger className="h-8 w-auto min-w-[140px] text-xs">
                                        <SelectValue placeholder="Pilih Unit" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.units.map((u) => (
                                            <SelectItem
                                                key={u.id}
                                                value={String(u.id)}
                                            >
                                                {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            <Input
                                type="date"
                                aria-label="Hari/Tanggal"
                                value={filters.log_date}
                                onChange={(e) =>
                                    visit({ log_date: e.target.value })
                                }
                                className="h-8 w-[142px] text-xs"
                            />
                            {correcting && (
                                <Select
                                    value={shift}
                                    onValueChange={setShift}
                                    disabled={!can_write}
                                >
                                    <SelectTrigger className="h-8 w-24 text-xs">
                                        <SelectValue placeholder="Shift" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {shifts.map((s) => (
                                            <SelectItem key={s} value={s}>
                                                Shift {s}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </div>

                        {!noEngine && (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => openExport('pdf')}
                                    className="h-8 gap-1.5 text-xs"
                                >
                                    <FileDown className="size-3.5 text-rose-600" />
                                    Export PDF
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => openExport('excel')}
                                    className="h-8 gap-1.5 text-xs"
                                >
                                    <FileSpreadsheet className="size-3.5 text-emerald-600" />
                                    Export Excel
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={copyToExcel}
                                    title="Salin tabel logsheet (format sama) lalu tempel di Excel"
                                    className="h-8 gap-1.5 text-xs"
                                >
                                    <ClipboardCopy className="size-3.5 text-emerald-600" />
                                    Salin ke Excel
                                </Button>
                                {can_correct &&
                                    correcting &&
                                    dirtySlots.length > 0 && (
                                        <span className="px-1 text-xs font-medium text-amber-600">
                                            {dirtySlots.length} jam belum
                                            disimpan
                                        </span>
                                    )}
                                {correctionOpen && (
                                    <Button
                                        onClick={saveGrid}
                                        disabled={
                                            saving || dirtySlots.length === 0
                                        }
                                        size="sm"
                                        className="h-8 gap-1.5 text-xs"
                                    >
                                        <Save className="size-3.5" />
                                        {saving
                                            ? 'Menyimpan…'
                                            : 'Simpan Koreksi'}
                                    </Button>
                                )}
                                {can_correct && (
                                    <Button
                                        type="button"
                                        variant={
                                            correcting ? 'secondary' : 'outline'
                                        }
                                        size="sm"
                                        className="h-8 gap-1.5 text-xs"
                                        disabled={sharedCorrection.toggling}
                                        onClick={toggleCorrecting}
                                    >
                                        {correcting ? (
                                            <>
                                                <Lock className="size-3.5" />
                                                Tutup Mode Koreksi
                                            </>
                                        ) : (
                                            <>
                                                <LockOpen className="size-3.5" />
                                                {correction_mode.can_toggle
                                                    ? 'Buka Mode Koreksi Semua Unit'
                                                    : 'Buka Mode Koreksi'}
                                            </>
                                        )}
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                ) : !compact ? (
                    <PageHeader
                        title="Logsheet Operator"
                        description={
                            forUnit
                                ? `Satu lembar per hari untuk semua mesin, diisi setiap jam. TOTAL terisi sendiri dari beban mesin.${can_write ? ` Ketik langsung di tabel, lalu tekan Simpan. Jam yang sudah lewat lebih dari ${lockDurationLabel} terkunci.` : ''}`
                                : can_write
                                  ? `Pembacaan parameter mesin per jam. Satu lembar per mesin per hari. Ketik langsung di tabel, lalu tekan Simpan. Jam yang sudah lewat lebih dari ${lockDurationLabel} terkunci.`
                                  : 'Hasil inputan parameter mesin per jam dari operator. Satu lembar per mesin per hari (mode baca saja).'
                        }
                        actions={
                            can_write && !noEngine ? (
                                <div className="flex flex-wrap items-center gap-3">
                                    {errors.sheet && (
                                        <span className="text-[13px] text-destructive">
                                            {errors.sheet}
                                        </span>
                                    )}
                                    {dirtySlots.length > 0 && (
                                        <span className="text-[13px] text-amber-600">
                                            {dirtySlots.length} jam belum
                                            disimpan
                                        </span>
                                    )}
                                    <Button
                                        onClick={saveGrid}
                                        disabled={
                                            saving || dirtySlots.length === 0
                                        }
                                    >
                                        <Save className="size-4" />
                                        {saving ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </div>
                            ) : undefined
                        }
                    />
                ) : null}

                {unit_sheet && (
                    <LogsheetKindSwitch
                        sheet={unit_sheet}
                        onPick={(all) =>
                            visit({
                                gabungan: all ? 1 : undefined,
                                lembar: null,
                            })
                        }
                        className="w-full md:w-fit"
                    />
                )}

                {!noEngine && !compact && !isReview && (
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => openExport('pdf')}
                                title="Export PDF (1 lembar, gabungan 1 hari semua mesin, atau per periode)"
                                className="gap-1.5"
                            >
                                <FileDown className="size-4 text-rose-600" />
                                Export PDF
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => openExport('excel')}
                                title="Export Excel (1 lembar, gabungan 1 hari semua mesin, atau per periode)"
                                className="gap-1.5"
                            >
                                <FileSpreadsheet className="size-4 text-emerald-600" />
                                Export Excel
                            </Button>
                        </div>
                        {(header.input_by_name ||
                            header.updated_at ||
                            header.shift) && (
                            <p className="text-xs text-muted-foreground">
                                {header.shift && (
                                    <span className="font-medium text-foreground">
                                        Shift {header.shift}
                                    </span>
                                )}
                                {header.shift &&
                                    (header.input_by_name ||
                                        header.updated_at) &&
                                    ' · '}
                                {header.input_by_name && (
                                    <>
                                        Terakhir diperbarui oleh{' '}
                                        <span className="font-medium text-foreground">
                                            {header.input_by_name}
                                        </span>
                                    </>
                                )}
                                {header.updated_at &&
                                    ` · ${header.updated_at} WITA`}
                            </p>
                        )}
                    </div>
                )}

                {compact ? (
                    <div className="flex flex-col gap-2">
                        <div
                            className={cn(
                                'grid gap-2',
                                isUlMode || options.units.length > 1
                                    ? 'grid-cols-1 sm:grid-cols-3'
                                    : statusStep || forUnit
                                      ? 'grid-cols-1'
                                      : 'grid-cols-2',
                            )}
                        >
                            {isUlMode && ul_scope ? (
                                <OperasiSelect
                                    label="Unit Layanan (UL)"
                                    value={String(
                                        ul_scope.service_unit_id ??
                                            ul_scope.service_units[0]?.id ??
                                            0,
                                    )}
                                    onChange={(value) =>
                                        visit({
                                            service_unit_id: Number(value),
                                            unit_id: null,
                                            engine_id: null,
                                            lembar: null,
                                        })
                                    }
                                    options={ul_scope.service_units.map(
                                        (su) => ({
                                            value: String(su.id),
                                            label: su.name,
                                        }),
                                    )}
                                    className="w-full"
                                />
                            ) : (
                                options.units.length > 1 && (
                                    <OperasiSelect
                                        label="Unit"
                                        value={String(filters.unit_id)}
                                        onChange={(value) =>
                                            visit({
                                                unit_id: Number(value),
                                                engine_id: null,
                                                lembar: null,
                                            })
                                        }
                                        options={options.units.map((u) => ({
                                            value: String(u.id),
                                            label: u.name,
                                        }))}
                                        className="w-full"
                                    />
                                )
                            )}
                            {!statusStep && !forUnit && (
                                <OperasiSelect
                                    label="Mesin"
                                    value={
                                        filters.engine_id
                                            ? String(filters.engine_id)
                                            : ''
                                    }
                                    onChange={(value) =>
                                        selectMachine(Number(value))
                                    }
                                    options={machineOptions}
                                    className="w-full"
                                />
                            )}
                            <label className="flex flex-col gap-1 text-[13px]">
                                <span className="text-muted-foreground">
                                    Tanggal
                                </span>
                                <Input
                                    type="date"
                                    value={filters.log_date}
                                    onChange={(e) =>
                                        visit({ log_date: e.target.value })
                                    }
                                    className="w-full"
                                />
                            </label>
                        </div>
                        {!noEngine && !statusStep && (
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => openExport('pdf')}
                                        className="h-8 gap-1.5 text-xs"
                                    >
                                        <FileDown className="size-3.5 text-rose-600" />
                                        PDF
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => openExport('excel')}
                                        className="h-8 gap-1.5 text-xs"
                                    >
                                        <FileSpreadsheet className="size-3.5 text-emerald-600" />
                                        Excel
                                    </Button>
                                </div>
                                {(header.shift || header.input_by_name) && (
                                    <span className="text-[11px] text-muted-foreground">
                                        {header.shift
                                            ? `Shift ${header.shift}`
                                            : ''}
                                        {header.shift && header.input_by_name
                                            ? ' · '
                                            : ''}
                                        {header.input_by_name ?? ''}
                                        {header.updated_at
                                            ? ` (${header.updated_at})`
                                            : ''}
                                    </span>
                                )}
                            </div>
                        )}
                    </div>
                ) : !isReview ? (
                    <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                        <OperasiSelect
                            label="Unit"
                            value={String(filters.unit_id)}
                            onChange={(value) =>
                                visit({
                                    unit_id: Number(value),
                                    engine_id: null,
                                    lembar: null,
                                })
                            }
                            options={options.units.map((u) => ({
                                value: String(u.id),
                                label: u.name,
                            }))}
                            className={compact ? 'w-full' : undefined}
                        />
                        {!statusStep && !forUnit && (
                            <OperasiSelect
                                label="Mesin"
                                value={
                                    filters.engine_id
                                        ? String(filters.engine_id)
                                        : ''
                                }
                                onChange={(value) =>
                                    selectMachine(Number(value))
                                }
                                options={machineOptions}
                                className={compact ? 'w-full' : undefined}
                            />
                        )}
                        <label className="flex flex-col gap-1 text-[13px]">
                            <span className="text-muted-foreground">
                                Hari/Tanggal
                            </span>
                            <Input
                                type="date"
                                value={filters.log_date}
                                onChange={(e) =>
                                    visit({ log_date: e.target.value })
                                }
                                className={compact ? 'w-full' : 'w-40'}
                            />
                        </label>
                        {(!isReview || correcting) && (
                            <label className="flex flex-col gap-1 text-[13px]">
                                <span className="text-muted-foreground">
                                    Shift
                                </span>
                                <Select
                                    value={shift}
                                    onValueChange={setShift}
                                    disabled={!can_write}
                                >
                                    <SelectTrigger
                                        className={compact ? 'w-full' : 'w-28'}
                                    >
                                        <SelectValue placeholder="Pilih" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {shifts.map((s) => (
                                            <SelectItem key={s} value={s}>
                                                Shift {s}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </label>
                        )}
                    </div>
                ) : null}

                {/* The desktop has this as its own list page (LogsheetMonthList). */}
                {compact && isReview && review_table && (
                    <LogsheetApprovalTable
                        table={review_table}
                        unitId={filters.unit_id}
                        unitName={scopeDisplayName}
                        selectedDate={filters.log_date}
                        onSelectDate={(date) =>
                            visit({ log_date: date, lembar: null })
                        }
                    />
                )}

                {/* The review is of the unit's whole day, so it stands above the mesin. */}
                {!compact && isReview && dailyReview}

                {isReview && machine_statuses.length > 0 && (
                    <LogsheetReviewPanel
                        machines={machine_statuses}
                        selectedEngineId={filters.engine_id}
                        dateLabel={dateLabel}
                        unitName={scopeDisplayName}
                        compact={compact}
                        ulMode={isUlMode}
                        onSelectMachine={(engineId) => {
                            if (engineId !== filters.engine_id) {
                                selectMachine(engineId);
                            }
                        }}
                    />
                )}

                {!compact && isReview && !noEngine && (
                    <LogsheetReviewDetail
                        title={engineName}
                        unitName={isUlMode ? selectedMachine?.unit_name : null}
                        // The page's own sheet already names its form.
                        formName={
                            showsReviewSheets || !grouped
                                ? template?.name
                                : null
                        }
                        status={
                            forUnit
                                ? {
                                      code: null,
                                      label: 'Satu lembar untuk semua mesin',
                                  }
                                : {
                                      code: selectedMachine?.code ?? null,
                                      label:
                                          selectedMachine?.label ??
                                          'Belum ada status pada tanggal ini',
                                  }
                        }
                        note={
                            forUnit
                                ? undefined
                                : selectedMachine?.note || machine_status.note
                        }
                        facts={[
                            ...stats.map(({ label, value, unit }) => ({
                                label,
                                value,
                                unit,
                            })),
                            { label: 'Shift', value: header.shift || '—' },
                            {
                                label: 'Diisi Oleh',
                                value: header.input_by_name || '—',
                            },
                            {
                                label: 'Terakhir Diubah',
                                value: header.updated_at
                                    ? `${header.updated_at} WITA`
                                    : '—',
                            },
                        ]}
                        sheets={sheets}
                        activeSheet={
                            showsAllSheets ? null : (active_sheet?.key ?? null)
                        }
                        allSheets={!correcting}
                        onSelectSheet={(key) => visit({ lembar: key })}
                    >
                        {correcting && can_correct && !forUnit ? (
                            <MachineStatusBar
                                status={machine_status}
                                canChange={canWritePermission}
                                target={{
                                    unit_id: filters.unit_id,
                                    engine_id: filters.engine_id,
                                    log_date: filters.log_date,
                                }}
                                multiSheet={multiSheet}
                            />
                        ) : null}
                    </LogsheetReviewDetail>
                )}

                {compact && isReview && !noEngine && (
                    <div className="flex flex-col gap-2 rounded-lg border border-border bg-card px-3 py-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <div className="flex min-w-0 flex-wrap items-center gap-x-2.5 gap-y-1">
                                <h3 className="text-sm font-bold text-foreground">
                                    {engineName}
                                </h3>
                                {isUlMode && selectedMachine?.unit_name && (
                                    <span className="inline-flex items-center rounded border border-border bg-muted/60 px-1.5 py-px text-[10.5px] font-medium text-muted-foreground">
                                        {selectedMachine.unit_name}
                                    </span>
                                )}
                                {forUnit ? null : selectedMachine?.code ? (
                                    <MachineStatusBadge
                                        code={selectedMachine.code}
                                    />
                                ) : (
                                    <span className="inline-flex items-center rounded border border-border bg-muted px-1.5 py-px text-[10.5px] font-semibold text-muted-foreground">
                                        Belum diisi
                                    </span>
                                )}
                                <span className="text-xs text-muted-foreground">
                                    {forUnit
                                        ? 'Satu lembar untuk semua mesin'
                                        : selectedMachine?.code
                                          ? selectedMachine.label
                                          : 'Belum ada status pada tanggal ini'}
                                </span>
                                {(header.shift || header.input_by_name) && (
                                    <span className="text-xs text-muted-foreground">
                                        ·{' '}
                                        {header.shift && (
                                            <>
                                                Shift{' '}
                                                <b className="text-foreground">
                                                    {header.shift}
                                                </b>
                                                {header.input_by_name
                                                    ? ' · '
                                                    : ''}
                                            </>
                                        )}
                                        {header.input_by_name && (
                                            <>
                                                <b className="text-foreground">
                                                    {header.input_by_name}
                                                </b>
                                                {header.updated_at &&
                                                    ` (${header.updated_at} WITA)`}
                                            </>
                                        )}
                                    </span>
                                )}
                                {!forUnit &&
                                    (selectedMachine?.note ||
                                        machine_status.note) && (
                                        <span className="rounded bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-300">
                                            Catatan:{' '}
                                            {selectedMachine?.note ||
                                                machine_status.note}
                                        </span>
                                    )}
                            </div>

                            <div className="flex flex-wrap items-center gap-1.5">
                                {!formHidden &&
                                    !reviewEmptyStopped &&
                                    stats.map((stat) => (
                                        <div
                                            key={stat.label}
                                            title={stat.hint}
                                            className="flex items-baseline gap-1.5 rounded border border-border/80 bg-muted/40 px-2 py-1 text-xs"
                                        >
                                            <span className="text-[10px] font-medium tracking-wide text-muted-foreground uppercase">
                                                {stat.label}
                                            </span>
                                            <span className="font-bold text-foreground tabular-nums">
                                                {stat.value}
                                            </span>
                                            {stat.unit && (
                                                <span className="text-[10px] text-muted-foreground">
                                                    {stat.unit}
                                                </span>
                                            )}
                                        </div>
                                    ))}
                                {can_correct && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            correcting ? 'secondary' : 'outline'
                                        }
                                        className="h-7 gap-1.5 text-xs"
                                        disabled={sharedCorrection.toggling}
                                        onClick={toggleCorrecting}
                                    >
                                        {correcting ? (
                                            <>
                                                <Lock className="size-3.5" />
                                                Tutup Koreksi
                                            </>
                                        ) : (
                                            <>
                                                <LockOpen className="size-3.5" />
                                                {correction_mode.can_toggle
                                                    ? 'Mode Koreksi Semua Unit'
                                                    : 'Mode Koreksi'}
                                            </>
                                        )}
                                    </Button>
                                )}
                            </div>
                        </div>

                        {correcting && can_correct && !forUnit && (
                            <MachineStatusBar
                                status={machine_status}
                                canChange={canWritePermission}
                                target={{
                                    unit_id: filters.unit_id,
                                    engine_id: filters.engine_id,
                                    log_date: filters.log_date,
                                }}
                                multiSheet={multiSheet}
                                compact={compact}
                            />
                        )}
                    </div>
                )}

                {openForAll && !noEngine && (
                    <CorrectionNotice
                        mode={correction_mode}
                        fills={!isReview}
                    />
                )}

                {(compact || !isReview) && dailyReview}

                {statusStep && (
                    <MachineStatusStep
                        key={`${filters.unit_id}|${filters.log_date}`}
                        machines={machine_statuses}
                        options={machine_status.options}
                        unitId={filters.unit_id}
                        logDate={filters.log_date}
                        dateLabel={dateLabel}
                        compact={compact}
                        onSaved={(fresh) => {
                            if (fresh.length > 0) {
                                openRunning(fresh);
                            }
                        }}
                        onClose={
                            (statusListOpen || compact) && unpicked === 0
                                ? () => openRunning(machine_statuses)
                                : undefined
                        }
                    />
                )}

                {!isReview &&
                    !compact &&
                    canWritePermission &&
                    !noEngine &&
                    !statusStep &&
                    machine_statuses.length > 1 && (
                        <button
                            type="button"
                            onClick={() => setStatusListOpen(true)}
                            className="flex items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2 text-left text-[12.5px] transition hover:bg-muted/50"
                        >
                            <span className="text-muted-foreground">
                                Status semua mesin:{' '}
                                <b className="text-foreground">
                                    {runningMachines.length} OPS
                                </b>{' '}
                                dari {machine_statuses.length} mesin. Status
                                terakhir berlaku sampai diubah.
                            </span>
                            <span className="font-medium text-primary">
                                Ubah status
                            </span>
                        </button>
                    )}

                {!isReview && !noEngine && !statusStep && !forUnit && (
                    <MachineStatusBar
                        status={machine_status}
                        canChange={canWritePermission}
                        target={{
                            unit_id: filters.unit_id,
                            engine_id: filters.engine_id,
                            log_date: filters.log_date,
                        }}
                        multiSheet={multiSheet}
                        compact={compact}
                        fillableSheetNames={fillableSheets.map((s) => s.name)}
                        activeSheetFillable={operating}
                        onEdit={
                            compact &&
                            canWritePermission &&
                            machine_statuses.length > 0
                                ? () => {
                                      setStatusListOpen(true);
                                      window.scrollTo({ top: 0 });
                                  }
                                : undefined
                        }
                        summary={
                            machine_statuses.length > 1
                                ? `${runningMachines.length} dari ${machine_statuses.length} mesin OPS`
                                : undefined
                        }
                    />
                )}

                {stoppedHidden && !statusStep && (
                    <div className="flex flex-col items-center gap-2 rounded-md border border-dashed border-amber-500/50 bg-amber-500/5 p-6 text-center">
                        <MachineStatusBadge code={machine_status.code} />
                        <p className="text-[13.5px] font-medium text-foreground">
                            {engineName} tidak beroperasi (
                            {machine_status.label}) — input logsheet tidak
                            ditampilkan.
                        </p>
                        <p className="text-[12.5px] text-muted-foreground">
                            {compact ? (
                                <>
                                    Tekan <b>Ubah status</b> di atas bila mesin
                                    beroperasi kembali.
                                </>
                            ) : (
                                <>
                                    Pilih <b>OPS</b> pada Status Mesin di atas
                                    bila mesin beroperasi kembali.
                                </>
                            )}
                        </p>
                        {fillableSheets.length > 0 && (
                            <div className="mt-1 flex flex-wrap justify-center gap-2">
                                {fillableSheets.map((s) => (
                                    <Button
                                        key={s.key}
                                        size="sm"
                                        onClick={() => visit({ lembar: s.key })}
                                    >
                                        Isi {s.name} (tetap diisi saat{' '}
                                        {machine_status.code})
                                    </Button>
                                ))}
                            </div>
                        )}
                        {runningMachines.length > 0 && (
                            <div className="mt-1 flex flex-wrap justify-center gap-2">
                                {runningMachines.map((m) => (
                                    <Button
                                        key={m.id}
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            visit({
                                                engine_id: m.id,
                                                lembar: null,
                                            })
                                        }
                                    >
                                        Isi logsheet {m.name}
                                    </Button>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {!isReview &&
                    !noEngine &&
                    !formHidden &&
                    !reviewEmptyStopped &&
                    !compact &&
                    stats.length > 0 && (
                        <div
                            className={
                                compact
                                    ? 'grid grid-cols-2 gap-3'
                                    : forUnit
                                      ? 'grid gap-4 sm:grid-cols-3'
                                      : 'grid gap-4 sm:grid-cols-2 lg:grid-cols-4'
                            }
                        >
                            {stats.map((stat) => (
                                <SummaryCard
                                    key={stat.label}
                                    label={stat.label}
                                    value={stat.value}
                                    unit={stat.unit}
                                    hint={stat.hint}
                                />
                            ))}
                        </div>
                    )}

                {!isReview &&
                    !noEngine &&
                    !formHidden &&
                    can_correct &&
                    !openForAll &&
                    locked_slots.length > 0 && (
                        <div
                            className={cn(
                                'flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2 text-[12.5px]',
                                correcting
                                    ? 'border-amber-500/40 bg-amber-500/10 text-amber-800 dark:text-amber-300'
                                    : 'border-border bg-muted/40 text-muted-foreground',
                            )}
                        >
                            <span className="flex items-center gap-2">
                                {correcting ? (
                                    <LockOpen className="size-4 shrink-0" />
                                ) : (
                                    <Lock className="size-4 shrink-0" />
                                )}
                                {correcting
                                    ? `Mode koreksi aktif: ${locked_slots.length} jam yang sudah terkunci dapat diubah. Tekan Simpan setelah mengoreksi.`
                                    : `${locked_slots.length} jam sudah terkunci (lewat ${lockDurationLabel}). Anda dapat membuka aksesnya untuk koreksi.`}
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant={correcting ? 'outline' : 'default'}
                                className={cn('gap-1.5', compact && 'w-full')}
                                onClick={toggleCorrecting}
                            >
                                {correcting ? (
                                    <>
                                        <Lock className="size-3.5" />
                                        Kunci Kembali
                                    </>
                                ) : (
                                    <>
                                        <LockOpen className="size-3.5" />
                                        Buka Akses Koreksi
                                    </>
                                )}
                            </Button>
                        </div>
                    )}

                {correctionOpen &&
                    (can_correct || locked_slots.length > 0) &&
                    canWritePermission &&
                    !noEngine &&
                    !forUnit &&
                    !formHidden &&
                    !compact && (
                        <div className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-muted/30 px-3 py-2 text-[12px] text-muted-foreground">
                            <span>
                                Ubah status mesin per jam di kolom JAM. Jam
                                tanpa isian saat mesin tidak beroperasi diberi
                                keterangan statusnya.
                            </span>
                            <span className="ml-auto flex items-center gap-2">
                                Jam kosong ditandai
                                <Select
                                    value={bulkStatus}
                                    onValueChange={setBulkStatus}
                                >
                                    <SelectTrigger
                                        size="sm"
                                        aria-label="Status untuk jam kosong"
                                        className="w-[210px] text-xs"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {machine_status.options.map(
                                            (option) => (
                                                <SelectItem
                                                    key={option.code}
                                                    value={option.code}
                                                >
                                                    {option.code} ·{' '}
                                                    {option.label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    className="h-8 text-xs"
                                    onClick={() => markEmptyHours(bulkStatus)}
                                >
                                    Terapkan
                                </Button>
                            </span>
                        </div>
                    )}

                {!isReview &&
                    !noEngine &&
                    !formHidden &&
                    multiSheet &&
                    !compact && (
                        <div
                            className="flex flex-wrap gap-2"
                            role="tablist"
                            aria-label="Lembar logsheet"
                        >
                            {sheets.map((sheet) => {
                                const selected =
                                    sheet.key === active_sheet?.key;
                                const sheetAllowed =
                                    machine_status.code === 'OPS' ||
                                    (sheet.fill_statuses ?? []).includes(
                                        machine_status.code,
                                    );

                                return (
                                    <button
                                        key={sheet.key}
                                        type="button"
                                        role="tab"
                                        aria-selected={selected}
                                        onClick={() =>
                                            !selected &&
                                            visit({ lembar: sheet.key })
                                        }
                                        className={cn(
                                            'flex min-w-0 shrink-0 flex-col items-start rounded-lg border px-3 py-2 text-left transition',
                                            selected
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary/30'
                                                : 'border-border bg-card hover:bg-muted/50',
                                        )}
                                    >
                                        <span
                                            className={cn(
                                                'text-[13px] font-semibold whitespace-nowrap',
                                                selected
                                                    ? 'text-primary'
                                                    : 'text-foreground',
                                            )}
                                        >
                                            {sheet.name}
                                        </span>
                                        {sheet.interval && (
                                            <span className="text-[11px] whitespace-nowrap text-muted-foreground">
                                                {sheet.interval}
                                            </span>
                                        )}
                                        {!sheetAllowed && (
                                            <MachineStatusBadge
                                                code={machine_status.code}
                                                className="mt-1"
                                            />
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    )}

                {formHidden ? null : noEngine ? (
                    <div className="rounded-md border border-dashed border-border p-8 text-center text-sm text-muted-foreground">
                        Unit ini belum punya mesin aktif.
                    </div>
                ) : reviewEmptyStopped ? (
                    <div className="flex flex-col items-center gap-2.5 rounded-lg border border-dashed border-amber-500/40 bg-amber-500/5 p-6 text-center">
                        <PowerOff className="size-6 text-amber-600" />
                        {selectedMachine?.code ? (
                            <MachineStatusBadge code={selectedMachine.code} />
                        ) : null}
                        <p className="text-sm font-semibold text-foreground">
                            {engineName}:{' '}
                            {selectedMachine?.code === null
                                ? 'Belum ada inputan status maupun pembacaan logsheet.'
                                : `Mesin tidak beroperasi (${selectedMachine?.label ?? machine_status.label}).`}
                        </p>
                        {(selectedMachine?.note || machine_status.note) && (
                            <p className="max-w-xl text-xs text-muted-foreground">
                                Alasan / Catatan:{' '}
                                <span className="font-medium text-foreground">
                                    {selectedMachine?.note ||
                                        machine_status.note}
                                </span>
                            </p>
                        )}
                        <div className="mt-1 flex flex-wrap justify-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="gap-1.5"
                                onClick={() => setShowEmptyReviewTable(true)}
                            >
                                <Eye className="size-3.5" />
                                Tampilkan tabel logsheet
                            </Button>
                        </div>
                    </div>
                ) : choosingSheet ? (
                    <div className="flex flex-col gap-2">
                        <p className="text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                            Pilih Lembar Logsheet
                        </p>
                        {sheets.map((sheet) => {
                            const done =
                                (sheet.total ?? 0) > 0 &&
                                sheet.filled === sheet.total;
                            const sheetAllowed =
                                machine_status.code === 'OPS' ||
                                (sheet.fill_statuses ?? []).includes(
                                    machine_status.code,
                                );

                            return (
                                <button
                                    key={sheet.key}
                                    type="button"
                                    onClick={() => visit({ lembar: sheet.key })}
                                    className="list-rise flex items-center gap-3 rounded-xl border border-border bg-card p-4 text-left transition active:scale-[0.98]"
                                >
                                    <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                        <Clock className="size-5" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-[15px] font-semibold">
                                            {sheet.interval ?? sheet.name}
                                        </span>
                                        <span className="block truncate text-[12px] text-muted-foreground">
                                            {sheet.interval ? sheet.name : ''}
                                        </span>
                                    </span>
                                    {!sheetAllowed && (
                                        <MachineStatusBadge
                                            code={machine_status.code}
                                            className="shrink-0"
                                        />
                                    )}
                                    <span
                                        className={cn(
                                            'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums',
                                            done
                                                ? 'bg-emerald-600/10 text-emerald-700 dark:text-emerald-400'
                                                : 'bg-muted text-muted-foreground',
                                        )}
                                    >
                                        {sheet.filled ?? 0}/{sheet.total ?? 0}{' '}
                                        jam
                                    </span>
                                    <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                </button>
                            );
                        })}
                    </div>
                ) : compact ? (
                    <div className="flex flex-col gap-2">
                        {multiSheet && active_sheet && (
                            <div className="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/5 p-3">
                                <Clock className="size-5 shrink-0 text-primary" />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-[14px] font-semibold">
                                        {active_sheet.interval ??
                                            active_sheet.name}
                                    </span>
                                    <span className="block truncate text-[12px] text-muted-foreground">
                                        {active_sheet.interval
                                            ? active_sheet.name
                                            : ''}
                                    </span>
                                </span>
                                {(machine_status.code === 'OPS' ||
                                    fillableSheets.length > 1) && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => visit({ lembar: null })}
                                    >
                                        Ganti
                                    </Button>
                                )}
                            </div>
                        )}
                        <div className="flex flex-wrap items-center justify-between gap-1 text-[12px] font-semibold tracking-wide text-muted-foreground uppercase">
                            <span>Jam Pembacaan</span>
                            <div className="flex items-center gap-2 normal-case">
                                {!can_write && (
                                    <span className="font-normal text-muted-foreground">
                                        Ketuk jam terisi untuk melihat detail
                                    </span>
                                )}
                                <span className="rounded-full bg-emerald-600/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                    {rows.filter((r) => r.filled).length}/
                                    {rows.length} jam terisi
                                </span>
                            </div>
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            {rows.map((row) => {
                                const filled = filledCount(row);
                                const slotLocked = isLocked(row.time_slot);
                                // An empty hour of a machine not running shows its status, not "belum diisi".
                                const stoppedCode =
                                    !row.filled && !slotRuns(row.time_slot)
                                        ? statusOf(row.time_slot)
                                        : null;
                                const tileDisabled =
                                    !row.filled &&
                                    (!can_write ||
                                        slotLocked ||
                                        stoppedCode !== null);

                                return (
                                    <button
                                        key={row.time_slot}
                                        type="button"
                                        disabled={tileDisabled}
                                        onClick={() => openFor(row)}
                                        className={cn(
                                            'list-rise relative flex items-center gap-2.5 rounded-xl border p-3 text-left transition active:scale-[0.98] disabled:cursor-default disabled:active:scale-100',
                                            row.filled
                                                ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-950/40'
                                                : 'border-border bg-card',
                                            slotLocked &&
                                                !row.filled &&
                                                'bg-muted/60 opacity-70',
                                            !can_write &&
                                                !row.filled &&
                                                'opacity-60',
                                        )}
                                    >
                                        {isLocked(row.time_slot) &&
                                        !row.filled ? (
                                            <Lock className="size-5 shrink-0 text-muted-foreground" />
                                        ) : row.filled ? (
                                            <CheckCircle2 className="size-6 shrink-0 fill-emerald-600 text-white" />
                                        ) : (
                                            <Circle className="size-6 shrink-0 text-muted-foreground/40" />
                                        )}
                                        <span className="min-w-0">
                                            <span
                                                className={cn(
                                                    'block text-[15px] font-semibold tabular-nums',
                                                    row.filled
                                                        ? 'text-emerald-800 dark:text-emerald-300'
                                                        : 'text-foreground',
                                                )}
                                            >
                                                {row.time_slot}
                                            </span>
                                            <span
                                                className={cn(
                                                    'block text-[11px]',
                                                    row.filled
                                                        ? 'font-medium text-emerald-700 dark:text-emerald-400'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {row.filled
                                                    ? `Sudah diisi · ${filled}/${parameters.length}`
                                                    : stoppedCode !== null
                                                      ? `${stoppedCode} · mesin tidak beroperasi`
                                                      : isLocked(row.time_slot)
                                                        ? 'Terkunci · lewat jam'
                                                        : 'Belum diisi'}
                                                {row.filled &&
                                                isLocked(row.time_slot)
                                                    ? ' · terkunci'
                                                    : ''}
                                            </span>
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                ) : showsReviewSheets && active_sheet ? (
                    <LogsheetReviewSheets
                        sheets={
                            showsAllSheets
                                ? review_sheets
                                : [
                                      {
                                          ...active_sheet,
                                          parameters,
                                          rows,
                                          slot_status_at,
                                      },
                                  ]
                        }
                        statusLabel={statusLabel}
                    />
                ) : grouped ? (
                    <div className="overflow-x-auto rounded-md border border-border bg-card">
                        <div className="border-b border-border px-3 py-1.5 text-[12px] text-muted-foreground">
                            Form logsheet:{' '}
                            <span className="font-medium text-foreground">
                                {template?.name}
                            </span>
                            {multiSheet && active_sheet && (
                                <>
                                    {' · '}
                                    <span className="font-medium text-foreground">
                                        {active_sheet.name}
                                    </span>
                                    {active_sheet.interval
                                        ? ` (${active_sheet.interval})`
                                        : ''}
                                </>
                            )}
                        </div>
                        <table
                            data-logsheet-copy
                            className="w-full border-collapse border-2 border-black text-center text-xs dark:border-white"
                        >
                            <thead>
                                {head.map((cells, level) => (
                                    <tr key={level}>
                                        {level === 0 && (
                                            <th
                                                rowSpan={head.length + 1}
                                                className={cn(
                                                    sheetTh,
                                                    sheetJamTh,
                                                    'sticky left-0 z-20 w-16 min-w-16',
                                                )}
                                            >
                                                JAM
                                            </th>
                                        )}
                                        {cells.map((cell, i) => (
                                            <th
                                                key={`${level}-${i}`}
                                                colSpan={cell.colspan}
                                                rowSpan={cell.rowspan}
                                                className={cn(
                                                    sheetTh,
                                                    level > 0 && sheetSubTh,
                                                    cell.colspan === 1
                                                        ? 'min-w-14'
                                                        : '',
                                                    // Its 19 columns fit a 1366 px laptop.
                                                    forUnit && 'min-w-0 px-0.5',
                                                )}
                                            >
                                                {cell.label}
                                            </th>
                                        ))}
                                    </tr>
                                ))}
                                <tr>
                                    {parameters.map((p) => (
                                        <th
                                            key={p.id}
                                            className={cn(
                                                sheetTh,
                                                sheetSubTh,
                                                'font-medium normal-case',
                                            )}
                                        >
                                            {p.unit_of_measure ?? '–'}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {references.map((reference) => (
                                    <tr
                                        key={reference.field}
                                        className="bg-muted/60"
                                    >
                                        <td
                                            className={cn(
                                                sheetTd,
                                                'sticky left-0 z-10 bg-muted text-[10px] font-semibold whitespace-nowrap uppercase',
                                            )}
                                        >
                                            {reference.label}
                                        </td>
                                        {referenceCells(
                                            parameters,
                                            reference.field,
                                        ).map((cell, i) => (
                                            <td
                                                key={i}
                                                colSpan={cell.colspan}
                                                className={cn(
                                                    sheetTd,
                                                    'text-[11px] font-medium text-muted-foreground',
                                                    cell.colspan > 1
                                                        ? 'text-center whitespace-normal'
                                                        : 'whitespace-nowrap',
                                                )}
                                            >
                                                {cell.value}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                                {rows.map((row) => {
                                    const filledNow = Object.values(
                                        grid[row.time_slot] ?? {},
                                    ).some((value) => value !== '');

                                    return (
                                        <tr
                                            key={row.time_slot}
                                            className="group hover:bg-muted/40"
                                        >
                                            <td
                                                className={cn(
                                                    sheetTd,
                                                    'sticky left-0 z-10 font-semibold tabular-nums',
                                                    filledNow
                                                        ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                        : 'bg-amber-50 dark:bg-card',
                                                )}
                                            >
                                                {row.time_slot}
                                                {slotStatusMark(row.time_slot)}
                                                {dirtySlots.includes(
                                                    row.time_slot,
                                                ) && (
                                                    <span className="ml-0.5 text-amber-600">
                                                        •
                                                    </span>
                                                )}
                                                {isLocked(row.time_slot) && (
                                                    <Lock
                                                        className="ml-0.5 inline size-3 text-muted-foreground"
                                                        aria-label="Terkunci"
                                                    />
                                                )}
                                            </td>
                                            {!slotRuns(row.time_slot) &&
                                            rowEmpty(row.time_slot)
                                                ? stoppedCell(
                                                      row.time_slot,
                                                      parameters.length,
                                                  )
                                                : parameters.map((p) => {
                                                      const key = `p_${p.id}`;
                                                      const error =
                                                          errors[
                                                              `sheet.${row.time_slot}.${key}`
                                                          ];

                                                      return (
                                                          <td
                                                              key={p.id}
                                                              className={cn(
                                                                  sheetTd,
                                                                  'p-0',
                                                                  error &&
                                                                      'bg-destructive/10',
                                                                  isLocked(
                                                                      row.time_slot,
                                                                  ) &&
                                                                      'bg-muted/50',
                                                              )}
                                                              title={error}
                                                          >
                                                              {can_write &&
                                                              !isLocked(
                                                                  row.time_slot,
                                                              ) &&
                                                              slotRuns(
                                                                  row.time_slot,
                                                              ) ? (
                                                                  <CellInput
                                                                      parameter={
                                                                          p
                                                                      }
                                                                      value={
                                                                          grid[
                                                                              row
                                                                                  .time_slot
                                                                          ]?.[
                                                                              key
                                                                          ] ??
                                                                          ''
                                                                      }
                                                                      onChange={(
                                                                          value,
                                                                      ) =>
                                                                          setCell(
                                                                              row.time_slot,
                                                                              key,
                                                                              value,
                                                                          )
                                                                      }
                                                                      label={`${p.group_label ? `${p.group_label} ` : ''}${p.label} jam ${row.time_slot}`}
                                                                      className={cn(
                                                                          sheetInput,
                                                                          forUnit &&
                                                                              (p.input_type ===
                                                                              'text'
                                                                                  ? 'min-w-20'
                                                                                  : 'min-w-10 px-0.5'),
                                                                      )}
                                                                  />
                                                              ) : (
                                                                  <span
                                                                      className={cn(
                                                                          'block px-1.5 tabular-nums',
                                                                          forUnit &&
                                                                              'px-0.5',
                                                                      )}
                                                                  >
                                                                      {toStr(
                                                                          row
                                                                              .values[
                                                                              key
                                                                          ],
                                                                      )}
                                                                  </span>
                                                              )}
                                                          </td>
                                                      );
                                                  })}
                                        </tr>
                                    );
                                })}
                                {summaries.map((summary) => (
                                    <tr
                                        key={summary.label}
                                        className="bg-muted/60"
                                    >
                                        <td
                                            className={cn(
                                                sheetTd,
                                                'sticky left-0 z-10 bg-muted text-[11px] font-bold',
                                            )}
                                        >
                                            {summary.label}
                                        </td>
                                        {parameters.map((p) => (
                                            <td
                                                key={p.id}
                                                className={cn(
                                                    sheetTd,
                                                    'font-semibold tabular-nums',
                                                )}
                                            >
                                                {summary.values[`p_${p.id}`] ??
                                                    ''}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-md border border-border bg-card">
                        {/* Spreadsheet look like the Patrol Check sheet: black grid, sticky JAM column, compact cells. */}
                        <table
                            data-logsheet-copy
                            className="w-full border-collapse border-2 border-black text-center text-xs dark:border-white"
                        >
                            <thead>
                                <tr>
                                    <th
                                        rowSpan={2}
                                        className={cn(
                                            sheetTh,
                                            sheetJamTh,
                                            'sticky left-0 z-20 w-16 min-w-16',
                                        )}
                                    >
                                        JAM
                                    </th>
                                    {mainGroups.map((g) =>
                                        g.hasSub ? (
                                            <th
                                                key={g.name}
                                                colSpan={g.members.length}
                                                className={sheetTh}
                                            >
                                                {g.name}
                                            </th>
                                        ) : (
                                            <th
                                                key={g.name}
                                                rowSpan={2}
                                                className={cn(
                                                    sheetTh,
                                                    readsReview
                                                        ? 'min-w-9 px-0.5'
                                                        : 'min-w-20 whitespace-nowrap',
                                                )}
                                            >
                                                {g.name}
                                                {g.members[0]
                                                    .unit_of_measure && (
                                                    <span className="block text-[10px] font-medium normal-case">
                                                        (
                                                        {
                                                            g.members[0]
                                                                .unit_of_measure
                                                        }
                                                        )
                                                    </span>
                                                )}
                                            </th>
                                        ),
                                    )}
                                </tr>
                                <tr>
                                    {mainGroups
                                        .filter((g) => g.hasSub)
                                        .flatMap((g) =>
                                            g.members.map((m) => (
                                                <th
                                                    key={m.id}
                                                    className={cn(
                                                        sheetTh,
                                                        sheetSubTh,
                                                        readsReview
                                                            ? 'min-w-9 px-0.5'
                                                            : 'min-w-12 whitespace-nowrap',
                                                    )}
                                                >
                                                    {m.sub_channel}
                                                </th>
                                            )),
                                        )}
                                </tr>
                            </thead>
                            <tbody>
                                {emptyReviewDay && (
                                    <tr>
                                        <td
                                            className={cn(
                                                sheetTd,
                                                'sticky left-0 z-10 bg-muted font-semibold whitespace-nowrap tabular-nums',
                                            )}
                                        >
                                            {slots[0]} – {slots.at(-1)}
                                        </td>
                                        <EmptyHoursCell
                                            code={selectedMachine?.code ?? null}
                                            label={selectedMachine?.label ?? ''}
                                            span={mainParameters.length}
                                        />
                                    </tr>
                                )}
                                {(emptyReviewDay ? [] : rows).map((row) => {
                                    const filledNow = Object.values(
                                        grid[row.time_slot] ?? {},
                                    ).some((value) => value !== '');

                                    return (
                                        <tr
                                            key={row.time_slot}
                                            className="group hover:bg-muted/40"
                                        >
                                            <td
                                                className={cn(
                                                    sheetTd,
                                                    'sticky left-0 z-10 font-semibold tabular-nums',
                                                    filledNow
                                                        ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                        : 'bg-amber-50 dark:bg-card',
                                                )}
                                            >
                                                {row.time_slot}
                                                {slotStatusMark(row.time_slot)}
                                                {dirtySlots.includes(
                                                    row.time_slot,
                                                ) && (
                                                    <span className="ml-0.5 text-amber-600">
                                                        •
                                                    </span>
                                                )}
                                                {isLocked(row.time_slot) && (
                                                    <Lock
                                                        className="ml-0.5 inline size-3 text-muted-foreground"
                                                        aria-label="Terkunci"
                                                    />
                                                )}
                                            </td>
                                            {!slotRuns(row.time_slot) &&
                                            rowEmpty(row.time_slot)
                                                ? stoppedCell(
                                                      row.time_slot,
                                                      mainParameters.length,
                                                  )
                                                : mainParameters.map((p) => {
                                                      const key = `p_${p.id}`;
                                                      const error =
                                                          errors[
                                                              `sheet.${row.time_slot}.${key}`
                                                          ];

                                                      return (
                                                          <td
                                                              key={p.id}
                                                              className={cn(
                                                                  sheetTd,
                                                                  'p-0',
                                                                  error &&
                                                                      'bg-destructive/10',
                                                                  isLocked(
                                                                      row.time_slot,
                                                                  ) &&
                                                                      'bg-muted/50',
                                                              )}
                                                              title={error}
                                                          >
                                                              {can_write &&
                                                              !isLocked(
                                                                  row.time_slot,
                                                              ) &&
                                                              slotRuns(
                                                                  row.time_slot,
                                                              ) ? (
                                                                  <input
                                                                      inputMode="decimal"
                                                                      value={
                                                                          grid[
                                                                              row
                                                                                  .time_slot
                                                                          ]?.[
                                                                              key
                                                                          ] ??
                                                                          ''
                                                                      }
                                                                      onChange={(
                                                                          e,
                                                                      ) =>
                                                                          setCell(
                                                                              row.time_slot,
                                                                              key,
                                                                              e.target.value.replace(
                                                                                  ',',
                                                                                  '.',
                                                                              ),
                                                                          )
                                                                      }
                                                                      aria-label={`${p.label} jam ${row.time_slot}`}
                                                                      className={
                                                                          sheetInput
                                                                      }
                                                                  />
                                                              ) : (
                                                                  <span
                                                                      className={cn(
                                                                          'block tabular-nums',
                                                                          readsReview
                                                                              ? 'px-0.5'
                                                                              : 'px-1.5',
                                                                      )}
                                                                  >
                                                                      {toStr(
                                                                          row
                                                                              .values[
                                                                              key
                                                                          ],
                                                                      )}
                                                                  </span>
                                                              )}
                                                          </td>
                                                      );
                                                  })}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                {!noEngine &&
                    !formHidden &&
                    !compact &&
                    !grouped &&
                    bearingParam && (
                        <div className="overflow-x-auto rounded-md border border-border bg-card">
                            <table
                                data-logsheet-copy
                                className="w-full border-collapse border-2 border-black text-center text-xs dark:border-white"
                            >
                                <thead>
                                    <tr>
                                        <th
                                            colSpan={rows.length + 1}
                                            className={cn(sheetTh, 'text-left')}
                                        >
                                            BEARING GENERATOR TEMPERATUR
                                            {bearingParam.unit_of_measure
                                                ? ` (${bearingParam.unit_of_measure})`
                                                : ''}
                                        </th>
                                    </tr>
                                    <tr>
                                        <th
                                            className={cn(
                                                sheetTh,
                                                sheetJamTh,
                                                'sticky left-0 z-20 w-16 min-w-16',
                                            )}
                                        >
                                            JAM
                                        </th>
                                        {rows.map((row) => (
                                            <th
                                                key={row.time_slot}
                                                className={cn(
                                                    sheetTh,
                                                    sheetSubTh,
                                                    readsReview
                                                        ? 'min-w-9 px-0.5'
                                                        : 'min-w-12',
                                                )}
                                            >
                                                {row.time_slot}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td
                                            className={cn(
                                                sheetTd,
                                                'sticky left-0 z-10 bg-card font-semibold',
                                            )}
                                        >
                                            Suhu
                                        </td>
                                        {rows.map((row) => (
                                            <td
                                                key={row.time_slot}
                                                className={cn(
                                                    sheetTd,
                                                    'p-0',
                                                    isLocked(row.time_slot) &&
                                                        'bg-muted/50',
                                                )}
                                            >
                                                {can_write &&
                                                !isLocked(row.time_slot) ? (
                                                    <input
                                                        inputMode="decimal"
                                                        value={
                                                            grid[
                                                                row.time_slot
                                                            ]?.[
                                                                `p_${bearingParam.id}`
                                                            ] ?? ''
                                                        }
                                                        onChange={(e) =>
                                                            setCell(
                                                                row.time_slot,
                                                                `p_${bearingParam.id}`,
                                                                e.target.value.replace(
                                                                    ',',
                                                                    '.',
                                                                ),
                                                            )
                                                        }
                                                        aria-label={`Bearing jam ${row.time_slot}`}
                                                        className={sheetInput}
                                                    />
                                                ) : (
                                                    <span
                                                        className={cn(
                                                            'block tabular-nums',
                                                            readsReview
                                                                ? 'px-0.5'
                                                                : 'px-1.5',
                                                        )}
                                                    >
                                                        {toStr(
                                                            row.values[
                                                                `p_${bearingParam.id}`
                                                            ],
                                                        )}
                                                    </span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    )}
            </div>

            {compact &&
                can_write &&
                !noEngine &&
                !formHidden &&
                !choosingSheet && (
                    <div className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-1 gap-2 border-t border-border bg-background/95 p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur">
                        <Button size="lg" onClick={() => openFor()}>
                            <Plus className="size-4" />
                            Isi Data
                        </Button>
                    </div>
                )}

            {compact &&
                (() => {
                    const slotReadOnly = !can_write || isLocked(slot);

                    return (
                        <Dialog
                            open={open && !statusStep}
                            onOpenChange={setOpen}
                        >
                            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                                <DialogTitle>
                                    {slotReadOnly
                                        ? 'Detail Hasil Logsheet'
                                        : 'Isi Data Logsheet'}
                                    <span className="mt-0.5 block text-[12.5px] font-normal text-muted-foreground">
                                        {dateLabel}
                                        {(
                                            slotReadOnly
                                                ? header.shift
                                                : shift || header.shift
                                        )
                                            ? ` · Shift ${slotReadOnly ? header.shift : shift || header.shift}`
                                            : ''}
                                        {multiSheet && active_sheet
                                            ? ` · ${active_sheet.name}${active_sheet.interval ? ` (${active_sheet.interval})` : ''}`
                                            : ''}
                                    </span>
                                </DialogTitle>
                                <div className="flex flex-col gap-4">
                                    <InputDraftNotice draft={slotDraft} />
                                    <label className="flex flex-col gap-1 text-[13px]">
                                        <span className="text-muted-foreground">
                                            Jam
                                        </span>
                                        <Select
                                            value={slot}
                                            onValueChange={selectSlot}
                                        >
                                            <SelectTrigger
                                                className={
                                                    compact ? 'w-full' : 'w-40'
                                                }
                                            >
                                                <SelectValue placeholder="Pilih jam" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {slots.map((s) => {
                                                    const slotFilled = Boolean(
                                                        rows.find(
                                                            (r) =>
                                                                r.time_slot ===
                                                                s,
                                                        )?.filled,
                                                    );
                                                    const locked = isLocked(s);

                                                    return (
                                                        <SelectItem
                                                            key={s}
                                                            value={s}
                                                            disabled={
                                                                can_write
                                                                    ? locked &&
                                                                      !slotFilled
                                                                    : !slotFilled
                                                            }
                                                        >
                                                            {s}
                                                            {slotFilled
                                                                ? ' · terisi'
                                                                : locked
                                                                  ? ' · terkunci'
                                                                  : ''}
                                                        </SelectItem>
                                                    );
                                                })}
                                            </SelectContent>
                                        </Select>
                                    </label>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {groups.map((g) => (
                                            <div
                                                key={`${g.group ?? ''}|${g.name}`}
                                                className="rounded-md border border-border p-2"
                                            >
                                                <div className="mb-1 text-[12px] font-medium text-foreground">
                                                    {g.group
                                                        ? `${g.group} — `
                                                        : ''}
                                                    {g.name}
                                                    {g.members[0]
                                                        .unit_of_measure
                                                        ? ` (${g.members[0].unit_of_measure})`
                                                        : ''}
                                                </div>
                                                <div
                                                    className={cn(
                                                        g.members.length > 1 &&
                                                            'grid grid-cols-3 gap-2',
                                                        // Coolant Temp 1 | 2, IN | OUT (PLTD Poasia Containerized).
                                                        !grouped &&
                                                            g.members.length ===
                                                                4 &&
                                                            'grid-cols-2',
                                                    )}
                                                >
                                                    {g.members.map((m) => (
                                                        <label
                                                            key={m.id}
                                                            className="flex flex-col gap-1 text-[12px]"
                                                        >
                                                            {m.sub_channel && (
                                                                <span className="text-muted-foreground">
                                                                    {
                                                                        m.sub_channel
                                                                    }
                                                                </span>
                                                            )}
                                                            {slotReadOnly ? (
                                                                <div className="rounded-md border border-border/70 bg-muted/40 px-2.5 py-2 text-sm font-medium text-foreground tabular-nums">
                                                                    {form[
                                                                        `p_${m.id}`
                                                                    ] || '—'}
                                                                </div>
                                                            ) : m.input_type ===
                                                                  'choice' ||
                                                              m.input_type ===
                                                                  'text' ? (
                                                                <CellInput
                                                                    parameter={
                                                                        m
                                                                    }
                                                                    value={
                                                                        form[
                                                                            `p_${m.id}`
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        setForm(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [`p_${m.id}`]:
                                                                                    value,
                                                                            }),
                                                                        )
                                                                    }
                                                                    label={
                                                                        m.label
                                                                    }
                                                                    className="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                                                                />
                                                            ) : (
                                                                <Input
                                                                    type="number"
                                                                    step="any"
                                                                    inputMode="decimal"
                                                                    value={
                                                                        form[
                                                                            `p_${m.id}`
                                                                        ] ?? ''
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setForm(
                                                                            (
                                                                                current,
                                                                            ) =>
                                                                                withTotal(
                                                                                    {
                                                                                        ...current,
                                                                                        [`p_${m.id}`]:
                                                                                            e
                                                                                                .target
                                                                                                .value,
                                                                                    },
                                                                                    `p_${m.id}`,
                                                                                ),
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                            {/* Numbered channels (A1…A8, B1…) show just their number (user, 2026-11-27); the normal-range text stays on single parameters. */}
                                                            {m.normal_value &&
                                                                g.members
                                                                    .length ===
                                                                    1 && (
                                                                    <span className="text-[10px] text-muted-foreground">
                                                                        Normal{' '}
                                                                        {
                                                                            m.normal_value
                                                                        }
                                                                    </span>
                                                                )}
                                                        </label>
                                                    ))}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div
                                        className={cn(
                                            'flex justify-end gap-2',
                                            compact &&
                                                'sticky -bottom-6 -mx-6 border-t border-border bg-background px-6 py-3 [&>button]:flex-1',
                                        )}
                                    >
                                        {slotReadOnly ? (
                                            <Button
                                                variant="secondary"
                                                type="button"
                                                onClick={() => setOpen(false)}
                                            >
                                                Tutup
                                            </Button>
                                        ) : (
                                            <>
                                                <Button
                                                    variant="secondary"
                                                    type="button"
                                                    onClick={() =>
                                                        setOpen(false)
                                                    }
                                                >
                                                    Batal
                                                </Button>
                                                <Button
                                                    type="button"
                                                    onClick={save}
                                                    disabled={
                                                        saving || slot === ''
                                                    }
                                                >
                                                    {saving
                                                        ? 'Menyimpan…'
                                                        : 'Simpan'}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </DialogContent>
                        </Dialog>
                    );
                })()}

            <LogsheetExportDialog
                open={exportDialogOpen}
                onOpenChange={setExportDialogOpen}
                initialFormat={exportInitialFormat}
                unitId={filters.unit_id}
                unitName={unitName}
                unitSheetName={forUnit ? engineName : null}
                machines={
                    isUlMode
                        ? options.machines.filter(
                              (m) => m.unit_id === filters.unit_id,
                          )
                        : options.machines
                }
                activeEngineId={filters.engine_id}
                activeDate={filters.log_date}
                activeSheetKey={filters.lembar ?? active_sheet?.key ?? null}
                activeSheetName={active_sheet?.name ?? null}
                multiSheet={multiSheet}
                onQuickExcelActive={exportExcel}
            />
        </>
    );
}

LogsheetInput.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Logsheet Operator', href: logsheet.index() },
    ],
};
