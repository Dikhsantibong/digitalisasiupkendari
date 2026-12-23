import { Head, router } from '@inertiajs/react';
import {
    FileSpreadsheet,
    FileText,
    Loader2,
    Save,
    SlidersHorizontal,
} from 'lucide-react';
import { useCallback, useState } from 'react';
import { toast } from 'sonner';
import { PhoneExportActions } from '@/components/export-actions';
import { InputDraftNotice } from '@/components/input-draft-notice';
import {
    MobileTimelineForm,
    TimelineField,
} from '@/components/mobile/timeline-form';
import type {
    TimelineCategory,
    TimelineDay,
} from '@/components/mobile/timeline-form';
import { OperasiSelect } from '@/components/operasi/filter-select';
import { Button } from '@/components/ui/button';
import { JadwalGrid } from '@/components/up-kendari/jadwal-grid';
import { JadwalSettingsDialog } from '@/components/up-kendari/jadwal-settings-dialog';
import {
    SheetPageHeader,
    UnsavedMark,
} from '@/components/up-kendari/sheet-page-header';
import { useInputDraft } from '@/hooks/use-input-draft';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { showValidationErrors } from '@/lib/form-errors';
import {
    jadwalWeeks,
    MONTHS,
    toggleWeek,
    weekLabel,
} from '@/lib/up-kendari-jadwal';
import type {
    JadwalDefinition,
    JadwalRow,
    JadwalSettings,
    JadwalSheet,
    JadwalStatus,
} from '@/lib/up-kendari-jadwal';
import upKendariJadwal from '@/routes/up-kendari/jadwal';
import jadwalSheet from '@/routes/up-kendari/jadwal/sheet';

export type JadwalSheetPageProps = {
    jadwal: JadwalDefinition;
    sheet: JadwalSheet;
    filters: { year: number };
    options: { years: number[] };
    can_write: boolean;
};

const PHONE_CATEGORIES: TimelineCategory[] = [
    {
        key: 'rencana',
        label: 'Rencana',
        onClass:
            'border-slate-900 bg-slate-900 text-white dark:border-slate-100 dark:bg-slate-100 dark:text-black',
    },
    {
        key: 'realisasi',
        label: 'Realisasi',
        onClass: 'border-emerald-600 bg-emerald-500 text-black',
    },
];

/**
 * A yearly jadwal of UP Kendari (user, 2026-12-24). The desktop edits the sheet
 * as it is printed; the phone opens read-only per week ("Ubah Jadwal").
 */
export function UpKendariJadwalSheetPage(props: JadwalSheetPageProps) {
    // Another sheet or year starts from its own saved data.
    return (
        <Sheet key={`${props.jadwal.key}-${props.filters.year}`} {...props} />
    );
}

function Sheet({
    jadwal,
    sheet,
    filters,
    options,
    can_write: canWrite,
}: JadwalSheetPageProps) {
    const compact = useCompactLayout();
    const [rows, setRows] = useState<JadwalRow[]>(sheet.rows);
    const [settings, setSettings] = useState<JadwalSettings>(sheet.settings);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);
    const [mobileEditing, setMobileEditing] = useState(false);

    const draft = useInputDraft({
        key: `up-kendari-jadwal:${jadwal.key}:${filters.year}`,
        value: { rows, settings },
        pristine: { rows: sheet.rows, settings: sheet.settings },
        onRestore: (value) => {
            setRows(value.rows);
            setSettings(value.settings);
            setDirty(value.rows !== sheet.rows);
        },
        enabled: canWrite,
        dirty,
    });

    const toggle = useCallback(
        (unitId: number, status: JadwalStatus, week: string) => {
            setRows((current) =>
                current.map((row) =>
                    row.unit_id === unitId
                        ? { ...row, [status]: toggleWeek(row[status], week) }
                        : row,
                ),
            );
            setDirty(true);
        },
        [],
    );

    const setTravel = useCallback((unitId: number, value: string) => {
        setRows((current) =>
            current.map((row) =>
                row.unit_id === unitId
                    ? { ...row, lama_perjalanan: value }
                    : row,
            ),
        );
        setDirty(true);
    }, []);

    const toggleRed = (week: string) => {
        setSettings((current) => ({
            ...current,
            red_weeks: toggleWeek(current.red_weeks, week),
        }));
        setDirty(true);
    };

    const save = () => {
        setSaving(true);
        router.post(
            jadwalSheet.store(jadwal.key).url,
            {
                year: filters.year,
                settings,
                rows: rows.map((row) => ({
                    unit_id: row.unit_id,
                    lama_perjalanan: row.lama_perjalanan,
                    rencana: row.rencana,
                    realisasi: row.realisasi,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: (page) => {
                    const saved = (
                        page.props as unknown as JadwalSheetPageProps
                    ).sheet;
                    setRows(saved.rows);
                    setSettings(saved.settings);
                    setDirty(false);
                    draft.clear();
                },
                onError: (errors) => showValidationErrors(errors),
                onFinish: () => setSaving(false),
            },
        );
    };

    const pdfUrl = jadwalSheet.pdf(jadwal.key, {
        query: { year: filters.year },
    }).url;

    const exportExcel = async () => {
        setExporting(true);

        try {
            const { downloadUpKendariJadwalExcel } =
                await import('@/lib/up-kendari-jadwal-excel');
            await downloadUpKendariJadwalExcel(jadwal, {
                year: filters.year,
                settings,
                rows,
            });
        } catch {
            toast.error('Gagal membuat file Excel. Coba lagi.');
        } finally {
            setExporting(false);
        }
    };

    const yearFilter = (
        <OperasiSelect
            label="Tahun"
            className={compact ? 'w-full' : 'w-32'}
            value={String(filters.year)}
            onChange={(year) =>
                router.get(
                    jadwalSheet.index(jadwal.key).url,
                    { year },
                    { preserveScroll: true, replace: true },
                )
            }
            options={options.years.map((year) => ({
                value: String(year),
                label: String(year),
            }))}
        />
    );
    const writing = canWrite && (!compact || mobileEditing || dirty);
    const writeButtons = writing && (
        <>
            <Button
                type="button"
                variant="outline"
                onClick={() => setSettingsOpen(true)}
            >
                <SlidersHorizontal className="size-4" /> Atur Lembar
            </Button>
            <Button type="button" onClick={save} disabled={saving || !dirty}>
                {saving ? (
                    <Loader2 className="size-4 animate-spin" />
                ) : (
                    <Save className="size-4" />
                )}
                {saving ? 'Menyimpan…' : 'Simpan'}
            </Button>
        </>
    );

    return (
        <>
            <Head title={`${jadwal.title} ${filters.year}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4 md:p-6">
                {compact ? (
                    <div className="flex flex-col gap-3">
                        {yearFilter}
                        <PhoneExportActions
                            pdfUrl={pdfUrl}
                            name={jadwal.title}
                        />
                    </div>
                ) : (
                    <>
                        <SheetPageHeader
                            back={upKendariJadwal.index()}
                            title={jadwal.title}
                            badges={['UP Kendari', String(filters.year)]}
                            description="Rencana dan realisasi per minggu di seluruh pembangkit. Daftar unit mengikuti Master Unit."
                        />
                        <div className="flex flex-wrap items-end gap-3 rounded-md border border-border bg-card p-3">
                            {yearFilter}
                            {dirty ? (
                                <UnsavedMark />
                            ) : (
                                canWrite && (
                                    <p className="pb-2 text-[13px] text-muted-foreground">
                                        Klik kotak minggu untuk mengisi, klik
                                        lagi untuk mengosongkan.
                                    </p>
                                )
                            )}
                            <div className="ml-auto flex flex-wrap items-center gap-2">
                                {writeButtons}
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={exportExcel}
                                    disabled={exporting}
                                >
                                    {exporting ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <FileSpreadsheet className="size-4 text-emerald-600" />
                                    )}
                                    {exporting ? 'Menyiapkan…' : 'Excel'}
                                </Button>
                                <Button variant="outline" asChild>
                                    <a
                                        href={pdfUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        title="Buka PDF di tab baru"
                                        onClick={() =>
                                            dirty &&
                                            toast.info(
                                                'Perubahan yang belum disimpan tidak ikut di PDF.',
                                            )
                                        }
                                    >
                                        <FileText className="size-4 text-rose-600" />
                                        PDF
                                    </a>
                                </Button>
                            </div>
                        </div>
                    </>
                )}

                <InputDraftNotice draft={draft} />

                {compact ? (
                    <>
                        {writeButtons && (
                            <div className="grid grid-cols-2 gap-2">
                                {writeButtons}
                            </div>
                        )}
                        <PhoneWeeks
                            settings={settings}
                            rows={rows}
                            year={filters.year}
                            canWrite={canWrite}
                            editing={mobileEditing}
                            onEditingChange={setMobileEditing}
                            onToggle={toggle}
                            onTravel={
                                jadwal.travel_column ? setTravel : undefined
                            }
                        />
                    </>
                ) : (
                    <JadwalGrid
                        definition={jadwal}
                        settings={settings}
                        rows={rows}
                        canWrite={canWrite}
                        onToggle={toggle}
                        onToggleRed={toggleRed}
                        onTravel={setTravel}
                    />
                )}
            </div>

            {settingsOpen && (
                <JadwalSettingsDialog
                    definition={jadwal}
                    settings={settings}
                    rows={rows}
                    onClose={() => setSettingsOpen(false)}
                    onApply={(next) => {
                        setSettings(next);
                        setDirty(true);
                    }}
                />
            )}
        </>
    );
}

/** The phone: pick a week, see or tick the units planned in it. */
function PhoneWeeks({
    settings,
    rows,
    year,
    canWrite,
    editing,
    onEditingChange,
    onToggle,
    onTravel,
}: {
    settings: JadwalSettings;
    rows: JadwalRow[];
    year: number;
    canWrite: boolean;
    editing: boolean;
    onEditingChange: (editing: boolean) => void;
    onToggle: (unitId: number, status: JadwalStatus, week: string) => void;
    /** Only on a sheet with the LAMA PERJALANAN column. */
    onTravel?: (unitId: number, value: string) => void;
}) {
    const weeks = jadwalWeeks(settings.five_week_months);
    const activityOf = (key: string) =>
        settings.activities.find((activity) => activity.week === key)?.label;
    const days: TimelineDay[] = weeks.map((week, index) => ({
        day: index + 1,
        dow: MONTHS[week.month - 1].slice(0, 3),
        is_red: settings.red_weeks.includes(week.key),
        label: `M${week.week}`,
        red_note: 'Minggu ini ditandai merah di jadwal',
    }));

    // This year opens on the running week, another year on its first plan.
    const [initialDay] = useState(() => {
        const today = new Date();
        const index =
            today.getFullYear() === year
                ? weeks.findIndex(
                      (week) =>
                          week.key ===
                          `${today.getMonth() + 1}-${Math.min(4, Math.ceil(today.getDate() / 7))}`,
                  )
                : weeks.findIndex((week) =>
                      rows.some((row) => row.rencana.includes(week.key)),
                  );

        return Math.max(0, index) + 1;
    });

    return (
        <MobileTimelineForm
            days={days}
            rows={rows}
            rowKey={(row) => row.unit_id}
            title={(row) => row.name}
            details={
                onTravel
                    ? (row) => (
                          <TimelineField
                              label="Lama perjalanan"
                              value={row.lama_perjalanan}
                              onChange={(value) => onTravel(row.unit_id, value)}
                              readOnly={!canWrite}
                          />
                      )
                    : undefined
            }
            sectionOf={(row) => row.group}
            isOn={(row, category, day) =>
                row[category as JadwalStatus].includes(weeks[day - 1].key)
            }
            onToggle={(row, category, day) => {
                const { key } = weeks[day - 1];
                const activity = activityOf(key);

                if (activity) {
                    toast.info(
                        `${weekLabel(key)} dipakai untuk ${activity}, jadi tidak bisa diisi per unit.`,
                    );

                    return;
                }

                onToggle(row.unit_id, category as JadwalStatus, key);
            }}
            categories={PHONE_CATEGORIES}
            readOnly={!canWrite}
            editing={editing}
            onEditingChange={onEditingChange}
            initialDay={initialDay}
            dayLabel={(day) => {
                const { key } = weeks[day.day - 1];
                const activity = activityOf(key);

                return activity
                    ? `${weekLabel(key)}: ${activity}`
                    : weekLabel(key);
            }}
            empty="Belum ada unit di Master Unit."
            emptyDay="Tidak ada unit yang dijadwalkan di minggu ini."
        />
    );
}
