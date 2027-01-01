import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ClipboardCheck,
    ClipboardList,
    FileWarning,
    Gauge,
    FileText,
    Image,
    MonitorCheck,
    Package,
    ShieldCheck,
    Sparkles,
} from 'lucide-react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import harInput from '@/routes/har/input';
import harAbnormalGangguan from '@/routes/har/input/abnormal-gangguan';
import harAttachment from '@/routes/har/input/attachment';
import harInputAplikasi from '@/routes/har/input/input-aplikasi';
import harInstruksiKerja from '@/routes/har/input/instruksi-kerja';
import harLaporanGangguan from '@/routes/har/input/laporan-gangguan';
import harInputLembar from '@/routes/har/input/lembar';
import harMaterialPeralatan from '@/routes/har/input/material-peralatan';
import harInspeksiP0P5 from '@/routes/har/input/p0-p5';
import harProgram5s5r from '@/routes/har/input/program-5s5r';
import harServiceRequest from '@/routes/har/input/service-request';
import harWorkOrder from '@/routes/har/input/work-order';

type InputCard = {
    title: string;
    description: string;
    icon: typeof ClipboardList;
    url: string;
    buttonLabel: string;
};

const INPUT_MENUS: InputCard[] = [
    {
        title: 'Work Order',
        description:
            'Pencatatan, perencanaan, dan pelacakan status Work Order pemeliharaan unit pembangkit.',
        icon: ClipboardList,
        url: harWorkOrder.index().url,
        buttonLabel: 'Buka Input Work Order',
    },
    {
        title: 'Service Request',
        description:
            'Pencatatan permintaan perbaikan dan pemeliharaan mesin atau peralatan pembangkit.',
        icon: ClipboardCheck,
        url: harServiceRequest.index().url,
        buttonLabel: 'Buka Input Service Request',
    },
    {
        title: 'Lampiran Foto',
        description:
            'Unggah dokumentasi foto sebelum (before), sedang berlangsung (in progress), dan sesudah (after) pemeliharaan.',
        icon: Image,
        url: harAttachment.index().url,
        buttonLabel: 'Buka Input Lampiran Foto',
    },
    {
        title: 'Instruksi Kerja (IK)',
        description:
            'Buat IK pemeliharaan dari template (mis. PM 1500 jam Cummins KTA 50): alat, pelaksana, langkah pelaksanaan dan tanda tangan — bebas disesuaikan, cetak PDF format MKP.',
        icon: FileText,
        url: harInstruksiKerja.index().url,
        buttonLabel: 'Buka Instruksi Kerja',
    },
    {
        title: 'Rekap Laporan Gangguan',
        description:
            'Rekap gangguan pembangkit per bulan: tindakan, material rusak, durasi pemeliharaan, komponen & sistem terganggu, kWh loss, tindak lanjut, pencegahan, dan status Open/Close.',
        icon: FileWarning,
        url: harLaporanGangguan.index().url,
        buttonLabel: 'Buka Rekap Laporan Gangguan',
    },
    {
        title: 'Laporan Kondisi Abnormal dan Gangguan Pembangkit',
        description:
            'Kondisi abnormal & gangguan per kejadian: uraian, jenis (mesin/electrical/sipil), tanggal, status abnormal/gangguan dengan durasi (jam), dan total.',
        icon: AlertTriangle,
        url: harAbnormalGangguan.index().url,
        buttonLabel: 'Buka Laporan Abnormal & Gangguan',
    },
    {
        title: 'Jadwal Program 5S 5R Pemeliharaan',
        description:
            'Pelaksanaan Ringkas, Rapi, Resik, Rawat, Rajin per minggu: kondisi awal/akhir, tindakan, progres, keterangan, dan foto eviden.',
        icon: Sparkles,
        url: harProgram5s5r.index().url,
        buttonLabel: 'Buka Input Program 5S 5R',
    },
    {
        title: 'Laporan Patrol Check Pemeliharaan',
        description:
            'Patrol check harian per mesin: peralatan sistem pelumasan, bahan bakar, pendingin, udara & gas buang, dan kelistrikan — N normal / T tidak normal per tanggal.',
        icon: ShieldCheck,
        url: harInputLembar.index('patrol-check-pemeliharaan').url,
        buttonLabel: 'Buka Input Patrol Check',
    },
    {
        title: 'Laporan Pemeriksaan P0 - P5',
        description:
            'Pemeriksaan / bersihkan mesin pada tanggal yang dijadwalkan di Jadwal P0 - P5 — N normal / T tidak normal; realisasi jadwal otomatis ditandai sesuai rencana.',
        icon: Gauge,
        url: harInspeksiP0P5.index().url,
        buttonLabel: 'Buka Laporan P0 - P5',
    },
    // Patrol Check Parameter Mesin removed (user, 2026-11-24): the readings are in the Logsheet Operator.
    {
        title: 'Material & Peralatan',
        description:
            'Daftar & stok peralatan dan material pemeliharaan (disusun Koordinator), dicek kelengkapannya oleh Harmes / Harlist: Lengkap, Tidak Lengkap atau Tidak Ada.',
        icon: Package,
        url: harMaterialPeralatan.index().url,
        buttonLabel: 'Buka Input Material & Peralatan',
    },
    {
        title: 'Input Data Aplikasi Online Pemeliharaan',
        description:
            'Tanggal setiap aplikasi (NAVITAS, MAXIMO, OMAMO, DATA KOMPAK, dll.) sudah diisi datanya, dibanding target sebulan.',
        icon: MonitorCheck,
        url: harInputAplikasi.index().url,
        buttonLabel: 'Buka Input Data Aplikasi',
    },
];

export default function HarInputIndex() {
    return (
        <>
            <Head title="Input Laporan Project Pemeliharaan" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <PageHeader
                    title="Input Laporan Project Pemeliharaan"
                    description="Data yang diisi di sini menjadi isi Laporan Project Pemeliharaan."
                />

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {INPUT_MENUS.map((item) => {
                        const Icon = item.icon;

                        return (
                            <div
                                key={item.title}
                                className="flex flex-col justify-between gap-4 rounded-md border border-border bg-card p-5 transition-all hover:border-primary/50"
                            >
                                <div>
                                    <div className="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <Icon className="size-5" />
                                    </div>
                                    <h2 className="text-base font-semibold text-foreground">
                                        {item.title}
                                    </h2>
                                    <p className="mt-1 text-[13px] text-muted-foreground">
                                        {item.description}
                                    </p>
                                </div>

                                <div className="pt-2">
                                    <Button
                                        className="w-full justify-center gap-2"
                                        onClick={() => router.get(item.url)}
                                    >
                                        <Icon className="size-4" />
                                        {item.buttonLabel}
                                    </Button>
                                </div>
                            </div>
                        );
                    })}
                </div>
            </div>
        </>
    );
}

HarInputIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Laporan Project Pemeliharaan', href: harInput.index() },
    ],
};
