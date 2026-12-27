import { Head, router, usePoll } from '@inertiajs/react';
import {
    CheckCircle2,
    Copy,
    Download,
    Eye,
    Loader2,
    Pencil,
    Plus,
    RefreshCw,
    Send,
    Trash2,
    Users,
    Wifi,
} from 'lucide-react';
import { Fragment, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { toast } from 'sonner';
import { BotTab } from '@/components/broadcast/bot-tab';
import type { Bot } from '@/components/broadcast/bot-tab';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { confirmAction, confirmDelete } from '@/lib/confirm-dialog';
import { copyText } from '@/lib/kepatuhan-whatsapp';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import broadcast from '@/routes/admin/broadcast';
import type { Tone } from '@/types';

type UnitOption = { id: number; name: string };

type TabKey = 'jadwal' | 'tujuan' | 'template' | 'riwayat' | 'bot';

type Template = {
    id: number;
    name: string;
    body: string;
    description: string | null;
    is_active: boolean;
};

type Target = {
    id: number;
    name: string;
    type: 'group' | 'number';
    destination: string;
    unit_id: number | null;
    unit_name: string | null;
    is_active: boolean;
};

type Schedule = {
    id: number;
    name: string;
    broadcast_template_id: number;
    template_name: string | null;
    frequency: 'harian' | 'per_jam';
    send_time: string;
    until_hour: number | null;
    days: number[];
    data_day: 'kemarin' | 'hari_ini';
    per_unit: boolean;
    unit_ids: number[];
    /** Hours of the data at which the infografis of each unit follows the text. */
    image_hours: number[];
    target_ids: number[];
    is_active: boolean;
    last_run_on: string | null;
    last_run_hour: string | null;
};

type LogStatus = 'pending' | 'retry' | 'sent' | 'manual' | 'manual_done';

type Log = {
    id: number;
    target_name: string;
    unit_name: string | null;
    destination: string;
    message: string;
    /** Sent as an infografis, with the message under it. */
    has_image: boolean;
    attempts: number;
    sent_via: string | null;
    error: string | null;
    data_date: string;
    data_slot: string | null;
    status: LogStatus;
    status_label: string;
    sent_at: string | null;
    created_at: string | null;
    next_attempt_at: string | null;
};

type GatewayNumber = {
    label: string;
    configured: boolean;
    connected: boolean | null;
    number?: string | null;
    quota?: string | null;
    expired?: string | null;
    package?: string | null;
    error: string | null;
};

type Gateway = { driver: string; numbers: GatewayNumber[] };

/** The server's cron: it sends the scheduled messages. */
type Scheduler = {
    running: boolean;
    last_run_at: string | null;
    /** Open pages of the app stand in for the cron. */
    web_fallback: boolean;
    cron: string;
};

/** The weather of the block [[blok:cuaca]], read at the coordinates of Lokasi Absensi. */
type Weather = {
    configured: boolean;
    /** null = not asked yet. */
    working: boolean | null;
    checked_at: string | null;
    error: string | null;
    units_without_location: string[];
};

type Props = {
    tab: TabKey;
    gateway: Gateway;
    scheduler: Scheduler;
    weather: Weather;
    bot: Bot;
    templates: Template[];
    targets: Target[];
    schedules: Schedule[];
    logs: Log[];
    units: UnitOption[];
    /** Units with an active mesin: the ones a message per unit is sent for. */
    data_unit_ids: number[];
    blocks: { key: string; label: string; description: string }[];
    placeholders: Record<string, string>;
    day_labels: Record<string, string>;
    data_days: Record<string, string>;
    frequencies: Record<string, string>;
    default_image_hours: number[];
    target_types: Record<string, string>;
};

const STATUS_TONE: Record<LogStatus, Tone> = {
    pending: 'info',
    retry: 'warning',
    sent: 'success',
    manual: 'danger',
    manual_done: 'neutral',
};

/** The Laporan Data Engine block: sent every hour, one message per unit. */
const HOURLY_BLOCK = '[[blok:data_engine]]';

const HOURS = Array.from({ length: 24 }, (_, hour) =>
    String(hour).padStart(2, '0'),
);

/** The hours a per_jam schedule covers (past midnight when it ends earlier). */
function hoursOf(schedule: Pick<Schedule, 'send_time' | 'until_hour'>) {
    const from = Number(schedule.send_time.slice(0, 2));
    const count = (((schedule.until_hour ?? 23) - from + 24) % 24) + 1;

    return Array.from({ length: count }, (_, i) => (from + i) % 24);
}

/** The hours at which it also sends the infografis: a Data Engine schedule, per unit. */
function imageHoursOf(
    schedule: Pick<
        Schedule,
        | 'broadcast_template_id'
        | 'frequency'
        | 'send_time'
        | 'until_hour'
        | 'per_unit'
        | 'image_hours'
    >,
    templates: Template[],
) {
    const canSend =
        schedule.frequency === 'per_jam' &&
        schedule.per_unit &&
        templates
            .find((t) => t.id === schedule.broadcast_template_id)
            ?.body.includes(HOURLY_BLOCK);

    return canSend
        ? hoursOf(schedule).filter((h) => schedule.image_hours.includes(h))
        : [];
}

/** How many messages one run of the schedule sends. */
function messagesOf(
    schedule: Pick<Schedule, 'target_ids' | 'per_unit' | 'unit_ids'>,
    targets: Target[],
    dataUnitIds: number[],
) {
    // The units chosen on the schedule decide, else the unit of the destination.
    const unitsOf = (target: Target) => {
        if (schedule.per_unit && schedule.unit_ids.length) {
            return schedule.unit_ids.filter((id) => dataUnitIds.includes(id))
                .length;
        }

        return schedule.per_unit && target.unit_id === null
            ? dataUnitIds.length
            : 1;
    };

    return targets
        .filter((t) => t.is_active && schedule.target_ids.includes(t.id))
        .reduce((total, t) => total + unitsOf(t), 0);
}

/** The Laravel XSRF cookie for a fetch POST (Inertia sends it the same way). */
const xsrfToken = (): string =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );

/**
 * Broadcast WhatsApp otomatis (user, 2026-12-21): jadwal harian, tujuan grup,
 * template chat dengan blok data, dan riwayat — pesan yang gagal dikirim
 * (nomor diblokir/terputus) bisa disalin dan ditempel manual di sini.
 */
export default function BroadcastPage(props: Props) {
    const [tab, setTab] = useState<TabKey>(props.tab);
    const sending = props.logs.some((log) => log.status === 'pending');
    const { start, stop } = usePoll(
        4000,
        { only: ['logs', 'scheduler'] },
        { autoStart: false },
    );

    // Riwayat follows the messages while they are being sent.
    useEffect(() => {
        if (tab === 'riwayat' && sending) {
            start();
        } else {
            stop();
        }
    }, [tab, sending, start, stop]);

    const tabs: { key: TabKey; label: string; count?: number }[] = [
        { key: 'jadwal', label: 'Jadwal', count: props.schedules.length },
        { key: 'tujuan', label: 'Tujuan Grup', count: props.targets.length },
        {
            key: 'template',
            label: 'Template Pesan',
            count: props.templates.length,
        },
        {
            key: 'riwayat',
            label: 'Riwayat',
            count:
                props.logs.filter((log) => log.status === 'manual').length ||
                undefined,
        },
        { key: 'bot', label: 'Bot' },
    ];

    return (
        <>
            <Head title="Broadcast WhatsApp" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Broadcast WhatsApp"
                    description="Kirim laporan harian atau per jam otomatis ke grup WhatsApp lewat Fonnte. Jika nomor diblokir atau terputus, pesan dialihkan ke nomor cadangan, lalu ke kirim manual."
                />

                <GatewayCard
                    gateway={props.gateway}
                    scheduler={props.scheduler}
                    weather={props.weather}
                />
                {!props.scheduler.running && (
                    <SchedulerWarning scheduler={props.scheduler} />
                )}

                <div className="flex flex-wrap gap-1 border-b border-border">
                    {tabs.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            onClick={() => setTab(item.key)}
                            className={cn(
                                '-mb-px cursor-pointer border-b-2 px-3 py-2 text-sm font-medium',
                                tab === item.key
                                    ? 'border-primary text-foreground'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {item.label}
                            {item.count !== undefined && (
                                <span
                                    className={cn(
                                        'ml-1.5 rounded px-1.5 text-xs',
                                        item.key === 'riwayat'
                                            ? 'bg-destructive/10 text-destructive'
                                            : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {item.count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {tab === 'jadwal' && (
                    <SchedulesTab {...props} onSent={() => setTab('riwayat')} />
                )}
                {tab === 'tujuan' && <TargetsTab {...props} />}
                {tab === 'template' && <TemplatesTab {...props} />}
                {tab === 'riwayat' && <LogsTab logs={props.logs} />}
                {tab === 'bot' && <BotTab bot={props.bot} />}
            </div>
        </>
    );
}

/** Nothing is sent by itself while the server's cron does not run. */
function SchedulerWarning({ scheduler }: { scheduler: Scheduler }) {
    const copy = async () => {
        if (await copyText(scheduler.cron)) {
            toast.success('Baris cron disalin.');
        } else {
            toast.error('Gagal menyalin. Coba lagi.');
        }
    };

    return (
        <div className="rounded-md border border-amber-500/40 bg-amber-500/10 p-4">
            <p className="text-sm font-semibold">
                Penjadwal server (cron) tidak berjalan
                {scheduler.last_run_at && ` sejak ${scheduler.last_run_at}`}
            </p>
            <p className="mt-1 text-sm text-muted-foreground">
                {scheduler.web_fallback
                    ? 'Untuk sementara pesan terjadwal hanya terkirim selama ada pengguna yang membuka aplikasi. Agar selalu tepat waktu, pasang baris ini di server lewat crontab -e:'
                    : 'Pesan terjadwal tidak terkirim sendiri. Kirim sekarang tetap berfungsi. Pasang baris ini di server lewat crontab -e:'}
            </p>
            <div className="mt-3 flex items-center gap-2">
                <code className="min-w-0 flex-1 overflow-x-auto rounded-md border border-border bg-card px-3 py-2 text-xs whitespace-nowrap">
                    {scheduler.cron}
                </code>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    title="Salin baris cron"
                    onClick={copy}
                >
                    <Copy className="size-4" />
                </Button>
            </div>
        </div>
    );
}

function GatewayCard({
    gateway: initial,
    scheduler,
    weather,
}: {
    gateway: Gateway;
    scheduler: Scheduler;
    weather: Weather;
}) {
    const [gateway, setGateway] = useState(initial);
    const [checking, setChecking] = useState(false);

    const check = async () => {
        setChecking(true);

        try {
            const response = await fetch(broadcast.status().url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            setGateway((await response.json()) as Gateway);
        } catch {
            toast.error('Gagal membaca status. Coba lagi.');
        } finally {
            setChecking(false);
        }
    };

    return (
        <div className="flex flex-wrap items-start gap-4 rounded-md border border-border bg-card p-4">
            <div className="min-w-48 flex-1">
                <div className="text-xs font-medium text-muted-foreground">
                    Pengirim
                </div>
                <div className="mt-1 text-sm font-semibold">
                    {gateway.driver === 'fonnte'
                        ? 'Fonnte (kirim sungguhan)'
                        : 'Mode log — pesan hanya dicatat, tidak dikirim'}
                </div>
                {scheduler.running && (
                    <p className="mt-1 text-xs text-muted-foreground">
                        Penjadwal server berjalan, terakhir{' '}
                        {scheduler.last_run_at}
                    </p>
                )}
                {gateway.driver !== 'fonnte' && (
                    <p className="mt-1 text-xs text-muted-foreground">
                        Untuk mengirim sungguhan, isi
                        WA_BROADCAST_DRIVER=fonnte, FONNTE_TOKEN dan
                        (disarankan) FONNTE_BACKUP_TOKEN di .env server.
                    </p>
                )}
            </div>
            {gateway.numbers.map((number) => (
                <div
                    key={number.label}
                    className="min-w-48 rounded-md border border-border px-3 py-2"
                >
                    <div className="text-xs font-medium text-muted-foreground capitalize">
                        Nomor {number.label}
                    </div>
                    <div className="mt-1 flex items-center gap-2 text-sm">
                        {!number.configured ? (
                            <StatusBadge tone="neutral">
                                Belum diatur
                            </StatusBadge>
                        ) : number.connected === true ? (
                            <StatusBadge tone="success">Terhubung</StatusBadge>
                        ) : number.connected === false ? (
                            <StatusBadge tone="danger">Terputus</StatusBadge>
                        ) : (
                            <StatusBadge tone="info">Diatur</StatusBadge>
                        )}
                        {number.number && (
                            <span className="text-muted-foreground">
                                {number.number}
                            </span>
                        )}
                    </div>
                    {(number.quota || number.expired) && (
                        <div className="mt-1 text-xs text-muted-foreground">
                            {number.package && `${number.package} · `}
                            {number.quota && `Kuota ${number.quota}`}
                            {number.expired && ` · s.d. ${number.expired}`}
                        </div>
                    )}
                    {number.error && (
                        <div className="mt-1 max-w-64 text-xs text-destructive">
                            {number.error}
                        </div>
                    )}
                </div>
            ))}
            <WeatherBox weather={weather} />
            {gateway.driver === 'fonnte' && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={check}
                    disabled={checking}
                    className="gap-1.5 self-center"
                >
                    {checking ? (
                        <Loader2 className="size-4 animate-spin" />
                    ) : (
                        <Wifi className="size-4" />
                    )}
                    Cek koneksi
                </Button>
            )}
        </div>
    );
}

function WeatherBox({ weather }: { weather: Weather }) {
    const missing = weather.units_without_location;

    return (
        <div className="min-w-48 rounded-md border border-border px-3 py-2">
            <div className="text-xs font-medium text-muted-foreground">
                Data cuaca
            </div>
            <div className="mt-1 flex items-center gap-2 text-sm">
                {!weather.configured ? (
                    <StatusBadge tone="neutral">Belum diatur</StatusBadge>
                ) : weather.working === null ? (
                    <StatusBadge tone="info">Diatur</StatusBadge>
                ) : weather.working ? (
                    <StatusBadge tone="success">Aktif</StatusBadge>
                ) : (
                    <StatusBadge tone="danger">Bermasalah</StatusBadge>
                )}
                {weather.configured && (
                    <span className="text-muted-foreground">OpenWeather</span>
                )}
            </div>
            {weather.checked_at && (
                <div className="mt-1 text-xs text-muted-foreground">
                    Terakhir diambil {weather.checked_at}
                </div>
            )}
            {!weather.configured && (
                <div className="mt-1 max-w-64 text-xs text-muted-foreground">
                    Isi OPENWEATHER_API_KEY di .env server. Sebelum itu pesan
                    terkirim tanpa cuaca.
                </div>
            )}
            {weather.error && (
                <div className="mt-1 max-w-64 text-xs text-destructive">
                    {weather.error}
                </div>
            )}
            {weather.configured && missing.length > 0 && (
                <div className="mt-1 max-w-64 text-xs text-muted-foreground">
                    Titik koordinat belum diatur di Lokasi Absensi:{' '}
                    {missing.join(', ')}
                </div>
            )}
        </div>
    );
}

function DeleteButton({ url, label }: { url: string; label: string }) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon"
            title={`Hapus ${label}`}
            onClick={async () => {
                if (
                    await confirmDelete(
                        `Hapus ${label}?`,
                        'Tindakan ini tidak dapat dibatalkan.',
                    )
                ) {
                    router.delete(url, { preserveScroll: true });
                }
            }}
        >
            <Trash2 className="size-4 text-destructive" />
        </Button>
    );
}

function EmptyRow({
    colSpan,
    children,
}: {
    colSpan: number;
    children: ReactNode;
}) {
    return (
        <TableRow>
            <TableCell
                colSpan={colSpan}
                className="py-8 text-center text-sm text-muted-foreground"
            >
                {children}
            </TableCell>
        </TableRow>
    );
}

/* ----------------------------------------------------------------- Jadwal */

function SchedulesTab({
    schedules,
    templates,
    targets,
    units,
    data_unit_ids,
    day_labels,
    data_days,
    frequencies,
    default_image_hours,
    onSent,
}: Props & { onSent: () => void }) {
    const [editing, setEditing] = useState<Schedule | 'new' | null>(null);
    const targetName = (id: number) =>
        targets.find((t) => t.id === id)?.name ?? `#${id}`;

    return (
        <section className="flex flex-col gap-3">
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    Jadwal dijalankan otomatis pada jamnya (WITA). Jika server
                    sempat mati, pesan harian tetap dikirim sekali di hari yang
                    sama; pesan per jam dilanjutkan dari jam berikutnya.
                </p>
                <Button
                    type="button"
                    onClick={() => setEditing('new')}
                    disabled={templates.length === 0 || targets.length === 0}
                    title={
                        templates.length === 0 || targets.length === 0
                            ? 'Buat template dan tujuan grup lebih dulu'
                            : undefined
                    }
                    className="gap-1.5"
                >
                    <Plus className="size-4" /> Tambah Jadwal
                </Button>
            </div>
            <div className="rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nama</TableHead>
                            <TableHead>Jam</TableHead>
                            <TableHead>Hari</TableHead>
                            <TableHead>Template</TableHead>
                            <TableHead>Tujuan</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {schedules.length === 0 && (
                            <EmptyRow colSpan={7}>
                                Belum ada jadwal. Buat template dan tujuan grup,
                                lalu tambahkan jadwal.
                            </EmptyRow>
                        )}
                        {schedules.map((schedule) => (
                            <TableRow key={schedule.id}>
                                <TableCell className="font-medium">
                                    {schedule.name}
                                    <div className="text-xs text-muted-foreground">
                                        {schedule.frequency === 'per_jam'
                                            ? 'Data jam terakhir'
                                            : data_days[schedule.data_day]}
                                        {schedule.per_unit &&
                                            ' · satu pesan per unit'}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    {schedule.frequency === 'per_jam' ? (
                                        <>
                                            Setiap jam
                                            <div className="text-xs whitespace-nowrap text-muted-foreground">
                                                {`${schedule.send_time}–${HOURS[schedule.until_hour ?? 23]}:${schedule.send_time.slice(3)} WITA`}
                                            </div>
                                            {imageHoursOf(schedule, templates)
                                                .length > 0 && (
                                                <div className="text-xs text-muted-foreground">
                                                    {`Gambar jam ${imageHoursOf(
                                                        schedule,
                                                        templates,
                                                    )
                                                        .map((h) => HOURS[h])
                                                        .join(', ')}`}
                                                </div>
                                            )}
                                        </>
                                    ) : (
                                        `${schedule.send_time} WITA`
                                    )}
                                </TableCell>
                                <TableCell className="text-xs">
                                    {schedule.days.length === 0
                                        ? 'Setiap hari'
                                        : schedule.days
                                              .map((d) =>
                                                  day_labels[d]?.slice(0, 3),
                                              )
                                              .join(', ')}
                                </TableCell>
                                <TableCell>{schedule.template_name}</TableCell>
                                <TableCell className="max-w-64 text-xs">
                                    {schedule.target_ids
                                        .map(targetName)
                                        .join(', ')}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        tone={
                                            schedule.is_active
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {schedule.is_active
                                            ? 'Aktif'
                                            : 'Nonaktif'}
                                    </StatusBadge>
                                    {schedule.last_run_on && (
                                        <div className="mt-1 text-xs text-muted-foreground">
                                            Terakhir {schedule.last_run_on}{' '}
                                            {schedule.last_run_hour}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        title="Kirim sekarang"
                                        onClick={async () => {
                                            const count = messagesOf(
                                                schedule,
                                                targets,
                                                data_unit_ids,
                                            );
                                            const images = imageHoursOf(
                                                schedule,
                                                templates,
                                            ).length
                                                ? ` dan ${count} gambar`
                                                : '';

                                            if (
                                                await confirmAction({
                                                    title: `Kirim "${schedule.name}" sekarang?`,
                                                    description: `${count} pesan${images} ke ${schedule.target_ids.length} tujuan.`,
                                                    confirmLabel: 'Kirim',
                                                })
                                            ) {
                                                router.post(
                                                    broadcast.schedules.run(
                                                        schedule.id,
                                                    ).url,
                                                    {},
                                                    { onSuccess: onSent },
                                                );
                                            }
                                        }}
                                    >
                                        <Send className="size-4" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        title="Ubah"
                                        onClick={() => setEditing(schedule)}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <DeleteButton
                                        url={
                                            broadcast.schedules.destroy(
                                                schedule.id,
                                            ).url
                                        }
                                        label={`jadwal ${schedule.name}`}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {editing && (
                <ScheduleDialog
                    schedule={editing === 'new' ? null : editing}
                    templates={templates}
                    targets={targets}
                    units={units.filter((unit) =>
                        data_unit_ids.includes(unit.id),
                    )}
                    dayLabels={day_labels}
                    dataDays={data_days}
                    frequencies={frequencies}
                    defaultImageHours={default_image_hours}
                    onClose={() => setEditing(null)}
                />
            )}
        </section>
    );
}

function ScheduleDialog({
    schedule,
    templates,
    targets,
    units,
    dayLabels,
    dataDays,
    frequencies,
    defaultImageHours,
    onClose,
}: {
    schedule: Schedule | null;
    templates: Template[];
    targets: Target[];
    units: UnitOption[];
    dayLabels: Record<string, string>;
    dataDays: Record<string, string>;
    frequencies: Record<string, string>;
    defaultImageHours: number[];
    onClose: () => void;
}) {
    // A new schedule starts with the timing its template is made for.
    const timingFor = (
        templateId: number,
    ): Pick<
        Schedule,
        'frequency' | 'send_time' | 'until_hour' | 'per_unit' | 'image_hours'
    > =>
        templates.find((t) => t.id === templateId)?.body.includes(HOURLY_BLOCK)
            ? {
                  frequency: 'per_jam',
                  send_time: '00:30',
                  until_hour: 23,
                  per_unit: true,
                  image_hours: defaultImageHours,
              }
            : {
                  frequency: 'harian',
                  send_time: '07:00',
                  until_hour: null,
                  per_unit: false,
                  image_hours: [],
              };
    const [form, setForm] = useState({
        ...timingFor(templates[0]?.id ?? 0),
        ...(schedule && {
            frequency: schedule.frequency,
            send_time: schedule.send_time,
            until_hour: schedule.until_hour,
            per_unit: schedule.per_unit,
            image_hours: schedule.image_hours,
        }),
        name: schedule?.name ?? '',
        broadcast_template_id:
            schedule?.broadcast_template_id ?? templates[0]?.id ?? 0,
        days: schedule?.days ?? [],
        data_day: schedule?.data_day ?? 'kemarin',
        unit_ids: schedule?.unit_ids ?? [],
        target_ids: schedule?.target_ids ?? [],
        is_active: schedule?.is_active ?? true,
    });
    const hourly = form.frequency === 'per_jam';
    const [fromHour, minute] = form.send_time.split(':');
    const perRun = messagesOf(
        form,
        targets,
        units.map((unit) => unit.id),
    );
    const canSendImages =
        hourly &&
        form.per_unit &&
        templates
            .find((t) => t.id === form.broadcast_template_id)
            ?.body.includes(HOURLY_BLOCK) === true;
    const imagesPerDay = perRun * imageHoursOf(form, templates).length;
    const perDay = perRun * (hourly ? hoursOf(form).length : 1) + imagesPerDay;
    // The infografis is shown for one of the units the schedule sends.
    const sampleUnit =
        units.find((unit) =>
            form.unit_ids.length
                ? form.unit_ids.includes(unit.id)
                : targets.some(
                      (t) =>
                          form.target_ids.includes(t.id) &&
                          t.unit_id === unit.id,
                  ),
        ) ?? units[0];
    const [sample, setSample] = useState<UnitOption | null>(null);
    const setMinute = (value: string) => {
        const next = Math.min(59, Math.max(0, Math.trunc(Number(value)) || 0));

        setForm({
            ...form,
            send_time: `${fromHour}:${String(next).padStart(2, '0')}`,
        });
    };
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const toggle = (list: number[], value: number) =>
        list.includes(value)
            ? list.filter((v) => v !== value)
            : [...list, value];

    const submit = () => {
        setSaving(true);
        const options = {
            preserveScroll: true,
            onError: (e: Record<string, string>) => setErrors(e),
            onSuccess: onClose,
            onFinish: () => setSaving(false),
        };

        if (schedule) {
            router.put(
                broadcast.schedules.update(schedule.id).url,
                form,
                options,
            );
        } else {
            router.post(broadcast.schedules.store().url, form, options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {schedule ? 'Ubah Jadwal' : 'Tambah Jadwal'}
                    </DialogTitle>
                    <DialogDescription>
                        Template dikirim otomatis ke tujuan yang dipilih (WITA).
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-3">
                    <Field label="Nama jadwal" error={errors.name}>
                        <Input
                            value={form.name}
                            onChange={(e) =>
                                setForm({ ...form, name: e.target.value })
                            }
                            placeholder="mis. Laporan harian pagi"
                        />
                    </Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field
                            label="Template"
                            error={errors.broadcast_template_id}
                        >
                            <Dropdown
                                value={String(form.broadcast_template_id)}
                                options={templates.map((t) => [
                                    String(t.id),
                                    t.is_active
                                        ? t.name
                                        : `${t.name} (nonaktif)`,
                                ])}
                                onChange={(value) =>
                                    setForm({
                                        ...form,
                                        broadcast_template_id: Number(value),
                                        ...(!schedule &&
                                            timingFor(Number(value))),
                                    })
                                }
                            />
                        </Field>
                        <Field label="Frekuensi" error={errors.frequency}>
                            <Dropdown
                                value={form.frequency}
                                options={Object.entries(frequencies)}
                                onChange={(value) =>
                                    setForm({
                                        ...form,
                                        frequency:
                                            value as Schedule['frequency'],
                                    })
                                }
                            />
                        </Field>
                    </div>
                    {hourly ? (
                        <div>
                            <div className="grid grid-cols-3 gap-3">
                                <Field
                                    label="Dari jam"
                                    error={errors.send_time}
                                >
                                    <Dropdown
                                        value={fromHour}
                                        options={HOURS.map((h) => [
                                            h,
                                            `${h}.00`,
                                        ])}
                                        onChange={(value) =>
                                            setForm({
                                                ...form,
                                                send_time: `${value}:${minute}`,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Sampai jam"
                                    error={errors.until_hour}
                                >
                                    <Dropdown
                                        value={HOURS[form.until_hour ?? 23]}
                                        options={HOURS.map((h) => [
                                            h,
                                            `${h}.00`,
                                        ])}
                                        onChange={(value) =>
                                            setForm({
                                                ...form,
                                                until_hour: Number(value),
                                            })
                                        }
                                    />
                                </Field>
                                <Field label="Menit ke-">
                                    <Input
                                        type="number"
                                        min={0}
                                        max={59}
                                        value={Number(minute)}
                                        onChange={(e) =>
                                            setMinute(e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {`Contoh: pukul 14.${minute} mengirim data logsheet jam 14.00. Beri waktu operator mengisi jam itu lebih dulu.`}
                            </p>
                        </div>
                    ) : (
                        <div className="grid grid-cols-2 gap-3">
                            <Field
                                label="Jam kirim (WITA)"
                                error={errors.send_time}
                            >
                                <Input
                                    type="time"
                                    value={form.send_time}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            send_time: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                            <Field
                                label="Data yang dikirim"
                                error={errors.data_day}
                            >
                                <Dropdown
                                    value={form.data_day}
                                    options={Object.entries(dataDays)}
                                    onChange={(value) =>
                                        setForm({
                                            ...form,
                                            data_day:
                                                value as Schedule['data_day'],
                                        })
                                    }
                                />
                            </Field>
                        </div>
                    )}
                    <Field
                        label="Hari (kosongkan = setiap hari)"
                        error={errors.days}
                    >
                        <div className="flex flex-wrap gap-3">
                            {Object.entries(dayLabels).map(([value, label]) => (
                                <label
                                    key={value}
                                    className="flex items-center gap-1.5 text-sm"
                                >
                                    <Checkbox
                                        checked={form.days.includes(
                                            Number(value),
                                        )}
                                        onCheckedChange={() =>
                                            setForm({
                                                ...form,
                                                days: toggle(
                                                    form.days,
                                                    Number(value),
                                                ),
                                            })
                                        }
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                    </Field>
                    <Field label="Tujuan" error={errors.target_ids}>
                        <div className="grid max-h-44 gap-1.5 overflow-y-auto rounded-md border border-border p-2">
                            {targets.map((target) => (
                                <label
                                    key={target.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.target_ids.includes(
                                            target.id,
                                        )}
                                        onCheckedChange={() =>
                                            setForm({
                                                ...form,
                                                target_ids: toggle(
                                                    form.target_ids,
                                                    target.id,
                                                ),
                                            })
                                        }
                                    />
                                    {target.name}
                                    <span className="text-xs text-muted-foreground">
                                        {form.per_unit && form.unit_ids.length
                                            ? 'Unit yang ditandai'
                                            : (target.unit_name ??
                                              'Semua unit')}
                                        {target.is_active ? '' : ' · nonaktif'}
                                    </span>
                                </label>
                            ))}
                        </div>
                    </Field>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.per_unit}
                            onCheckedChange={(checked) =>
                                setForm({
                                    ...form,
                                    per_unit: checked === true,
                                })
                            }
                        />
                        Satu pesan per unit
                    </label>
                    {form.per_unit && (
                        <Field
                            label="Unit yang dikirim (kosongkan = sesuai unit tujuan)"
                            error={errors.unit_ids}
                        >
                            <div className="grid max-h-44 gap-1.5 overflow-y-auto rounded-md border border-border p-2 sm:grid-cols-2">
                                {units.map((unit) => (
                                    <label
                                        key={unit.id}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.unit_ids.includes(
                                                unit.id,
                                            )}
                                            onCheckedChange={() =>
                                                setForm({
                                                    ...form,
                                                    unit_ids: toggle(
                                                        form.unit_ids,
                                                        unit.id,
                                                    ),
                                                })
                                            }
                                        />
                                        {unit.name}
                                    </label>
                                ))}
                            </div>
                        </Field>
                    )}
                    {canSendImages && (
                        <div className="grid gap-2">
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.image_hours.length > 0}
                                    onCheckedChange={(checked) =>
                                        setForm({
                                            ...form,
                                            image_hours:
                                                checked === true
                                                    ? defaultImageHours
                                                    : [],
                                        })
                                    }
                                />
                                Kirim juga gambar infografis tiap unit
                            </label>
                            {form.image_hours.length > 0 && (
                                <>
                                    <Field
                                        label="Gambar untuk data jam"
                                        error={errors.image_hours}
                                    >
                                        <div className="grid grid-cols-4 gap-1.5 rounded-md border border-border p-2 sm:grid-cols-6">
                                            {hoursOf(form).map((hour) => (
                                                <label
                                                    key={hour}
                                                    className="flex items-center gap-1.5 text-sm tabular-nums"
                                                >
                                                    <Checkbox
                                                        checked={form.image_hours.includes(
                                                            hour,
                                                        )}
                                                        onCheckedChange={() =>
                                                            setForm({
                                                                ...form,
                                                                image_hours:
                                                                    toggle(
                                                                        form.image_hours,
                                                                        hour,
                                                                    ),
                                                            })
                                                        }
                                                    />
                                                    {HOURS[hour]}.00
                                                </label>
                                            ))}
                                        </div>
                                    </Field>
                                    <p className="text-xs text-muted-foreground">
                                        Gambar dikirim setelah pesan teks jam
                                        itu, dengan angka yang sama. Nomor
                                        pengirim perlu paket Fonnte Super,
                                        Advanced, atau Ultra.
                                    </p>
                                    {sampleUnit && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="w-fit gap-1.5"
                                            onClick={() =>
                                                setSample(
                                                    sample ? null : sampleUnit,
                                                )
                                            }
                                        >
                                            <Eye className="size-4" />
                                            {sample
                                                ? 'Tutup contoh gambar'
                                                : 'Lihat contoh gambar'}
                                        </Button>
                                    )}
                                    {sample && (
                                        <Infographic
                                            src={
                                                broadcast.sampleImage({
                                                    query: {
                                                        unit_id: sample.id,
                                                    },
                                                }).url
                                            }
                                            title={`Contoh ${sample.name}, data jam terakhir`}
                                        />
                                    )}
                                </>
                            )}
                        </div>
                    )}
                    {perDay > 1 && (
                        <p className="rounded-md bg-secondary px-3 py-2 text-xs text-muted-foreground">
                            {`${hourly ? `${perRun} pesan setiap jam, ` : ''}${perDay} pesan sehari${imagesPerDay ? ` termasuk ${imagesPerDay} gambar` : ''}, ± ${(perDay * 30).toLocaleString('id-ID')} per 30 hari. Pastikan kuota paket Fonnte mencukupi.`}
                        </p>
                    )}
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.is_active}
                            onCheckedChange={(checked) =>
                                setForm({
                                    ...form,
                                    is_active: checked === true,
                                })
                            }
                        />
                        Jadwal aktif
                    </label>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="button" onClick={submit} disabled={saving}>
                        {saving && <Loader2 className="size-4 animate-spin" />}{' '}
                        Simpan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ----------------------------------------------------------------- Tujuan */

function TargetsTab({ targets, units, target_types, gateway }: Props) {
    const [editing, setEditing] = useState<Target | 'new' | null>(null);

    return (
        <section className="flex flex-col gap-3">
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    Nomor broadcast (dan nomor cadangan) harus sudah menjadi
                    anggota grup tujuan. Data unit dipakai bila jadwalnya tidak
                    menandai unit sendiri.
                </p>
                <Button
                    type="button"
                    onClick={() => setEditing('new')}
                    className="gap-1.5"
                >
                    <Plus className="size-4" /> Tambah Tujuan
                </Button>
            </div>
            <div className="rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nama</TableHead>
                            <TableHead>Jenis</TableHead>
                            <TableHead>ID Grup / Nomor</TableHead>
                            <TableHead>Data Unit</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {targets.length === 0 && (
                            <EmptyRow colSpan={6}>
                                Belum ada tujuan grup.
                            </EmptyRow>
                        )}
                        {targets.map((target) => (
                            <TableRow key={target.id}>
                                <TableCell className="font-medium">
                                    {target.name}
                                </TableCell>
                                <TableCell>
                                    {target_types[target.type]}
                                </TableCell>
                                <TableCell className="font-mono text-xs">
                                    {target.destination}
                                </TableCell>
                                <TableCell>
                                    {target.unit_name ?? 'Semua unit'}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        tone={
                                            target.is_active
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {target.is_active
                                            ? 'Aktif'
                                            : 'Nonaktif'}
                                    </StatusBadge>
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        title="Ubah"
                                        onClick={() => setEditing(target)}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <DeleteButton
                                        url={
                                            broadcast.targets.destroy(target.id)
                                                .url
                                        }
                                        label={`tujuan ${target.name}`}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {editing && (
                <TargetDialog
                    target={editing === 'new' ? null : editing}
                    units={units}
                    types={target_types}
                    canFetchGroups={gateway.driver === 'fonnte'}
                    onClose={() => setEditing(null)}
                />
            )}
        </section>
    );
}

function TargetDialog({
    target,
    units,
    types,
    canFetchGroups,
    onClose,
}: {
    target: Target | null;
    units: UnitOption[];
    types: Record<string, string>;
    canFetchGroups: boolean;
    onClose: () => void;
}) {
    const [form, setForm] = useState({
        name: target?.name ?? '',
        type: target?.type ?? 'group',
        destination: target?.destination ?? '',
        unit_id: target?.unit_id ?? null,
        is_active: target?.is_active ?? true,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [groups, setGroups] = useState<{ id: string; name: string }[] | null>(
        null,
    );
    const [loadingGroups, setLoadingGroups] = useState(false);

    const fetchGroups = async (refresh: boolean) => {
        setLoadingGroups(true);

        try {
            const response = await fetch(
                broadcast.groups(
                    refresh ? { query: { perbarui: 1 } } : undefined,
                ).url,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );
            const data = (await response.json()) as {
                groups: { id: string; name: string }[];
                error?: string;
            };

            if (!response.ok) {
                toast.error(data.error ?? 'Gagal mengambil daftar grup.');
            } else {
                setGroups(data.groups);
            }
        } catch {
            toast.error('Gagal mengambil daftar grup.');
        } finally {
            setLoadingGroups(false);
        }
    };

    const submit = () => {
        setSaving(true);
        const options = {
            preserveScroll: true,
            onError: (e: Record<string, string>) => setErrors(e),
            onSuccess: onClose,
            onFinish: () => setSaving(false),
        };

        if (target) {
            router.put(broadcast.targets.update(target.id).url, form, options);
        } else {
            router.post(broadcast.targets.store().url, form, options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {target ? 'Ubah Tujuan' : 'Tambah Tujuan'}
                    </DialogTitle>
                    <DialogDescription>
                        Grup WhatsApp memakai ID dari Fonnte (berakhiran @g.us).
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-3">
                    <Field label="Nama" error={errors.name}>
                        <Input
                            value={form.name}
                            onChange={(e) =>
                                setForm({ ...form, name: e.target.value })
                            }
                            placeholder="mis. WAG Operasi PLTD Wua-Wua"
                        />
                    </Field>
                    <Field label="Jenis" error={errors.type}>
                        <Dropdown
                            value={form.type}
                            options={Object.entries(types)}
                            onChange={(value) =>
                                setForm({
                                    ...form,
                                    type: value as Target['type'],
                                })
                            }
                        />
                    </Field>
                    <Field
                        label={
                            form.type === 'group' ? 'ID grup' : 'Nomor WhatsApp'
                        }
                        error={errors.destination}
                    >
                        <div className="flex gap-2">
                            <Input
                                value={form.destination}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        destination: e.target.value,
                                    })
                                }
                                placeholder={
                                    form.type === 'group'
                                        ? '120363xxxxxxxx@g.us'
                                        : '081234567890'
                                }
                                className="font-mono"
                            />
                            {form.type === 'group' && canFetchGroups && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => fetchGroups(false)}
                                    disabled={loadingGroups}
                                    className="shrink-0 gap-1.5"
                                >
                                    {loadingGroups ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <Users className="size-4" />
                                    )}
                                    Ambil daftar grup
                                </Button>
                            )}
                        </div>
                        {groups && (
                            <div className="mt-2 grid max-h-40 gap-1 overflow-y-auto rounded-md border border-border p-1">
                                {groups.length === 0 && (
                                    <div className="p-2 text-xs text-muted-foreground">
                                        Nomor belum bergabung di grup mana pun.
                                    </div>
                                )}
                                {groups.map((group) => (
                                    <button
                                        key={group.id}
                                        type="button"
                                        className="cursor-pointer rounded px-2 py-1 text-left text-sm hover:bg-muted"
                                        onClick={() =>
                                            setForm({
                                                ...form,
                                                destination: group.id,
                                                name: form.name || group.name,
                                            })
                                        }
                                    >
                                        {group.name}
                                        <span className="ml-2 font-mono text-xs text-muted-foreground">
                                            {group.id}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        )}
                        {groups && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Grupnya tidak ada?{' '}
                                <button
                                    type="button"
                                    onClick={() => fetchGroups(true)}
                                    disabled={loadingGroups}
                                    className="cursor-pointer font-medium text-primary underline underline-offset-2 disabled:opacity-50"
                                >
                                    Perbarui daftar dari WhatsApp
                                </button>{' '}
                                setelah nomor broadcast masuk grup itu. Jangan
                                terlalu sering, nomor bisa diblokir.
                            </p>
                        )}
                    </Field>
                    <Field label="Data unit" error={errors.unit_id}>
                        <UnitDropdown
                            units={units}
                            value={form.unit_id}
                            onChange={(unit_id) =>
                                setForm({ ...form, unit_id })
                            }
                        />
                    </Field>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.is_active}
                            onCheckedChange={(checked) =>
                                setForm({
                                    ...form,
                                    is_active: checked === true,
                                })
                            }
                        />
                        Tujuan aktif
                    </label>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="button" onClick={submit} disabled={saving}>
                        {saving && <Loader2 className="size-4 animate-spin" />}{' '}
                        Simpan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* --------------------------------------------------------------- Template */

function TemplatesTab({ templates, units, blocks, placeholders }: Props) {
    const [editing, setEditing] = useState<Template | 'new' | null>(null);

    return (
        <section className="flex flex-col gap-3">
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    Format chat memakai *tebal* dan _miring_ WhatsApp, nilai
                    seperti
                    {' {tanggal}'}, dan blok data seperti [[blok:status_mesin]].
                </p>
                <Button
                    type="button"
                    onClick={() => setEditing('new')}
                    className="gap-1.5"
                >
                    <Plus className="size-4" /> Tambah Template
                </Button>
            </div>
            <div className="rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nama</TableHead>
                            <TableHead>Isi</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {templates.length === 0 && (
                            <EmptyRow colSpan={4}>
                                Belum ada template pesan.
                            </EmptyRow>
                        )}
                        {templates.map((template) => (
                            <TableRow key={template.id}>
                                <TableCell className="font-medium">
                                    {template.name}
                                    {template.description && (
                                        <div className="text-xs text-muted-foreground">
                                            {template.description}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell className="max-w-96 truncate font-mono text-xs">
                                    {template.body.split('\n')[0]}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        tone={
                                            template.is_active
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {template.is_active
                                            ? 'Aktif'
                                            : 'Nonaktif'}
                                    </StatusBadge>
                                </TableCell>
                                <TableCell className="text-right whitespace-nowrap">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        title="Ubah"
                                        onClick={() => setEditing(template)}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <DeleteButton
                                        url={
                                            broadcast.templates.destroy(
                                                template.id,
                                            ).url
                                        }
                                        label={`template ${template.name} (jadwal yang memakainya ikut terhapus)`}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {editing && (
                <TemplateDialog
                    template={editing === 'new' ? null : editing}
                    units={units}
                    blocks={blocks}
                    placeholders={placeholders}
                    onClose={() => setEditing(null)}
                />
            )}
        </section>
    );
}

function TemplateDialog({
    template,
    units,
    blocks,
    placeholders,
    onClose,
}: {
    template: Template | null;
    units: UnitOption[];
    blocks: Props['blocks'];
    placeholders: Record<string, string>;
    onClose: () => void;
}) {
    const [form, setForm] = useState({
        name: template?.name ?? '',
        body: template?.body ?? '',
        description: template?.description ?? '',
        is_active: template?.is_active ?? true,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [previewUnit, setPreviewUnit] = useState<number | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [previewing, setPreviewing] = useState(false);
    const hourly = form.body.includes(HOURLY_BLOCK);

    const insert = (text: string) =>
        setForm({ ...form, body: `${form.body}${text}` });

    const runPreview = async () => {
        setPreviewing(true);

        try {
            const response = await fetch(broadcast.preview().url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    body: form.body,
                    unit_id: previewUnit,
                    last_hour: hourly,
                }),
            });
            const data = (await response.json()) as { message?: string };

            if (!response.ok || data.message === undefined) {
                toast.error('Isi template dulu untuk melihat pratinjau.');
            } else {
                setPreview(data.message);
            }
        } catch {
            toast.error('Gagal membuat pratinjau.');
        } finally {
            setPreviewing(false);
        }
    };

    const submit = () => {
        setSaving(true);
        const options = {
            preserveScroll: true,
            onError: (e: Record<string, string>) => setErrors(e),
            onSuccess: onClose,
            onFinish: () => setSaving(false),
        };

        if (template) {
            router.put(
                broadcast.templates.update(template.id).url,
                form,
                options,
            );
        } else {
            router.post(broadcast.templates.store().url, form, options);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>
                        {template ? 'Ubah Template' : 'Tambah Template'}
                    </DialogTitle>
                    <DialogDescription>
                        Klik nilai atau blok data untuk menambahkannya ke isi
                        pesan.
                    </DialogDescription>
                </DialogHeader>
                <div className="grid gap-4 md:grid-cols-2">
                    <div className="grid content-start gap-3">
                        <Field label="Nama template" error={errors.name}>
                            <Input
                                value={form.name}
                                onChange={(e) =>
                                    setForm({ ...form, name: e.target.value })
                                }
                                placeholder="mis. Laporan Harian Operasi"
                            />
                        </Field>
                        <Field
                            label="Keterangan (opsional)"
                            error={errors.description}
                        >
                            <Input
                                value={form.description}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        description: e.target.value,
                                    })
                                }
                            />
                        </Field>
                        <Field label="Isi pesan" error={errors.body}>
                            <Textarea
                                value={form.body}
                                onChange={(e) =>
                                    setForm({ ...form, body: e.target.value })
                                }
                                rows={14}
                                className="font-mono text-xs"
                                placeholder={
                                    '*LAPORAN HARIAN {unit}*\nTanggal: {tanggal_panjang}\n\n[[blok:status_mesin]]'
                                }
                            />
                        </Field>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.is_active}
                                onCheckedChange={(checked) =>
                                    setForm({
                                        ...form,
                                        is_active: checked === true,
                                    })
                                }
                            />
                            Template aktif
                        </label>
                    </div>
                    <div className="grid content-start gap-3">
                        <div>
                            <div className="mb-1 text-xs font-medium text-muted-foreground">
                                Nilai
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {Object.entries(placeholders).map(
                                    ([key, hint]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            title={hint}
                                            onClick={() => insert(key)}
                                            className="cursor-pointer rounded border border-border px-1.5 py-0.5 font-mono text-xs hover:bg-muted"
                                        >
                                            {key}
                                        </button>
                                    ),
                                )}
                            </div>
                        </div>
                        <div>
                            <div className="mb-1 text-xs font-medium text-muted-foreground">
                                Blok data
                            </div>
                            <div className="grid gap-1">
                                {blocks.map((block) => (
                                    <button
                                        key={block.key}
                                        type="button"
                                        onClick={() =>
                                            insert(`[[blok:${block.key}]]`)
                                        }
                                        className="cursor-pointer rounded border border-border px-2 py-1 text-left text-xs hover:bg-muted"
                                    >
                                        <span className="font-mono">
                                            [[blok:{block.key}]]
                                        </span>
                                        <span className="ml-2 text-muted-foreground">
                                            {block.description}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                        <div className="flex items-end gap-2">
                            <div className="flex-1">
                                <Label className="text-xs">
                                    Pratinjau untuk unit
                                </Label>
                                <div className="mt-1">
                                    <UnitDropdown
                                        units={units}
                                        value={previewUnit}
                                        onChange={setPreviewUnit}
                                    />
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={runPreview}
                                disabled={previewing || form.body.trim() === ''}
                                className="gap-1.5"
                            >
                                {previewing ? (
                                    <Loader2 className="size-4 animate-spin" />
                                ) : (
                                    <Eye className="size-4" />
                                )}
                                Pratinjau
                            </Button>
                        </div>
                        {preview !== null && (
                            <pre className="max-h-72 overflow-y-auto rounded-md border border-border bg-secondary p-3 text-xs whitespace-pre-wrap">
                                {preview}
                            </pre>
                        )}
                        <p className="text-xs text-muted-foreground">
                            Pratinjau memakai data{' '}
                            {hourly ? 'jam terakhir hari ini' : 'kemarin'}.
                        </p>
                    </div>
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Batal
                    </Button>
                    <Button type="button" onClick={submit} disabled={saving}>
                        {saving && <Loader2 className="size-4 animate-spin" />}{' '}
                        Simpan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/* ---------------------------------------------------------------- Riwayat */

function LogsTab({ logs }: { logs: Log[] }) {
    const [open, setOpen] = useState<number | null>(null);

    const copy = async (log: Log) => {
        if (await copyText(log.message)) {
            toast.success(
                `Pesan untuk ${log.target_name}${log.unit_name ? ` (${log.unit_name})` : ''} disalin. Tempel di grupnya.`,
            );
        } else {
            toast.error('Gagal menyalin. Coba lagi.');
        }
    };

    return (
        <section className="flex flex-col gap-3">
            <p className="text-sm text-muted-foreground">
                Pesan berstatus <b>Perlu dikirim manual</b> tidak dapat dikirim
                otomatis. Salin pesannya (atau unduh gambarnya), tempel di grup,
                lalu tandai sudah dikirim. Setelah nomor tersambung lagi, pesan
                juga bisa dikirim ulang. Daftar ini menampilkan 100 pesan
                terakhir dan yang masih perlu dikirim manual.
            </p>
            <div className="rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Disusun</TableHead>
                            <TableHead>Tujuan</TableHead>
                            <TableHead>Data</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Keterangan</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {logs.length === 0 && (
                            <EmptyRow colSpan={6}>Belum ada pesan.</EmptyRow>
                        )}
                        {logs.map((log) => (
                            <Fragment key={log.id}>
                                <TableRow>
                                    <TableCell className="text-xs whitespace-nowrap">
                                        {log.created_at}
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {log.target_name}
                                        {log.unit_name && (
                                            <div className="text-xs font-normal text-muted-foreground">
                                                {log.unit_name}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-xs whitespace-nowrap">
                                        {log.data_date} {log.data_slot}
                                        {log.has_image && (
                                            <div className="text-muted-foreground">
                                                Gambar infografis
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge
                                            tone={STATUS_TONE[log.status]}
                                        >
                                            {log.status_label}
                                        </StatusBadge>
                                    </TableCell>
                                    <TableCell className="max-w-80 text-xs text-muted-foreground">
                                        {log.status === 'sent' &&
                                            `Terkirim ${log.sent_at ?? ''} lewat nomor ${log.sent_via ?? '-'}`}
                                        {log.status === 'retry' &&
                                            `Percobaan ke-${log.attempts}, dicoba lagi ${log.next_attempt_at ?? ''}`}
                                        {log.status === 'manual_done' &&
                                            `Dikirim manual ${log.sent_at ?? ''}`}
                                        {log.error && log.status !== 'sent' && (
                                            <div className="text-destructive">
                                                {log.error}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right whitespace-nowrap">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            title="Lihat pesan"
                                            onClick={() =>
                                                setOpen(
                                                    open === log.id
                                                        ? null
                                                        : log.id,
                                                )
                                            }
                                        >
                                            <Eye className="size-4" />
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            title="Salin pesan"
                                            onClick={() => copy(log)}
                                        >
                                            <Copy className="size-4" />
                                        </Button>
                                        {log.has_image && (
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="icon"
                                                title="Unduh gambar"
                                            >
                                                <a
                                                    href={
                                                        broadcast.logs.image(
                                                            log.id,
                                                            {
                                                                query: {
                                                                    unduh: 1,
                                                                },
                                                            },
                                                        ).url
                                                    }
                                                    download
                                                >
                                                    <Download className="size-4" />
                                                </a>
                                            </Button>
                                        )}
                                        {log.status === 'manual' && (
                                            <>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Kirim ulang otomatis"
                                                    onClick={() =>
                                                        router.post(
                                                            broadcast.logs.retry(
                                                                log.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <RefreshCw className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Tandai sudah dikirim manual"
                                                    onClick={() =>
                                                        router.post(
                                                            broadcast.logs.manualDone(
                                                                log.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                                </Button>
                                            </>
                                        )}
                                    </TableCell>
                                </TableRow>
                                {open === log.id && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="bg-secondary"
                                        >
                                            {log.has_image && (
                                                <Infographic
                                                    src={
                                                        broadcast.logs.image(
                                                            log.id,
                                                        ).url
                                                    }
                                                    title={`${log.unit_name ?? log.target_name}, ${log.data_date} ${log.data_slot ?? ''}`}
                                                />
                                            )}
                                            <pre className="text-xs whitespace-pre-wrap">
                                                {log.message}
                                            </pre>
                                        </TableCell>
                                    </TableRow>
                                )}
                            </Fragment>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </section>
    );
}

/** The infografis as it is sent; drawn by the server, so it takes a moment. */
function Infographic({ src, title }: { src: string; title: string }) {
    const [state, setState] = useState<'loading' | 'shown' | 'failed'>(
        'loading',
    );

    if (state === 'failed') {
        return (
            <p className="py-2 text-xs text-destructive">
                Gambar gagal dimuat. Tutup lalu buka lagi.
            </p>
        );
    }

    return (
        <div className="relative mb-2 w-full max-w-xs">
            {state === 'loading' && (
                <Skeleton className="aspect-[4/5] w-full rounded-md" />
            )}
            <img
                src={src}
                alt={title}
                data-photo
                onLoad={() => setState('shown')}
                onError={() => setState('failed')}
                className={cn(
                    'w-full cursor-pointer rounded-md border border-border',
                    state === 'loading' && 'absolute inset-0 opacity-0',
                )}
            />
        </div>
    );
}

function Dropdown({
    value,
    options,
    onChange,
}: {
    value: string;
    options: [string, string][];
    onChange: (value: string) => void;
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger className="w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map(([key, label]) => (
                    <SelectItem key={key} value={key}>
                        {label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/** One unit, or every unit (null). */
function UnitDropdown({
    units,
    value,
    onChange,
}: {
    units: UnitOption[];
    value: number | null;
    onChange: (value: number | null) => void;
}) {
    return (
        <Dropdown
            value={value === null ? 'semua' : String(value)}
            options={[
                ['semua', 'Semua unit'],
                ...units.map((unit): [string, string] => [
                    String(unit.id),
                    unit.name,
                ]),
            ]}
            onChange={(next) =>
                onChange(next === 'semua' ? null : Number(next))
            }
        />
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-1">
            <Label className="text-xs">{label}</Label>
            {children}
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}

BroadcastPage.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Broadcast WhatsApp', href: broadcast.index() },
    ],
};
