import { usePoll } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { toast } from 'sonner';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { copyText } from '@/lib/kepatuhan-whatsapp';
import type { Tone } from '@/types';

type BotMessage = {
    id: number;
    /** The account, or the number when it belongs to none. */
    from: string;
    text: string;
    /** A free sentence that the AI turned into a command. */
    read_by_ai: boolean;
    document: string | null;
    error: string | null;
    status: 'pending' | 'working' | 'answered' | 'failed' | 'refused';
    status_label: string;
    created_at: string | null;
};

/** Stage 2: free sentences, read by AI. Without a key the bot only knows its commands. */
type BotAi = {
    configured: boolean;
    working: boolean | null;
    checked_at: string | null;
    error: string | null;
    model: string;
    asked_today: number;
    daily_limit: number;
};

export type Bot = {
    enabled: boolean;
    webhook: string | null;
    /** Active accounts with a usable phone number. */
    accounts: number;
    ai: BotAi | null;
    messages: BotMessage[];
};

const STATUS_TONE: Record<BotMessage['status'], Tone> = {
    pending: 'info',
    working: 'info',
    answered: 'success',
    failed: 'danger',
    refused: 'warning',
};

/**
 * Bot WhatsApp (user, 2026-12-28): registered accounts ask for data and
 * reports by chat. What to set up in Fonnte, and what was asked.
 */
export function BotTab({ bot }: { bot: Bot }) {
    if (!bot.enabled) {
        return (
            <section className="rounded-md border border-border bg-card p-4">
                <div className="flex items-center gap-2 text-sm font-semibold">
                    Bot WhatsApp
                    <StatusBadge tone="neutral">Nonaktif</StatusBadge>
                </div>
                <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                    Akun yang nomor teleponnya terdaftar dapat meminta data dan
                    laporan lewat chat pribadi ke nomor utama, sesuai hak akses
                    unitnya. Untuk mengaktifkan, isi WA_BOT_ENABLED=true di .env
                    server, lalu buka lagi tab ini untuk menyalin alamat
                    webhook.
                </p>
            </section>
        );
    }

    return <ActiveBot bot={bot} />;
}

function ActiveBot({ bot }: { bot: Bot }) {
    usePoll(5000, { only: ['bot'] });

    const copy = async () => {
        if (bot.webhook && (await copyText(bot.webhook))) {
            toast.success('Alamat webhook disalin.');
        } else {
            toast.error('Gagal menyalin. Coba lagi.');
        }
    };

    return (
        <section className="flex flex-col gap-4">
            <div className="rounded-md border border-border bg-card p-4">
                <div className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                    Bot WhatsApp
                    <StatusBadge tone="success">Aktif</StatusBadge>
                    <span className="font-normal text-muted-foreground">
                        {bot.accounts} akun aktif memiliki nomor telepon
                    </span>
                </div>
                <div className="mt-3 flex items-center gap-2">
                    <code className="min-w-0 flex-1 overflow-x-auto rounded-md border border-border bg-secondary px-3 py-2 text-xs whitespace-nowrap">
                        {bot.webhook}
                    </code>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        title="Salin alamat webhook"
                        onClick={copy}
                    >
                        <Copy className="size-4" />
                    </Button>
                </div>
                <ol className="mt-3 list-decimal space-y-1 pl-5 text-sm text-muted-foreground">
                    <li>
                        Di Fonnte buka Device, Edit pada nomor utama, lalu
                        tempel alamat di atas ke kolom Webhook. Jangan bagikan
                        alamat ini.
                    </li>
                    <li>
                        Nyalakan Autoread dan Personal, biarkan Group mati.
                        Autoread membuat chat yang masuk ke nomor itu langsung
                        bertanda dibaca.
                    </li>
                    <li>
                        Isi Nomor Telepon tiap orang di menu Pengguna. Satu
                        nomor hanya untuk satu akun. No. HP di Data Pegawai
                        tidak dipakai.
                    </li>
                    <li>
                        Dari nomor yang terdaftar, kirim chat <b>menu</b> ke
                        nomor utama.
                    </li>
                </ol>
            </div>

            {bot.ai && <AiBox ai={bot.ai} />}

            <CommandGuide />

            <div className="rounded-md border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Masuk</TableHead>
                            <TableHead>Dari</TableHead>
                            <TableHead>Perintah</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Keterangan</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {bot.messages.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={5}
                                    className="py-8 text-center text-sm text-muted-foreground"
                                >
                                    Belum ada perintah yang masuk.
                                </TableCell>
                            </TableRow>
                        )}
                        {bot.messages.map((message) => (
                            <TableRow key={message.id}>
                                <TableCell className="text-xs whitespace-nowrap">
                                    {message.created_at}
                                </TableCell>
                                <TableCell className="font-medium">
                                    {message.from}
                                </TableCell>
                                <TableCell className="text-sm">
                                    {message.text}
                                    {message.read_by_ai && (
                                        <div className="text-xs text-muted-foreground">
                                            Dibaca AI
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge
                                        tone={STATUS_TONE[message.status]}
                                    >
                                        {message.status_label}
                                    </StatusBadge>
                                </TableCell>
                                <TableCell className="max-w-80 text-xs text-muted-foreground">
                                    {message.document}
                                    {message.error && (
                                        <div className="text-destructive">
                                            {message.error}
                                        </div>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <p className="text-sm text-muted-foreground">
                Hanya perintah untuk bot yang dicatat, 50 terakhir. Chat biasa
                ke nomor ini tidak dijawab dan tidak disimpan.
            </p>
        </section>
    );
}

function AiBox({ ai }: { ai: BotAi }) {
    return (
        <div className="rounded-md border border-border bg-card p-4 text-sm">
            <div className="flex flex-wrap items-center gap-2 font-semibold">
                Tanya dengan kalimat biasa (AI)
                {!ai.configured ? (
                    <StatusBadge tone="neutral">Belum diatur</StatusBadge>
                ) : ai.working === null ? (
                    <StatusBadge tone="info">Belum dipakai</StatusBadge>
                ) : ai.working ? (
                    <StatusBadge tone="success">Aktif</StatusBadge>
                ) : (
                    <StatusBadge tone="danger">Bermasalah</StatusBadge>
                )}
                {ai.configured && (
                    <span className="font-normal text-muted-foreground">
                        {ai.model}, {ai.asked_today} dari {ai.daily_limit}{' '}
                        pertanyaan hari ini
                    </span>
                )}
            </div>
            {ai.error && (
                <p className="mt-1 text-destructive">
                    {ai.error} Selama itu bot menjawab seperti tanpa AI.
                    {ai.checked_at && ` Terakhir dicoba ${ai.checked_at}.`}
                </p>
            )}
            <p className="mt-1 max-w-3xl text-muted-foreground">
                {ai.configured
                    ? 'Chat yang diawali kata bot dan bukan perintah dibaca AI, misalnya "bot, berapa beban poasia jam 14?".'
                    : 'Sekarang bot hanya mengenal perintah. Agar chat seperti "bot, berapa beban poasia jam 14?" juga dipahami, isi WA_BOT_AI_KEY di .env server.'}{' '}
                Yang dikirim ke Claude (Anthropic) hanya isi pertanyaan, daftar
                nama unit, dan waktu. Data mesin, nama, dan nomor pengirim tidak
                ikut dikirim.
            </p>
        </div>
    );
}

const COMMAND_EXAMPLES: [perintah: string, keterangan: string][] = [
    [
        'menu / bantuan',
        'Menampilkan daftar menu bernomor sesuai hak akses akun. Balas angka (1, 2, …) untuk memilih cepat.',
    ],
    [
        'data poasia · beban poasia jam 14',
        'Data tiap mesin pada jam terakhir atau jam tertentu (bisa tambah "kemarin").',
    ],
    [
        'status mesin · kondisi poasia · gangguan',
        'Ringkasan status operasi & gangguan (FO) semua unit atau satu unit.',
    ],
    [
        'logsheet · logsheet kosong poasia',
        'Daftar mesin yang logsheet-nya belum lengkap hari ini.',
    ],
    [
        'absensi poasia · kehadiran',
        'Rekap kehadiran pegawai bulan berjalan per unit.',
    ],
    [
        'laporan k3 poasia desember · laporan non project operasi',
        'Berkas PDF laporan bidang/non-project per UL (bisa pakai "bulan lalu" / "11/2026").',
    ],
    [
        'laporan project operasi poasia desember',
        'Berkas PDF Laporan Project per unit (alias: "project operasi poasia").',
    ],
    ['daftar unit', 'Menampilkan nama singkat seluruh unit yang dapat diakses.'],
];

function CommandGuide() {
    return (
        <div className="rounded-md border border-border bg-card p-4">
            <div className="mb-2 flex flex-wrap items-center gap-2 text-sm font-semibold">
                Daftar Perintah Bot (Tanpa AI)
                <StatusBadge tone="info">Gratis · Tanpa Kredit API</StatusBadge>
            </div>
            <div className="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="min-w-64">
                                Contoh Chat
                            </TableHead>
                            <TableHead>Fungsi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {COMMAND_EXAMPLES.map(([cmd, desc]) => (
                            <TableRow key={cmd}>
                                <TableCell className="font-mono text-xs whitespace-normal">
                                    {cmd}
                                </TableCell>
                                <TableCell className="text-xs whitespace-normal text-muted-foreground">
                                    {desc}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
