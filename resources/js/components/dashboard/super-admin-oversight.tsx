import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarCheck2,
    CalendarX2,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ClipboardCheck,
    ExternalLink,
    FileWarning,
    Search,
    ShieldAlert,
    Users,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { StatusBadge } from '@/components/status-badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import monitoring from '@/routes/monitoring';

type OversightModuleKey = 'operasi' | 'har' | 'k3' | 'logistik' | 'pdm';

export type ShiftRosterMember = {
    id: number;
    name: string;
    nip: string | null;
    position: string | null;
    is_shift_leader: boolean;
    has_account: boolean;
    today_code: string | null;
    today_label: string | null;
};

export type ShiftRosterRegu = {
    regu: string;
    leader_name: string | null;
    member_count: number;
    today_code: string | null;
    today_label: string;
    members: ShiftRosterMember[];
};

export type ShiftRosterUnit = {
    unit_id: number;
    unit_name: string;
    has_shift_schedule: boolean;
    regu_count: number;
    member_count: number;
    regus: ShiftRosterRegu[];
};

/** The regu on duty in a shift, with its names (user, 2026-12-21). */
export type ResponsibleRegu = {
    regu: string;
    leader_name: string | null;
    members: string[];
};

export type ResponsibleShift = {
    date: string;
    shift: 'pagi' | 'sore' | 'malam';
    shift_label: string;
    slots?: number;
    role?: string;
    regus: ResponsibleRegu[];
};

export type LogsheetIssueItem = {
    id: string;
    date: string;
    unit_id: number;
    unit_name: string;
    machine_id: number;
    machine_name: string;
    issue_type:
        | 'tidak_input_tanpa_status'
        | 'ops_tanpa_input'
        | 'ops_jam_kosong'
        | 'kosong_tanpa_status'
        | 'tanpa_status_mesin'
        | 'stop_tanpa_status';
    issue_label: string;
    readings_count: number;
    filled_slots: number;
    expected_slots: number;
    missing_slots_count: number;
    missing_slots_sample: string[];
    operator_name: string | null;
    on_duty_regus: string[];
    last_known_status: string | null;
    url: string | null;
    /** Hours the Start Stop Engine shows the machine stopped (not counted as missing). */
    stopped_slots_count?: number;
    stop_note?: string | null;
    start_stop_url?: string | null;
    responsible?: ResponsibleShift[];
};

export type MissedScheduleItem = {
    id: string;
    table_key: string;
    module: OversightModuleKey;
    module_label: string;
    label: string;
    title: string;
    unit_id: number;
    unit_name: string;
    date: string;
    assignment_type: 'personal' | 'regu' | 'unit';
    assignee_label: string;
    regu: string | null;
    leader_name: string | null;
    action_label: string | null;
    url: string | null;
};

export type UnscheduledCoordinatorItem = {
    id: string;
    unit_id: number;
    unit_name: string;
    module: OversightModuleKey;
    module_label: string;
    coordinator_role: string;
    coordinator_name: string | null;
    missing_count: number;
    total_schedules: number;
    missing_schedules: {
        key: string;
        label: string;
        url: string | null;
    }[];
};

export type MutasiIssueItem = {
    id: string;
    date: string;
    shift: 'pagi' | 'sore' | 'malam';
    shift_label: string;
    unit_id: number;
    unit_name: string;
    regu: string | null;
    leader_name: string | null;
    status: 'belum_dibuat' | 'belum_diserahkan' | 'belum_diterima';
    status_label: string;
    url: string | null;
    responsible?: ResponsibleShift;
};

export type SuperAdminOversightData = {
    window_label: string;
    as_of: string;
    allowed_modules: OversightModuleKey[];
    include_operasi_field: boolean;
    units: { id: number; name: string }[];
    shift_roster: {
        summary: {
            total_units: number;
            units_with_regu: number;
            units_without_regu: number;
            total_regus: number;
            total_members: number;
        };
        units: ShiftRosterUnit[];
    };
    logsheet_issues: {
        summary: {
            total: number;
            tidak_input_tanpa_status: number;
            ops_tanpa_input: number;
            ops_jam_kosong: number;
            kosong_tanpa_status: number;
            tanpa_status_mesin: number;
            stop_tanpa_status?: number;
            affected_units: number;
        };
        items: LogsheetIssueItem[];
        truncated: boolean;
    } | null;
    missed_schedules: {
        summary: {
            total: number;
            affected_units: number;
            by_module: Partial<Record<OversightModuleKey, number>>;
        };
        items: MissedScheduleItem[];
        truncated: boolean;
    };
    unscheduled_coordinators: {
        summary: {
            total_missing_schedules: number;
            affected_coordinators: number;
            affected_units: number;
            by_module: Partial<Record<OversightModuleKey, number>>;
        };
        items: UnscheduledCoordinatorItem[];
    };
    mutasi_issues: {
        summary: {
            total: number;
            belum_dibuat: number;
            belum_diserahkan: number;
            belum_diterima: number;
            affected_units: number;
        };
        items: MutasiIssueItem[];
        truncated: boolean;
    } | null;
};

type TabKey = 'roster' | 'logsheet' | 'schedules' | 'coordinators' | 'mutasi';
type LogsheetCategoryFilter =
    | 'all'
    | 'tidak_input_tanpa_status'
    | 'ops_tanpa_input'
    | 'ops_jam_kosong'
    | 'kosong_tanpa_status'
    | 'tanpa_status_mesin'
    | 'stop_tanpa_status';
type MutasiStatusFilter =
    'all' | 'belum_dibuat' | 'belum_diserahkan' | 'belum_diterima';

const PAGE_SIZE = 25;

const MODULE_LABELS: Record<OversightModuleKey, string> = {
    operasi: 'Operasi',
    har: 'Pemeliharaan',
    k3: 'K3 & Keamanan',
    logistik: 'Logistik & Gudang',
    pdm: 'PdM & MATLEV',
};

function formatDateId(isoDate: string): string {
    const parts = isoDate.split('-');

    if (parts.length !== 3) {
        return isoDate;
    }

    const months = [
        'Jan',
        'Feb',
        'Mar',
        'Apr',
        'Mei',
        'Jun',
        'Jul',
        'Agu',
        'Sep',
        'Okt',
        'Nov',
        'Des',
    ];
    const monthIndex = Number(parts[1]) - 1;
    const day = Number(parts[2]);

    return `${day} ${months[monthIndex] ?? parts[1]} ${parts[0]}`;
}

function shiftPillClass(code: string | null): string {
    switch (code) {
        case 'P':
            return 'border-sky-200 bg-sky-50 text-sky-800';
        case 'S':
            return 'border-amber-200 bg-amber-50 text-amber-800';
        case 'M':
            return 'border-indigo-200 bg-indigo-50 text-indigo-800';
        case 'OF':
        case 'OFF':
            return 'border-slate-200 bg-slate-100 text-slate-600';
        case 'SKT':
        case 'I':
        case 'C':
            return 'border-teal-200 bg-teal-50 text-teal-700';
        case 'A':
            return 'border-rose-200 bg-rose-50 text-rose-700';
        default:
            return 'border-dashed border-border bg-muted/50 text-muted-foreground';
    }
}

export function SuperAdminOversightSkeleton() {
    return (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="space-y-1.5">
                    <div className="h-5 w-64 animate-pulse rounded bg-muted" />
                    <div className="h-3.5 w-96 max-w-full animate-pulse rounded bg-muted/70" />
                </div>
                <div className="h-4 w-36 animate-pulse rounded bg-muted/70" />
            </div>
            <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-5">
                {Array.from({ length: 5 }).map((_, idx) => (
                    <div
                        key={idx}
                        className="h-20 animate-pulse rounded-md border border-border bg-muted/40"
                    />
                ))}
            </div>
            <div className="h-48 animate-pulse rounded-md border border-border bg-muted/30" />
        </div>
    );
}

export function SuperAdminOversightSection({
    data,
    hideUnitFilter = false,
    showMonitoringLink = false,
}: {
    data: SuperAdminOversightData;
    hideUnitFilter?: boolean;
    showMonitoringLink?: boolean;
}) {
    const [activeTab, setActiveTab] = useState<TabKey>(() => {
        if (
            data.include_operasi_field &&
            data.logsheet_issues &&
            data.logsheet_issues.summary.total > 0
        ) {
            return 'logsheet';
        }

        if (data.missed_schedules.summary.total > 0) {
            return 'schedules';
        }

        if (data.unscheduled_coordinators.summary.total_missing_schedules > 0) {
            return 'coordinators';
        }

        if (
            data.include_operasi_field &&
            data.mutasi_issues &&
            data.mutasi_issues.summary.total > 0
        ) {
            return 'mutasi';
        }

        return 'roster';
    });

    const [unitFilter, setUnitFilter] = useState<string>('all');
    const [moduleFilter, setModuleFilter] = useState<string>('all');
    const [logsheetCategory, setLogsheetCategory] =
        useState<LogsheetCategoryFilter>('all');
    const [mutasiStatus, setMutasiStatus] = useState<MutasiStatusFilter>('all');
    const [searchQuery, setSearchQuery] = useState<string>('');
    const [page, setPage] = useState<number>(1);
    const [expandedUnits, setExpandedUnits] = useState<Record<number, boolean>>(
        () => {
            // Auto-expand when user only sees 1–2 units (Koordinator / Project Leader).
            if (data.units.length <= 2) {
                return Object.fromEntries(
                    data.units.map((u) => [u.id, true] as const),
                );
            }

            return {};
        },
    );

    const normalizedSearch = searchQuery.trim().toLowerCase();
    const selectedUnitId = unitFilter === 'all' ? null : Number(unitFilter);

    const selectTab = (tab: TabKey) => {
        setActiveTab(tab);
        setPage(1);
    };

    const toggleUnitExpand = (unitId: number) => {
        setExpandedUnits((prev) => ({
            ...prev,
            [unitId]: !prev[unitId],
        }));
    };

    // Tab 1: Shift / Regu & Anggotanya
    const filteredRosterUnits = useMemo(() => {
        return data.shift_roster.units.filter((u) => {
            if (selectedUnitId !== null && u.unit_id !== selectedUnitId) {
                return false;
            }

            if (!normalizedSearch) {
                return true;
            }

            if (u.unit_name.toLowerCase().includes(normalizedSearch)) {
                return true;
            }

            return u.regus.some(
                (r) =>
                    `regu ${r.regu}`.toLowerCase().includes(normalizedSearch) ||
                    (r.leader_name ?? '')
                        .toLowerCase()
                        .includes(normalizedSearch) ||
                    r.members.some(
                        (m) =>
                            m.name.toLowerCase().includes(normalizedSearch) ||
                            (m.position ?? '')
                                .toLowerCase()
                                .includes(normalizedSearch) ||
                            (m.nip ?? '')
                                .toLowerCase()
                                .includes(normalizedSearch),
                    ),
            );
        });
    }, [data.shift_roster.units, selectedUnitId, normalizedSearch]);

    // Tab 2: Logsheet Belum Input / Tanpa Status Mesin
    const filteredLogsheets = useMemo(() => {
        const items = data.logsheet_issues?.items ?? [];

        return items.filter((item) => {
            if (selectedUnitId !== null && item.unit_id !== selectedUnitId) {
                return false;
            }

            if (
                logsheetCategory !== 'all' &&
                item.issue_type !== logsheetCategory
            ) {
                return false;
            }

            if (!normalizedSearch) {
                return true;
            }

            return (
                item.unit_name.toLowerCase().includes(normalizedSearch) ||
                item.machine_name.toLowerCase().includes(normalizedSearch) ||
                item.issue_label.toLowerCase().includes(normalizedSearch) ||
                item.on_duty_regus
                    .join(' ')
                    .toLowerCase()
                    .includes(normalizedSearch) ||
                responsibleText(item.responsible ?? []).includes(
                    normalizedSearch,
                ) ||
                (item.operator_name ?? '')
                    .toLowerCase()
                    .includes(normalizedSearch)
            );
        });
    }, [
        data.logsheet_issues,
        selectedUnitId,
        logsheetCategory,
        normalizedSearch,
    ]);

    // Tab 3: Jadwal Belum Diinput di Seluruh Divisi
    const filteredMissedSchedules = useMemo(() => {
        return data.missed_schedules.items.filter((item) => {
            if (selectedUnitId !== null && item.unit_id !== selectedUnitId) {
                return false;
            }

            if (moduleFilter !== 'all' && item.module !== moduleFilter) {
                return false;
            }

            if (!normalizedSearch) {
                return true;
            }

            return (
                item.unit_name.toLowerCase().includes(normalizedSearch) ||
                item.module_label.toLowerCase().includes(normalizedSearch) ||
                item.label.toLowerCase().includes(normalizedSearch) ||
                item.title.toLowerCase().includes(normalizedSearch) ||
                item.assignee_label.toLowerCase().includes(normalizedSearch) ||
                (item.leader_name ?? '')
                    .toLowerCase()
                    .includes(normalizedSearch)
            );
        });
    }, [
        data.missed_schedules.items,
        selectedUnitId,
        moduleFilter,
        normalizedSearch,
    ]);

    // Tab 4: Koordinator Belum Melakukan Penjadwalan
    const filteredCoordinators = useMemo(() => {
        return data.unscheduled_coordinators.items.filter((item) => {
            if (selectedUnitId !== null && item.unit_id !== selectedUnitId) {
                return false;
            }

            if (moduleFilter !== 'all' && item.module !== moduleFilter) {
                return false;
            }

            if (!normalizedSearch) {
                return true;
            }

            return (
                item.unit_name.toLowerCase().includes(normalizedSearch) ||
                item.module_label.toLowerCase().includes(normalizedSearch) ||
                (item.coordinator_name ?? '')
                    .toLowerCase()
                    .includes(normalizedSearch) ||
                item.coordinator_role
                    .toLowerCase()
                    .includes(normalizedSearch) ||
                item.missing_schedules.some((s) =>
                    s.label.toLowerCase().includes(normalizedSearch),
                )
            );
        });
    }, [
        data.unscheduled_coordinators.items,
        selectedUnitId,
        moduleFilter,
        normalizedSearch,
    ]);

    // Tab 5: Lembar Mutasi Belum Diserahkan / Diterima
    const filteredMutasis = useMemo(() => {
        const items = data.mutasi_issues?.items ?? [];

        return items.filter((item) => {
            if (selectedUnitId !== null && item.unit_id !== selectedUnitId) {
                return false;
            }

            if (mutasiStatus !== 'all' && item.status !== mutasiStatus) {
                return false;
            }

            if (!normalizedSearch) {
                return true;
            }

            return (
                item.unit_name.toLowerCase().includes(normalizedSearch) ||
                item.shift_label.toLowerCase().includes(normalizedSearch) ||
                (item.regu ?? '').toLowerCase().includes(normalizedSearch) ||
                (item.leader_name ?? '')
                    .toLowerCase()
                    .includes(normalizedSearch) ||
                responsibleText(
                    item.responsible ? [item.responsible] : [],
                ).includes(normalizedSearch) ||
                item.status_label.toLowerCase().includes(normalizedSearch)
            );
        });
    }, [data.mutasi_issues, selectedUnitId, mutasiStatus, normalizedSearch]);

    const currentTotalItems = useMemo(() => {
        switch (activeTab) {
            case 'roster':
                return filteredRosterUnits.length;
            case 'logsheet':
                return filteredLogsheets.length;
            case 'schedules':
                return filteredMissedSchedules.length;
            case 'coordinators':
                return filteredCoordinators.length;
            case 'mutasi':
                return filteredMutasis.length;
        }
    }, [
        activeTab,
        filteredRosterUnits.length,
        filteredLogsheets.length,
        filteredMissedSchedules.length,
        filteredCoordinators.length,
        filteredMutasis.length,
    ]);

    const totalPages = Math.max(1, Math.ceil(currentTotalItems / PAGE_SIZE));
    const safePage = Math.min(page, totalPages);
    const sliceStart = (safePage - 1) * PAGE_SIZE;
    const sliceEnd = sliceStart + PAGE_SIZE;

    const kpiCards: {
        key: TabKey;
        title: string;
        value: number;
        unitText: string;
        subtitle: string;
        tone: 'info' | 'danger' | 'warning' | 'success';
        icon: typeof Users;
        visible: boolean;
    }[] = [
        {
            key: 'roster',
            title: 'Shift & Regu Aktif',
            value: data.shift_roster.summary.total_regus,
            unitText: 'Regu',
            subtitle: `${data.shift_roster.summary.total_members} operator · ${data.shift_roster.summary.units_with_regu}/${data.shift_roster.summary.total_units} unit`,
            tone: 'info',
            icon: Users,
            visible: true,
        },
        {
            key: 'logsheet',
            title: 'Logsheet & Status Mesin',
            value: data.logsheet_issues?.summary.total ?? 0,
            unitText: 'Temuan',
            subtitle:
                (data.logsheet_issues?.summary.total ?? 0) === 0
                    ? 'Semua mesin terinput & berstatus'
                    : `${data.logsheet_issues?.summary.tidak_input_tanpa_status ?? 0} belum ada · ${(data.logsheet_issues?.summary.ops_tanpa_input ?? 0) + (data.logsheet_issues?.summary.ops_jam_kosong ?? 0) + (data.logsheet_issues?.summary.kosong_tanpa_status ?? 0) + (data.logsheet_issues?.summary.tanpa_status_mesin ?? 0)} belum lengkap/status${(data.logsheet_issues?.summary.stop_tanpa_status ?? 0) > 0 ? ` · ${data.logsheet_issues?.summary.stop_tanpa_status} mesin stop` : ''}`,
            tone:
                (data.logsheet_issues?.summary.total ?? 0) > 0
                    ? 'danger'
                    : 'success',
            icon: ShieldAlert,
            visible:
                data.include_operasi_field && data.logsheet_issues !== null,
        },
        {
            key: 'schedules',
            title: 'Jadwal Belum Diinput',
            value: data.missed_schedules.summary.total,
            unitText: 'Tugas',
            subtitle:
                data.missed_schedules.summary.total === 0
                    ? 'Semua tugas terjadwal selesai'
                    : `Di ${data.missed_schedules.summary.affected_units} unit (${data.allowed_modules.length} divisi)`,
            tone:
                data.missed_schedules.summary.total > 0 ? 'warning' : 'success',
            icon: ClipboardCheck,
            visible: true,
        },
        {
            key: 'coordinators',
            title: 'Jadwal Belum Dibuat',
            value: data.unscheduled_coordinators.summary
                .total_missing_schedules,
            unitText: 'Jadwal',
            subtitle:
                data.unscheduled_coordinators.summary
                    .total_missing_schedules === 0
                    ? 'Semua koordinator sudah menjadwalkan'
                    : `${data.unscheduled_coordinators.summary.affected_coordinators} penugasan divisi/unit`,
            tone:
                data.unscheduled_coordinators.summary.total_missing_schedules >
                0
                    ? 'warning'
                    : 'success',
            icon: CalendarX2,
            visible: true,
        },
        {
            key: 'mutasi',
            title: 'Lembar Mutasi Tertunda',
            value: data.mutasi_issues?.summary.total ?? 0,
            unitText: 'Shift',
            subtitle:
                (data.mutasi_issues?.summary.total ?? 0) === 0
                    ? 'Semua mutasi selesai serah terima'
                    : `${data.mutasi_issues?.summary.belum_dibuat ?? 0} belum dibuat · ${(data.mutasi_issues?.summary.belum_diserahkan ?? 0) + (data.mutasi_issues?.summary.belum_diterima ?? 0)} tertunda`,
            tone:
                (data.mutasi_issues?.summary.total ?? 0) > 0
                    ? 'danger'
                    : 'success',
            icon: FileWarning,
            visible: data.include_operasi_field && data.mutasi_issues !== null,
        },
    ];

    const visibleKpis = kpiCards.filter((card) => card.visible);

    const toneCardStyle = (
        tone: 'info' | 'danger' | 'warning' | 'success',
        selected: boolean,
    ) => {
        const base =
            tone === 'danger'
                ? 'border-rose-200 bg-rose-50/70 text-rose-950'
                : tone === 'warning'
                  ? 'border-amber-200 bg-amber-50/70 text-amber-950'
                  : tone === 'success'
                    ? 'border-emerald-200 bg-emerald-50/70 text-emerald-950'
                    : 'border-sky-200 bg-sky-50/70 text-sky-950';

        return cn(
            'flex cursor-pointer flex-col justify-between rounded-md border p-3 text-left transition',
            base,
            selected
                ? 'shadow-xs ring-2 ring-primary ring-offset-1'
                : 'opacity-85 hover:opacity-100',
        );
    };

    return (
        <div className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border pb-3">
                <div>
                    <h2 className="text-base leading-tight font-semibold text-foreground">
                        Pusat Pengawasan &amp; Kepatuhan Operasional
                    </h2>
                    <p className="mt-0.5 text-[12px] text-muted-foreground">
                        Pantauan regu shift, kelengkapan logsheet &amp; status
                        mesin, kepatuhan jadwal input seluruh divisi,
                        penjadwalan koordinator, dan serah terima mutasi.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                    <span className="inline-flex items-center gap-1 rounded-md border border-border bg-muted/40 px-2 py-1">
                        <CalendarCheck2 className="size-3.5 text-primary" />
                        Periode audit: {data.window_label}
                    </span>
                    <span className="rounded-md border border-border bg-muted/40 px-2 py-1 tabular-nums">
                        Update: {data.as_of}
                    </span>
                    {showMonitoringLink && (
                        <Link
                            href={monitoring.kepatuhan()}
                            className="inline-flex items-center gap-1 rounded-md border border-primary/30 bg-primary/5 px-2.5 py-1 text-[11px] font-medium text-primary transition hover:bg-primary/10"
                        >
                            Buka Monitoring Lengkap
                            <ExternalLink className="size-3" />
                        </Link>
                    )}
                </div>
            </div>

            {/* KPI Cards acting as Tab Switchers */}
            <div
                className={cn(
                    'grid grid-cols-2 gap-2.5',
                    visibleKpis.length >= 5
                        ? 'lg:grid-cols-5'
                        : 'lg:grid-cols-3',
                )}
            >
                {visibleKpis.map((card) => {
                    const Icon = card.icon;
                    const selected = activeTab === card.key;

                    return (
                        <button
                            key={card.key}
                            type="button"
                            onClick={() => selectTab(card.key)}
                            className={toneCardStyle(card.tone, selected)}
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-[11px] font-semibold tracking-wide uppercase opacity-80">
                                    {card.title}
                                </span>
                                <Icon className="size-4 shrink-0 opacity-75" />
                            </div>
                            <div className="mt-1.5 flex items-baseline gap-1.5">
                                <span className="text-xl font-bold tabular-nums">
                                    {card.value.toLocaleString('id-ID')}
                                </span>
                                <span className="text-[11px] font-medium opacity-75">
                                    {card.unitText}
                                </span>
                            </div>
                            <p className="mt-1 line-clamp-1 text-[11px] opacity-80">
                                {card.subtitle}
                            </p>
                        </button>
                    );
                })}
            </div>

            {/* Filter Bar */}
            <div className="flex flex-wrap items-center gap-2 rounded-md border border-border bg-muted/30 p-2.5">
                {!hideUnitFilter && data.units.length > 1 && (
                    <Select
                        value={unitFilter}
                        onValueChange={(value) => {
                            setUnitFilter(value);
                            setPage(1);
                        }}
                    >
                        <SelectTrigger
                            size="sm"
                            aria-label="Filter unit pembangkit"
                            className="w-[220px] bg-background text-[12px]"
                        >
                            <SelectValue placeholder="Semua Unit" />
                        </SelectTrigger>
                        <SelectContent align="start">
                            <SelectItem value="all">
                                Semua Unit ({data.units.length})
                            </SelectItem>
                            {data.units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}

                {(activeTab === 'schedules' || activeTab === 'coordinators') &&
                    data.allowed_modules.length > 1 && (
                        <div className="flex flex-wrap items-center gap-1">
                            <button
                                type="button"
                                onClick={() => {
                                    setModuleFilter('all');
                                    setPage(1);
                                }}
                                className={cn(
                                    'cursor-pointer rounded-md border px-2 py-1 text-[11px] font-medium transition',
                                    moduleFilter === 'all'
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:text-foreground',
                                )}
                            >
                                Semua Divisi
                            </button>
                            {data.allowed_modules.map((modKey) => {
                                const count =
                                    activeTab === 'schedules'
                                        ? (data.missed_schedules.summary
                                              .by_module[modKey] ?? 0)
                                        : (data.unscheduled_coordinators.summary
                                              .by_module[modKey] ?? 0);

                                return (
                                    <button
                                        key={modKey}
                                        type="button"
                                        onClick={() => {
                                            setModuleFilter(modKey);
                                            setPage(1);
                                        }}
                                        className={cn(
                                            'cursor-pointer rounded-md border px-2 py-1 text-[11px] font-medium transition',
                                            moduleFilter === modKey
                                                ? 'border-primary bg-primary text-primary-foreground'
                                                : 'border-border bg-background text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {MODULE_LABELS[modKey]}{' '}
                                        <span className="tabular-nums opacity-80">
                                            ({count})
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    )}

                {activeTab === 'logsheet' && data.logsheet_issues && (
                    <div className="flex flex-wrap items-center gap-1">
                        {(
                            [
                                ['all', 'Semua Kategori'],
                                [
                                    'tidak_input_tanpa_status',
                                    'Belum Ada Lembar',
                                ],
                                ['ops_tanpa_input', 'OPS Belum Input'],
                                ['ops_jam_kosong', 'Jam Kosong'],
                                ['kosong_tanpa_status', 'Kosong Tanpa Status'],
                                ['tanpa_status_mesin', 'Tanpa Status Mesin'],
                                [
                                    'stop_tanpa_status',
                                    'Mesin Stop, Status Belum Diperbarui',
                                ],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => {
                                    setLogsheetCategory(key);
                                    setPage(1);
                                }}
                                className={cn(
                                    'cursor-pointer rounded-md border px-2 py-1 text-[11px] font-medium transition',
                                    logsheetCategory === key
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                )}

                {activeTab === 'mutasi' && data.mutasi_issues && (
                    <div className="flex flex-wrap items-center gap-1">
                        {(
                            [
                                ['all', 'Semua Status'],
                                ['belum_dibuat', 'Belum Dibuat'],
                                ['belum_diserahkan', 'Belum Diserahkan'],
                                ['belum_diterima', 'Belum Diterima'],
                            ] as const
                        ).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => {
                                    setMutasiStatus(key);
                                    setPage(1);
                                }}
                                className={cn(
                                    'cursor-pointer rounded-md border px-2 py-1 text-[11px] font-medium transition',
                                    mutasiStatus === key
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-background text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                )}

                <div className="relative ml-auto min-w-[200px] flex-1 sm:max-w-xs">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                    <input
                        type="search"
                        value={searchQuery}
                        onChange={(e) => {
                            setSearchQuery(e.target.value);
                            setPage(1);
                        }}
                        placeholder="Cari unit, nama, mesin, regu, atau jadwal..."
                        className="h-8 w-full rounded-md border border-border bg-background pr-2.5 pl-8 text-[12px] text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none"
                    />
                </div>
            </div>

            {/* Active Tab Content */}
            {activeTab === 'roster' && (
                <div className="flex flex-col gap-2.5">
                    {filteredRosterUnits.length === 0 ? (
                        <EmptyOversightState message="Tidak ada data regu/shift yang sesuai dengan filter." />
                    ) : (
                        filteredRosterUnits
                            .slice(sliceStart, sliceEnd)
                            .map((unit) => {
                                const isExpanded =
                                    expandedUnits[unit.unit_id] ??
                                    normalizedSearch.length > 0;

                                return (
                                    <div
                                        key={unit.unit_id}
                                        className="rounded-md border border-border bg-background"
                                    >
                                        <button
                                            type="button"
                                            onClick={() =>
                                                toggleUnitExpand(unit.unit_id)
                                            }
                                            className="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 text-left transition hover:bg-muted/40"
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-[13px] font-semibold text-foreground">
                                                    {unit.unit_name}
                                                </span>
                                                <span className="rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums">
                                                    {unit.regu_count} regu ·{' '}
                                                    {unit.member_count} personil
                                                </span>
                                                {!unit.has_shift_schedule && (
                                                    <StatusBadge tone="warning">
                                                        Jadwal Shift Bulan Ini
                                                        Kosong
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {unit.regus.map((regu) => (
                                                    <span
                                                        key={regu.regu}
                                                        className={cn(
                                                            'inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-[11px] font-medium',
                                                            shiftPillClass(
                                                                regu.today_code,
                                                            ),
                                                        )}
                                                    >
                                                        Regu {regu.regu}:{' '}
                                                        {regu.today_code ?? '—'}
                                                    </span>
                                                ))}
                                                {isExpanded ? (
                                                    <ChevronUp className="size-4 text-muted-foreground" />
                                                ) : (
                                                    <ChevronDown className="size-4 text-muted-foreground" />
                                                )}
                                            </div>
                                        </button>

                                        {isExpanded && (
                                            <div className="border-t border-border p-3">
                                                {unit.regus.length === 0 ? (
                                                    <p className="text-[12px] text-muted-foreground">
                                                        Belum ada personil aktif
                                                        yang ditetapkan ke Regu
                                                        pada unit ini.
                                                    </p>
                                                ) : (
                                                    <div className="grid grid-cols-1 gap-2.5 md:grid-cols-2 xl:grid-cols-4">
                                                        {unit.regus.map(
                                                            (regu) => (
                                                                <div
                                                                    key={
                                                                        regu.regu
                                                                    }
                                                                    className="flex flex-col gap-2 rounded-md border border-border bg-card p-2.5"
                                                                >
                                                                    <div className="flex items-start justify-between gap-2 border-b border-border pb-2">
                                                                        <div>
                                                                            <div className="text-[13px] font-semibold text-foreground">
                                                                                Regu{' '}
                                                                                {
                                                                                    regu.regu
                                                                                }
                                                                            </div>
                                                                            <div className="text-[11px] text-muted-foreground">
                                                                                Leader:{' '}
                                                                                <span className="font-medium text-foreground">
                                                                                    {regu.leader_name ??
                                                                                        'Belum ditetapkan'}
                                                                                </span>
                                                                            </div>
                                                                        </div>
                                                                        <span
                                                                            className={cn(
                                                                                'shrink-0 rounded border px-1.5 py-0.5 text-[10px] font-semibold',
                                                                                shiftPillClass(
                                                                                    regu.today_code,
                                                                                ),
                                                                            )}
                                                                        >
                                                                            {regu.today_code
                                                                                ? `${regu.today_code} · ${regu.today_label}`
                                                                                : 'Tanpa Jadwal'}
                                                                        </span>
                                                                    </div>
                                                                    <ul className="flex flex-col gap-1">
                                                                        {regu.members.map(
                                                                            (
                                                                                member,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        member.id
                                                                                    }
                                                                                    className="flex items-center justify-between gap-2 text-[12px]"
                                                                                >
                                                                                    <div className="min-w-0">
                                                                                        <div className="flex items-center gap-1 truncate font-medium text-foreground">
                                                                                            <span className="truncate">
                                                                                                {
                                                                                                    member.name
                                                                                                }
                                                                                            </span>
                                                                                            {member.is_shift_leader && (
                                                                                                <span className="py-0.2 shrink-0 rounded bg-primary/10 px-1 text-[10px] font-semibold text-primary">
                                                                                                    Leader
                                                                                                </span>
                                                                                            )}
                                                                                        </div>
                                                                                        <div className="truncate text-[10px] text-muted-foreground">
                                                                                            {member.position ??
                                                                                                'Operator'}
                                                                                            {member.nip
                                                                                                ? ` · ${member.nip}`
                                                                                                : ''}
                                                                                            {!member.has_account &&
                                                                                                ' · Belum ada akun'}
                                                                                        </div>
                                                                                    </div>
                                                                                    <span
                                                                                        className={cn(
                                                                                            'shrink-0 rounded border px-1.5 py-0.5 text-[10px] font-medium tabular-nums',
                                                                                            shiftPillClass(
                                                                                                member.today_code,
                                                                                            ),
                                                                                        )}
                                                                                    >
                                                                                        {member.today_code ??
                                                                                            '—'}
                                                                                    </span>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })
                    )}
                </div>
            )}

            {activeTab === 'logsheet' && data.logsheet_issues && (
                <div className="overflow-x-auto rounded-md border border-border">
                    {data.logsheet_issues.truncated && (
                        <TruncatedBanner
                            shown={data.logsheet_issues.items.length}
                            total={data.logsheet_issues.summary.total}
                        />
                    )}
                    <Table>
                        <TableHeader className="bg-secondary/70">
                            <TableRow>
                                <TableHead className="w-28 text-xs uppercase">
                                    Tanggal
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Unit
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Mesin
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Temuan
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Penanggung Jawab (Regu Bertugas)
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Status Sblm
                                </TableHead>
                                <TableHead className="w-28 text-right text-xs uppercase">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filteredLogsheets.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="py-6 text-center text-[13px] text-muted-foreground"
                                    >
                                        Tidak ada temuan logsheet kosong atau
                                        tanpa status mesin pada filter ini.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filteredLogsheets
                                    .slice(sliceStart, sliceEnd)
                                    .map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="text-[12px] whitespace-nowrap tabular-nums">
                                                {formatDateId(item.date)}
                                            </TableCell>
                                            <TableCell className="text-[12px] font-medium whitespace-nowrap">
                                                {item.unit_name}
                                            </TableCell>
                                            <TableCell className="text-[12px] font-medium">
                                                {item.machine_name}
                                                <span className="block text-[11px] font-normal text-muted-foreground tabular-nums">
                                                    {item.filled_slots}/
                                                    {item.expected_slots} jam
                                                    terisi
                                                    {item.operator_name
                                                        ? ` · Input: ${item.operator_name}`
                                                        : ''}
                                                </span>
                                                {item.missing_slots_sample
                                                    .length > 0 &&
                                                    item.issue_type ===
                                                        'ops_jam_kosong' && (
                                                        <span className="block text-[10px] font-normal text-amber-700 tabular-nums">
                                                            Kosong:{' '}
                                                            {item.missing_slots_sample.join(
                                                                ', ',
                                                            )}
                                                            {item.missing_slots_count >
                                                            item
                                                                .missing_slots_sample
                                                                .length
                                                                ? ` (+${item.missing_slots_count - item.missing_slots_sample.length} jam lagi)`
                                                                : ''}
                                                        </span>
                                                    )}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <StatusBadge
                                                    tone={
                                                        item.issue_type ===
                                                            'tidak_input_tanpa_status' ||
                                                        item.issue_type ===
                                                            'ops_tanpa_input'
                                                            ? 'danger'
                                                            : item.issue_type ===
                                                                'stop_tanpa_status'
                                                              ? 'neutral'
                                                              : 'warning'
                                                    }
                                                >
                                                    {item.issue_label}
                                                </StatusBadge>
                                                {item.stop_note && (
                                                    <span className="mt-1 block text-[11px] text-muted-foreground">
                                                        {item.stop_note}
                                                        {item.issue_type !==
                                                            'stop_tanpa_status' &&
                                                        item.stopped_slots_count
                                                            ? ` · ${item.stopped_slots_count} jam stop tidak dihitung`
                                                            : ''}
                                                    </span>
                                                )}
                                                {item.start_stop_url && (
                                                    <Link
                                                        href={
                                                            item.start_stop_url
                                                        }
                                                        className="mt-0.5 inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                                    >
                                                        Cek Start Stop
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-[12px] text-muted-foreground">
                                                {item.responsible &&
                                                item.responsible.length > 0 ? (
                                                    <ResponsibleList
                                                        shifts={
                                                            item.responsible
                                                        }
                                                    />
                                                ) : item.on_duty_regus.length >
                                                  0 ? (
                                                    item.on_duty_regus.join(
                                                        ', ',
                                                    )
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                            <TableCell className="text-[12px] text-muted-foreground tabular-nums">
                                                {item.last_known_status ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-right whitespace-nowrap">
                                                {item.url ? (
                                                    <Link
                                                        href={item.url}
                                                        className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                    >
                                                        Cek Logsheet
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))
                            )}
                        </TableBody>
                    </Table>
                </div>
            )}

            {activeTab === 'schedules' && (
                <div className="overflow-x-auto rounded-md border border-border">
                    {data.missed_schedules.truncated && (
                        <TruncatedBanner
                            shown={data.missed_schedules.items.length}
                            total={data.missed_schedules.summary.total}
                        />
                    )}
                    <Table>
                        <TableHeader className="bg-secondary/70">
                            <TableRow>
                                <TableHead className="w-28 text-xs uppercase">
                                    Tanggal
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Unit
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Divisi
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Jadwal &amp; Tugas
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    PIC / Regu Bertugas
                                </TableHead>
                                <TableHead className="w-36 text-right text-xs uppercase">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filteredMissedSchedules.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-6 text-center text-[13px] text-muted-foreground"
                                    >
                                        Semua tugas terjadwal pada filter ini
                                        sudah terinput.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filteredMissedSchedules
                                    .slice(sliceStart, sliceEnd)
                                    .map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="text-[12px] whitespace-nowrap tabular-nums">
                                                {formatDateId(item.date)}
                                            </TableCell>
                                            <TableCell className="text-[12px] font-medium whitespace-nowrap">
                                                {item.unit_name}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <StatusBadge tone="info">
                                                    {item.module_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-[12px]">
                                                <span className="font-medium text-foreground">
                                                    {item.label}
                                                </span>
                                                <span className="block text-[11px] text-muted-foreground">
                                                    {item.title}
                                                </span>
                                            </TableCell>
                                            <TableCell className="text-[12px]">
                                                <span className="font-medium text-foreground">
                                                    {item.assignee_label}
                                                </span>
                                                {item.leader_name && (
                                                    <span className="block text-[11px] text-muted-foreground">
                                                        Leader:{' '}
                                                        {item.leader_name}
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right whitespace-nowrap">
                                                {item.url ? (
                                                    <Link
                                                        href={item.url}
                                                        className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                    >
                                                        {item.action_label ??
                                                            'Buka'}
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))
                            )}
                        </TableBody>
                    </Table>
                </div>
            )}

            {activeTab === 'coordinators' && (
                <div className="overflow-x-auto rounded-md border border-border">
                    <Table>
                        <TableHeader className="bg-secondary/70">
                            <TableRow>
                                <TableHead className="text-xs uppercase">
                                    Unit
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Divisi
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Koordinator / Penanggung Jawab
                                </TableHead>
                                <TableHead className="w-28 text-center text-xs uppercase">
                                    Kosong
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Jadwal Belum Dibuat
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filteredCoordinators.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-6 text-center text-[13px] text-muted-foreground"
                                    >
                                        Seluruh koordinator telah menyusun
                                        jadwal bulan berjalan pada filter ini.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filteredCoordinators
                                    .slice(sliceStart, sliceEnd)
                                    .map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="text-[12px] font-medium whitespace-nowrap">
                                                {item.unit_name}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <StatusBadge tone="neutral">
                                                    {item.module_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-[12px]">
                                                {item.coordinator_name ? (
                                                    <>
                                                        <span className="font-medium text-foreground">
                                                            {
                                                                item.coordinator_name
                                                            }
                                                        </span>
                                                        <span className="block text-[11px] text-muted-foreground">
                                                            {
                                                                item.coordinator_role
                                                            }
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-amber-700">
                                                        <AlertTriangle className="size-3.5" />
                                                        {item.coordinator_role}{' '}
                                                        belum diisi
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-center whitespace-nowrap">
                                                <StatusBadge tone="warning">
                                                    {item.missing_count}/
                                                    {item.total_schedules}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {item.missing_schedules.map(
                                                        (sched) =>
                                                            sched.url ? (
                                                                <Link
                                                                    key={
                                                                        sched.key
                                                                    }
                                                                    href={
                                                                        sched.url
                                                                    }
                                                                    className="inline-flex items-center gap-1 rounded border border-amber-200 bg-amber-50/70 px-2 py-0.5 text-[11px] font-medium text-amber-900 hover:bg-amber-100"
                                                                >
                                                                    {
                                                                        sched.label
                                                                    }
                                                                    <ExternalLink className="size-2.5" />
                                                                </Link>
                                                            ) : (
                                                                <span
                                                                    key={
                                                                        sched.key
                                                                    }
                                                                    className="inline-flex items-center rounded border border-border bg-muted/50 px-2 py-0.5 text-[11px] text-muted-foreground"
                                                                >
                                                                    {
                                                                        sched.label
                                                                    }
                                                                </span>
                                                            ),
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))
                            )}
                        </TableBody>
                    </Table>
                </div>
            )}

            {activeTab === 'mutasi' && data.mutasi_issues && (
                <div className="overflow-x-auto rounded-md border border-border">
                    {data.mutasi_issues.truncated && (
                        <TruncatedBanner
                            shown={data.mutasi_issues.items.length}
                            total={data.mutasi_issues.summary.total}
                        />
                    )}
                    <Table>
                        <TableHeader className="bg-secondary/70">
                            <TableRow>
                                <TableHead className="w-28 text-xs uppercase">
                                    Tanggal
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Shift
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Unit
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Penanggung Jawab
                                </TableHead>
                                <TableHead className="text-xs uppercase">
                                    Status Serah Terima
                                </TableHead>
                                <TableHead className="w-28 text-right text-xs uppercase">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filteredMutasis.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-6 text-center text-[13px] text-muted-foreground"
                                    >
                                        Semua lembar mutasi shift yang telah
                                        berakhir sudah diserahterimakan.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                filteredMutasis
                                    .slice(sliceStart, sliceEnd)
                                    .map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="text-[12px] whitespace-nowrap tabular-nums">
                                                {formatDateId(item.date)}
                                            </TableCell>
                                            <TableCell className="text-[12px] font-medium whitespace-nowrap">
                                                {item.shift_label}
                                            </TableCell>
                                            <TableCell className="text-[12px] font-medium whitespace-nowrap">
                                                {item.unit_name}
                                            </TableCell>
                                            <TableCell className="text-[12px]">
                                                {item.responsible &&
                                                item.responsible.regus.length >
                                                    0 ? (
                                                    <ResponsibleList
                                                        shifts={[
                                                            item.responsible,
                                                        ]}
                                                    />
                                                ) : (
                                                    <>
                                                        <span className="font-medium text-foreground">
                                                            {item.regu ?? '—'}
                                                        </span>
                                                        {item.leader_name && (
                                                            <span className="block text-[11px] text-muted-foreground">
                                                                Leader:{' '}
                                                                {
                                                                    item.leader_name
                                                                }
                                                            </span>
                                                        )}
                                                    </>
                                                )}
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                <StatusBadge
                                                    tone={
                                                        item.status ===
                                                        'belum_dibuat'
                                                            ? 'danger'
                                                            : 'warning'
                                                    }
                                                >
                                                    {item.status_label}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-right whitespace-nowrap">
                                                {item.url ? (
                                                    <Link
                                                        href={item.url}
                                                        className="inline-flex items-center gap-1 text-[12px] font-medium text-primary hover:underline"
                                                    >
                                                        Buka Mutasi
                                                        <ExternalLink className="size-3" />
                                                    </Link>
                                                ) : (
                                                    '—'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))
                            )}
                        </TableBody>
                    </Table>
                </div>
            )}

            {/* Pagination Footer */}
            {currentTotalItems > PAGE_SIZE && (
                <div className="flex flex-wrap items-center justify-between gap-2 pt-1 text-[12px] text-muted-foreground">
                    <span className="tabular-nums">
                        Menampilkan {sliceStart + 1}–
                        {Math.min(sliceEnd, currentTotalItems)} dari{' '}
                        {currentTotalItems.toLocaleString('id-ID')} data
                    </span>
                    <div className="flex items-center gap-1.5">
                        <button
                            type="button"
                            disabled={safePage <= 1}
                            onClick={() => setPage(safePage - 1)}
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded border border-border bg-background px-2 text-[12px] text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <ChevronLeft className="size-3.5" />
                            Prev
                        </button>
                        <span className="px-2 tabular-nums">
                            Hal {safePage} / {totalPages}
                        </span>
                        <button
                            type="button"
                            disabled={safePage >= totalPages}
                            onClick={() => setPage(safePage + 1)}
                            className="inline-flex h-7 cursor-pointer items-center gap-1 rounded border border-border bg-background px-2 text-[12px] text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Next
                            <ChevronRight className="size-3.5" />
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}

/** Lower-case names & regu of the responsible shifts, for the search box. */
function responsibleText(shifts: ResponsibleShift[]): string {
    return shifts
        .flatMap((shift) =>
            shift.regus.map(
                (regu) =>
                    `regu ${regu.regu} ${regu.leader_name ?? ''} ${regu.members.join(' ')}`,
            ),
        )
        .join(' ')
        .toLowerCase();
}

/** "Sore · Regu B — Budi (Leader Shift), Andi, Rudi" per shift (user, 2026-12-21). */
function ResponsibleList({ shifts }: { shifts: ResponsibleShift[] }) {
    return (
        <div className="flex flex-col gap-1">
            {shifts.map((shift) => (
                <div key={`${shift.date}-${shift.shift}`}>
                    <span className="text-[11px] text-muted-foreground">
                        {shift.role ? `${shift.role} · ` : ''}
                        Shift {shift.shift_label}
                        {shift.slots ? ` · ${shift.slots} jam` : ''}
                    </span>
                    {shift.regus.length === 0 ? (
                        <span className="block text-[12px] text-red-700 dark:text-red-400">
                            Jadwal Shift belum diisi
                        </span>
                    ) : (
                        shift.regus.map((regu) => (
                            <span
                                key={regu.regu}
                                className="block text-[12px] text-foreground"
                            >
                                <span className="font-semibold">
                                    Regu {regu.regu}
                                </span>
                                {' — '}
                                {regu.leader_name ? (
                                    <span className="font-medium">
                                        {regu.leader_name} (Leader Shift)
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground">
                                        Leader Shift belum ditetapkan
                                    </span>
                                )}
                                {regu.members.length > 0 && (
                                    <span className="text-muted-foreground">
                                        , {regu.members.join(', ')}
                                    </span>
                                )}
                            </span>
                        ))
                    )}
                </div>
            ))}
        </div>
    );
}

function EmptyOversightState({ message }: { message: string }) {
    return (
        <div className="rounded-md border border-dashed border-border py-8 text-center text-[13px] text-muted-foreground">
            {message}
        </div>
    );
}

function TruncatedBanner({ shown, total }: { shown: number; total: number }) {
    return (
        <div className="border-b border-amber-200 bg-amber-50/80 px-3 py-1.5 text-[11px] text-amber-900">
            Menampilkan {shown.toLocaleString('id-ID')} temuan terbaru dari
            total {total.toLocaleString('id-ID')} temuan. Gunakan filter unit
            atau pencarian untuk melihat data lebih spesifik.
        </div>
    );
}
