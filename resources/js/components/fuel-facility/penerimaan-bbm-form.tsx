import {
    Check,
    Clock,
    FileText,
    Fuel,
    Gauge,
    QrCode,
    Save,
    Ship,
    ShieldCheck,
    Thermometer,
    Truck,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';
import { StickyActionBar } from '@/components/mobile/sticky-action-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCompactLayout } from '@/hooks/use-mobile-module';
import { cn } from '@/lib/utils';

export type TransportMode = 'mobil' | 'kapal';

export type KompartemenSlot = {
    kondisi_segel?: '' | 'normal' | 'abnormal';
    sounding_depot?: string;
    sounding_pltd?: string;
    portside_mm?: string;
    portside_status?: '' | 'sesuai' | 'tidak_sesuai';
    starboard_mm?: string;
    starboard_status?: '' | 'sesuai' | 'tidak_sesuai';
    bunker_sebelum?: string;
    bunker_sesudah?: string;
    mutu_bbm?: '' | 'normal' | 'tidak_normal' | 'rusak';
    flowmeter_sebelum?: string;
    flowmeter_sesudah?: string;
    kondisi_tangki?: '' | 'kosong' | 'tidak_kosong';
};

export type PenerimaanBbmDetails = {
    jam_keluar_depot?: string;
    jam_masuk_pltd?: string;
    no_pol_transportir?: string;
    no_segel?: string;
    tanggal_datang?: string;
    tanggal_keluar?: string;
    no_bl?: string;
    kompartemen: [KompartemenSlot, KompartemenSlot, KompartemenSlot];
};

export type PenerimaanBbmRecord = {
    id?: number;
    unit_id: number;
    transport_mode: TransportMode;
    tanggal: string;
    tanggal_display?: string;
    no_dokumen: string;
    revisi: string;
    tanggal_dokumen: string;
    halaman: string;
    no_delivery_order: string;
    kode_gudang: string;
    transportir: string;
    volume_angkut: string;
    tanki_storage: string;
    keterlambatan: string;
    temperatur: string;
    density: string;
    lokasi_ttd: string;
    tanggal_ttd: string;
    nama_transportir: string;
    nama_petugas_penerima: string;
    catatan: string;
    details: PenerimaanBbmDetails;
    petugas_verify_url?: string;
    petugas_qr?: string;
    updated_at?: string | null;
};

export function emptyKompartemen(mode: TransportMode): KompartemenSlot {
    return mode === 'kapal'
        ? {
              portside_mm: '',
              portside_status: '',
              starboard_mm: '',
              starboard_status: '',
              bunker_sebelum: '',
              bunker_sesudah: '',
              mutu_bbm: '',
              flowmeter_sebelum: '',
              flowmeter_sesudah: '',
              kondisi_tangki: '',
          }
        : {
              kondisi_segel: '',
              sounding_depot: '',
              sounding_pltd: '',
              mutu_bbm: '',
              flowmeter_sebelum: '',
              flowmeter_sesudah: '',
              kondisi_tangki: '',
          };
}

export function createBlankReceipt(
    mode: TransportMode,
    unitId: number,
    defaults: { petugas_penerima: string; lokasi_ttd: string },
    todayIso: string,
): PenerimaanBbmRecord {
    return {
        unit_id: unitId,
        transport_mode: mode,
        tanggal: todayIso,
        no_dokumen:
            mode === 'kapal'
                ? 'FMKD-309-4.1.3.c.d.a.002'
                : 'FMKD-309-4.1.3.c.d.a.001',
        revisi: '-',
        tanggal_dokumen: '-',
        halaman: '',
        no_delivery_order: '',
        kode_gudang: '',
        transportir: '',
        volume_angkut: '',
        tanki_storage: '',
        keterlambatan: '',
        temperatur: '',
        density: '',
        lokasi_ttd: defaults.lokasi_ttd || 'KENDARI',
        tanggal_ttd: todayIso,
        nama_transportir: '',
        nama_petugas_penerima: defaults.petugas_penerima || '',
        catatan: '',
        details: {
            jam_keluar_depot: '',
            jam_masuk_pltd: '',
            no_pol_transportir: '',
            no_segel: '',
            tanggal_datang: '',
            tanggal_keluar: '',
            no_bl: '',
            kompartemen: [
                emptyKompartemen(mode),
                emptyKompartemen(mode),
                emptyKompartemen(mode),
            ],
        },
    };
}

const ID_DAYS = [
    'MINGGU',
    'SENIN',
    'SELASA',
    'RABU',
    'KAMIS',
    'JUMAT',
    'SABTU',
];
const ID_MONTHS = [
    'JANUARI',
    'FEBRUARI',
    'MARET',
    'APRIL',
    'MEI',
    'JUNI',
    'JULI',
    'AGUSTUS',
    'SEPTEMBER',
    'OKTOBER',
    'NOVEMBER',
    'DESEMBER',
];

export function formatIndonesianDateUpper(iso: string): string {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
        return '';
    }
    const [y, m, d] = iso.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    const dayName = ID_DAYS[dt.getUTCDay()] ?? '';
    const monthName = ID_MONTHS[m - 1] ?? '';

    return `${dayName}, ${d} ${monthName} ${y}`;
}

export function formatIndonesianDateShort(iso: string): string {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) {
        return '';
    }
    const [y, m, d] = iso.split('-').map(Number);
    const monthTitle = ID_MONTHS[m - 1] ?? '';
    const cap =
        monthTitle.charAt(0) + monthTitle.slice(1).toLowerCase();

    return `${d} ${cap} ${y}`;
}

const cellInput =
    'h-8 w-full bg-transparent px-2 text-xs text-black outline-none focus:bg-yellow-50 disabled:cursor-default';
const cellCenterInput =
    'h-8 w-full bg-transparent px-1 text-center text-xs text-black outline-none focus:bg-yellow-50 disabled:cursor-default';

function CheckToggle({
    checked,
    disabled,
    label,
    onToggle,
}: {
    checked: boolean;
    disabled: boolean;
    label?: string;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onToggle}
            aria-pressed={checked}
            className={cn(
                'flex h-8 w-full items-center justify-center gap-1 text-xs font-semibold transition-colors',
                !disabled && 'cursor-pointer hover:bg-yellow-50',
                checked ? 'bg-sky-50 text-sky-900' : 'text-black',
            )}
        >
            <span className="text-sm leading-none font-bold">
                {checked ? '✓' : ''}
            </span>
            {label ? <span className="text-[10px] font-bold">{label}</span> : null}
        </button>
    );
}

export function PenerimaanBbmForm({
    value,
    onChange,
    onSubmit,
    saving,
    canWrite,
    tanks,
    errors,
}: {
    value: PenerimaanBbmRecord;
    onChange: (next: PenerimaanBbmRecord) => void;
    onSubmit: () => void;
    saving: boolean;
    canWrite: boolean;
    tanks: string[];
    errors: Record<string, string>;
}) {
    const compact = useCompactLayout();
    const [activeSlot, setActiveSlot] = useState<0 | 1 | 2>(0);
    const isMobil = value.transport_mode === 'mobil';
    const slots = value.details.kompartemen;

    const setField = <K extends keyof PenerimaanBbmRecord>(
        key: K,
        val: PenerimaanBbmRecord[K],
    ) => {
        onChange({ ...value, [key]: val });
    };

    const setDetail = <K extends keyof Omit<PenerimaanBbmDetails, 'kompartemen'>>(
        key: K,
        val: string,
    ) => {
        onChange({
            ...value,
            details: {
                ...value.details,
                [key]: val,
            },
        });
    };

    const setSlot = <K extends keyof KompartemenSlot>(
        slotIndex: 0 | 1 | 2,
        key: K,
        val: KompartemenSlot[K],
    ) => {
        const nextSlots: [KompartemenSlot, KompartemenSlot, KompartemenSlot] = [
            { ...slots[0] },
            { ...slots[1] },
            { ...slots[2] },
        ];
        nextSlots[slotIndex] = {
            ...nextSlots[slotIndex],
            [key]: val,
        };
        onChange({
            ...value,
            details: {
                ...value.details,
                kompartemen: nextSlots,
            },
        });
    };

    const toggleSlotChoice = <K extends keyof KompartemenSlot>(
        slotIndex: 0 | 1 | 2,
        key: K,
        option: KompartemenSlot[K],
    ) => {
        if (!canWrite) {
            return;
        }
        const current = slots[slotIndex][key];
        setSlot(slotIndex, key, (current === option ? '' : option) as KompartemenSlot[K]);
    };

    const errorList = Object.values(errors);

    if (compact) {
        return (
            <MobilePenerimaanForm
                value={value}
                isMobil={isMobil}
                slots={slots}
                activeSlot={activeSlot}
                setActiveSlot={setActiveSlot}
                canWrite={canWrite}
                saving={saving}
                tanks={tanks}
                errorList={errorList}
                setField={setField}
                setDetail={setDetail}
                setSlot={setSlot}
                toggleSlotChoice={toggleSlotChoice}
                onSubmit={onSubmit}
            />
        );
    }

    const thCls =
        'border border-black bg-neutral-100 px-2 py-1.5 text-center text-[11px] font-bold uppercase text-black';
    const noCls =
        'w-10 border border-black px-1 py-1.5 text-center text-xs font-medium text-black';
    const labelCls =
        'w-60 border border-black px-2 py-1 text-[11px] font-bold uppercase text-black';
    const tdCls = 'border border-black p-0 text-xs text-black';
    const subCls =
        'border border-black bg-neutral-50 px-1 py-1 text-center text-[10px] font-bold uppercase text-black';
    const sectionCls =
        'border border-black bg-neutral-200 px-2 py-1.5 text-center text-xs font-bold tracking-wide uppercase text-black';

    return (
        <div className="flex flex-col gap-3">
            {errorList.length > 0 && (
                <div
                    role="alert"
                    className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                >
                    {errorList[0]}
                </div>
            )}

            <datalist id="ff-unit-tanks">
                {tanks.map((tank) => (
                    <option key={tank} value={tank} />
                ))}
            </datalist>

            <div className="overflow-x-auto rounded-md border border-border bg-white p-4">
                <div className="mx-auto min-w-[760px] max-w-[920px] bg-white text-black">
                    {/* KOP DOKUMEN IMS */}
                    <table className="mb-2 w-full border-collapse border-2 border-black">
                        <tbody>
                            <tr>
                                <td
                                    rowSpan={3}
                                    className="w-[22%] border border-black p-2 text-center align-middle"
                                >
                                    <img
                                        src="/logo/sidebar-logo.png"
                                        alt="PLN Nusantara Power"
                                        className="mx-auto h-10 w-auto object-contain"
                                    />
                                </td>
                                <td className="w-[48%] border border-black px-3 py-1.5 text-center text-sm font-bold tracking-wide">
                                    PT PLN NUSANTARA POWER
                                </td>
                                <td
                                    rowSpan={3}
                                    className="w-[30%] border border-black p-0 align-middle"
                                >
                                    <table className="w-full border-collapse text-[11px]">
                                        <tbody>
                                            <tr className="border-b border-black">
                                                <td className="w-24 px-2 py-0.5 font-medium">
                                                    No. Dokumen
                                                </td>
                                                <td className="p-0">
                                                    <input
                                                        type="text"
                                                        value={value.no_dokumen}
                                                        disabled={!canWrite}
                                                        onChange={(e) =>
                                                            setField(
                                                                'no_dokumen',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-6 w-full bg-transparent px-1.5 text-[11px] font-medium outline-none focus:bg-yellow-50"
                                                    />
                                                </td>
                                            </tr>
                                            <tr className="border-b border-black">
                                                <td className="px-2 py-0.5 font-medium">
                                                    Revisi
                                                </td>
                                                <td className="p-0">
                                                    <input
                                                        type="text"
                                                        value={value.revisi}
                                                        disabled={!canWrite}
                                                        onChange={(e) =>
                                                            setField(
                                                                'revisi',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-6 w-full bg-transparent px-1.5 text-[11px] outline-none focus:bg-yellow-50"
                                                    />
                                                </td>
                                            </tr>
                                            <tr className="border-b border-black">
                                                <td className="px-2 py-0.5 font-medium">
                                                    Tanggal
                                                </td>
                                                <td className="p-0">
                                                    <input
                                                        type="text"
                                                        value={
                                                            value.tanggal_dokumen
                                                        }
                                                        disabled={!canWrite}
                                                        onChange={(e) =>
                                                            setField(
                                                                'tanggal_dokumen',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-6 w-full bg-transparent px-1.5 text-[11px] outline-none focus:bg-yellow-50"
                                                    />
                                                </td>
                                            </tr>
                                            <tr>
                                                <td className="px-2 py-0.5 font-medium">
                                                    Halaman
                                                </td>
                                                <td className="p-0">
                                                    <input
                                                        type="text"
                                                        value={value.halaman}
                                                        disabled={!canWrite}
                                                        onChange={(e) =>
                                                            setField(
                                                                'halaman',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className="h-6 w-full bg-transparent px-1.5 text-[11px] outline-none focus:bg-yellow-50"
                                                    />
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td className="border border-black px-3 py-1.5 text-center text-sm font-bold tracking-wide">
                                    INTEGRATED MANAGEMENT SYSTEM
                                </td>
                            </tr>
                            <tr>
                                <td className="border border-black px-3 py-1.5 text-center text-xs font-bold tracking-wide uppercase">
                                    {isMobil
                                        ? 'FORMULIR PENERIMAAN BBM VIA MOBIL TRANSPORTIR'
                                        : 'FORMULIR PENERIMAAN BBM VIA KAPAL PENGANGKUT BBM'}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    {/* FORM TABLE */}
                    <table className="w-full table-fixed border-collapse border-2 border-black">
                        <colgroup>
                            <col className="w-10" />
                            <col className="w-56" />
                            <col />
                            <col />
                            <col />
                            <col />
                            <col />
                            <col />
                        </colgroup>
                        <thead>
                            <tr>
                                <th className={thCls}>NO</th>
                                <th className={thCls}>URAIAN PEKERJAAN</th>
                                <th className={thCls} colSpan={6}>
                                    KETERANGAN
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {/* Row 1: TANGGAL + KETERLAMBATAN */}
                            <tr>
                                <td className={noCls}>1</td>
                                <td className={labelCls}>TANGGAL</td>
                                <td className={tdCls} colSpan={3}>
                                    <div className="flex items-center gap-2 px-2">
                                        <input
                                            type="date"
                                            value={value.tanggal}
                                            disabled={!canWrite}
                                            onChange={(e) =>
                                                setField('tanggal', e.target.value)
                                            }
                                            className="h-8 bg-transparent text-xs font-medium outline-none focus:bg-yellow-50"
                                        />
                                        <span className="truncate text-[11px] text-neutral-600">
                                            {formatIndonesianDateUpper(
                                                value.tanggal,
                                            )}
                                        </span>
                                    </div>
                                </td>
                                <td className={tdCls} colSpan={3}>
                                    <div className="flex items-center px-2">
                                        <span className="mr-1.5 shrink-0 text-[11px] font-bold">
                                            KETERLAMBATAN :
                                        </span>
                                        <input
                                            type="text"
                                            value={value.keterlambatan}
                                            disabled={!canWrite}
                                            placeholder="-"
                                            onChange={(e) =>
                                                setField(
                                                    'keterlambatan',
                                                    e.target.value,
                                                )
                                            }
                                            className={cellInput}
                                        />
                                    </div>
                                </td>
                            </tr>

                            {isMobil ? (
                                <>
                                    <tr>
                                        <td className={noCls}>2</td>
                                        <td className={labelCls}>
                                            JAM KELUAR DEPOT
                                        </td>
                                        <td className={tdCls} colSpan={3}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.jam_keluar_depot ??
                                                    ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="08.58"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'jam_keluar_depot',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                        <td className={tdCls} colSpan={3} />
                                    </tr>
                                    <tr>
                                        <td className={noCls}>3</td>
                                        <td className={labelCls}>
                                            JAM MASUK PLTD
                                        </td>
                                        <td className={tdCls} colSpan={3}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.jam_masuk_pltd ??
                                                    ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="09.17"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'jam_masuk_pltd',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                        <td className={tdCls} colSpan={3} />
                                    </tr>
                                    <tr>
                                        <td className={noCls}>4</td>
                                        <td className={labelCls}>
                                            NO. POL. TRANSPORTIR
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details
                                                        .no_pol_transportir ?? ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="DT. 9872 LE"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'no_pol_transportir',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>5</td>
                                        <td className={labelCls}>
                                            NO. DELIVERY ORDER
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.no_delivery_order}
                                                disabled={!canWrite}
                                                placeholder="8147 416 220"
                                                onChange={(e) =>
                                                    setField(
                                                        'no_delivery_order',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>6</td>
                                        <td className={labelCls}>
                                            VOLUME ANGKUT
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.volume_angkut}
                                                disabled={!canWrite}
                                                placeholder="10.000 KL"
                                                onChange={(e) =>
                                                    setField(
                                                        'volume_angkut',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>7</td>
                                        <td className={labelCls}>KODE GUDANG</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.kode_gudang}
                                                disabled={!canWrite}
                                                placeholder="8014"
                                                onChange={(e) =>
                                                    setField(
                                                        'kode_gudang',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>8</td>
                                        <td className={labelCls}>
                                            TANKI STORAGE
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                list="ff-unit-tanks"
                                                value={value.tanki_storage}
                                                disabled={!canWrite}
                                                placeholder="LFO 2"
                                                onChange={(e) =>
                                                    setField(
                                                        'tanki_storage',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>9</td>
                                        <td className={labelCls}>TRANSPORTIR</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.transportir}
                                                disabled={!canWrite}
                                                placeholder="PT. ANS JAYA ENERGI"
                                                onChange={(e) =>
                                                    setField(
                                                        'transportir',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            CHECKLIST (√)
                                        </td>
                                    </tr>

                                    <tr>
                                        <td className={noCls}>10</td>
                                        <td className={labelCls}>NO. SEGEL</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.no_segel ?? ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="90977, 978, 979, 980, 90981"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'no_segel',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            11
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            KONDISI SEGEL
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`ks-check-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_segel ===
                                                            'normal'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_segel',
                                                                'normal',
                                                            )
                                                        }
                                                    />
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_segel ===
                                                            'abnormal'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_segel',
                                                                'abnormal',
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`ks-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        NORMAL
                                                    </span>
                                                    <span className="py-1">
                                                        ABNORMAL
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={3}>
                                            12
                                        </td>
                                        <td className={labelCls} rowSpan={3}>
                                            SOUNDING TANGKI
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sd-mm-${i}`}
                                                colSpan={2}
                                                className="border border-black bg-neutral-50 py-0.5 text-center text-[10px] font-bold italic"
                                            >
                                                mm
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sd-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .sounding_depot ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'sounding_depot',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .sounding_pltd ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'sounding_pltd',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sd-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        DEPOT
                                                    </span>
                                                    <span className="py-1">
                                                        PLTD
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            13
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            PEMERIKSAAN MUTU/WARNA DAN BAU BBM
                                        </td>
                                        {([0, 1, 2] as const).map((i) => {
                                            const badVal =
                                                i === 0
                                                    ? 'tidak_normal'
                                                    : 'rusak';

                                            return (
                                                <td
                                                    key={`mt-chk-${i}`}
                                                    colSpan={2}
                                                    className="border border-black p-0"
                                                >
                                                    <div className="grid grid-cols-2 divide-x divide-black">
                                                        <CheckToggle
                                                            checked={
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                'normal'
                                                            }
                                                            disabled={!canWrite}
                                                            onToggle={() =>
                                                                toggleSlotChoice(
                                                                    i,
                                                                    'mutu_bbm',
                                                                    'normal',
                                                                )
                                                            }
                                                        />
                                                        <CheckToggle
                                                            checked={
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                    'tidak_normal' ||
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                    'rusak'
                                                            }
                                                            disabled={!canWrite}
                                                            onToggle={() =>
                                                                toggleSlotChoice(
                                                                    i,
                                                                    'mutu_bbm',
                                                                    badVal,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`mt-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        NORMAL
                                                    </span>
                                                    <span className="py-1">
                                                        {i === 0
                                                            ? 'T. NORMAL'
                                                            : 'RUSAK'}
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            PENGUKURAN BERAT JENIS
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            14
                                        </td>
                                        <td className={labelCls}>
                                            - TEMPERATUR
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.temperatur}
                                                disabled={!canWrite}
                                                placeholder="mis. 29 °C"
                                                onChange={(e) =>
                                                    setField(
                                                        'temperatur',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={labelCls}>- DENSITY</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.density}
                                                disabled={!canWrite}
                                                placeholder="mis. 0.845"
                                                onChange={(e) =>
                                                    setField(
                                                        'density',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            UNLOADING
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            15
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            PEMBACAAN FLOWMETER
                                            (SEBELUM-SESUDAH/JIKA ADA)
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`fm-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .flowmeter_sebelum ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'flowmeter_sebelum',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .flowmeter_sesudah ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'flowmeter_sesudah',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`fm-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        SEBELUM
                                                    </span>
                                                    <span className="py-1">
                                                        SESUDAH
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            16
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            KONDISI TANGKI MOBIL
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kt-chk-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_tangki ===
                                                            'kosong'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_tangki',
                                                                'kosong',
                                                            )
                                                        }
                                                    />
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_tangki ===
                                                            'tidak_kosong'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_tangki',
                                                                'tidak_kosong',
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kt-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        KOSONG
                                                    </span>
                                                    <span className="py-1">
                                                        T. KOSONG
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                </>
                            ) : (
                                <>
                                    <tr>
                                        <td className={noCls}>2</td>
                                        <td className={labelCls}>
                                            TANGGAL DATANG
                                        </td>
                                        <td className={tdCls} colSpan={3}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.tanggal_datang ??
                                                    ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="Tanggal / Jam datang"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'tanggal_datang',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                        <td className={tdCls} colSpan={3} />
                                    </tr>
                                    <tr>
                                        <td className={noCls}>3</td>
                                        <td className={labelCls}>
                                            TANGGAL KELUAR
                                        </td>
                                        <td className={tdCls} colSpan={3}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.tanggal_keluar ??
                                                    ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="Tanggal / Jam keluar"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'tanggal_keluar',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                        <td className={tdCls} colSpan={3} />
                                    </tr>
                                    <tr>
                                        <td className={noCls}>4</td>
                                        <td className={labelCls}>NO BL</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={
                                                    value.details.no_bl ?? ''
                                                }
                                                disabled={!canWrite}
                                                placeholder="Nomor Bill of Lading"
                                                onChange={(e) =>
                                                    setDetail(
                                                        'no_bl',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>5</td>
                                        <td className={labelCls}>
                                            NO. DELIVERY ORDER
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.no_delivery_order}
                                                disabled={!canWrite}
                                                placeholder="Nomor DO"
                                                onChange={(e) =>
                                                    setField(
                                                        'no_delivery_order',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>6</td>
                                        <td className={labelCls}>ISI MUATAN</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.volume_angkut}
                                                disabled={!canWrite}
                                                placeholder="mis. 500 KL / HSD"
                                                onChange={(e) =>
                                                    setField(
                                                        'volume_angkut',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls}>7</td>
                                        <td className={labelCls}>KODE GUDANG</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.kode_gudang}
                                                disabled={!canWrite}
                                                placeholder="8014"
                                                onChange={(e) =>
                                                    setField(
                                                        'kode_gudang',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            CHECKLIST (√)
                                        </td>
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={3}>
                                            8
                                        </td>
                                        <td className={labelCls} rowSpan={3}>
                                            SOUNDING TANGKI CARGO (PORTSIDE)
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`ps-mm-${i}`}
                                                colSpan={2}
                                                className="border border-black bg-neutral-50 py-0.5 text-center text-[10px] font-bold italic"
                                            >
                                                mm
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`ps-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <input
                                                    type="text"
                                                    value={
                                                        slots[i].portside_mm ??
                                                        ''
                                                    }
                                                    disabled={!canWrite}
                                                    placeholder="Nilai mm"
                                                    onChange={(e) =>
                                                        setSlot(
                                                            i,
                                                            'portside_mm',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className={cellCenterInput}
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`ps-st-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50">
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .portside_status ===
                                                            'sesuai'
                                                        }
                                                        disabled={!canWrite}
                                                        label="SESUAI"
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'portside_status',
                                                                'sesuai',
                                                            )
                                                        }
                                                    />
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .portside_status ===
                                                            'tidak_sesuai'
                                                        }
                                                        disabled={!canWrite}
                                                        label="T. SESUAI"
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'portside_status',
                                                                'tidak_sesuai',
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={3}>
                                            9
                                        </td>
                                        <td className={labelCls} rowSpan={3}>
                                            SOUNDING TANGKI CARGO (STARBOARD)
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sb-mm-${i}`}
                                                colSpan={2}
                                                className="border border-black bg-neutral-50 py-0.5 text-center text-[10px] font-bold italic"
                                            >
                                                mm
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sb-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <input
                                                    type="text"
                                                    value={
                                                        slots[i].starboard_mm ??
                                                        ''
                                                    }
                                                    disabled={!canWrite}
                                                    placeholder="Nilai mm"
                                                    onChange={(e) =>
                                                        setSlot(
                                                            i,
                                                            'starboard_mm',
                                                            e.target.value,
                                                        )
                                                    }
                                                    className={cellCenterInput}
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`sb-st-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50">
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .starboard_status ===
                                                            'sesuai'
                                                        }
                                                        disabled={!canWrite}
                                                        label="SESUAI"
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'starboard_status',
                                                                'sesuai',
                                                            )
                                                        }
                                                    />
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .starboard_status ===
                                                            'tidak_sesuai'
                                                        }
                                                        disabled={!canWrite}
                                                        label="T. SESUAI"
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'starboard_status',
                                                                'tidak_sesuai',
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls}>10</td>
                                        <td className={labelCls}>
                                            SOUNDING TANGKI BUNKER
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`bk-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .bunker_sebelum ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'bunker_sebelum',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .bunker_sesudah ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'bunker_sesudah',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            11
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            PEMERIKSAAN MUTU/WARNA DAN BAU BBM
                                        </td>
                                        {([0, 1, 2] as const).map((i) => {
                                            const badVal =
                                                i === 0
                                                    ? 'tidak_normal'
                                                    : 'rusak';

                                            return (
                                                <td
                                                    key={`kmt-chk-${i}`}
                                                    colSpan={2}
                                                    className="border border-black p-0"
                                                >
                                                    <div className="grid grid-cols-2 divide-x divide-black">
                                                        <CheckToggle
                                                            checked={
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                'normal'
                                                            }
                                                            disabled={!canWrite}
                                                            onToggle={() =>
                                                                toggleSlotChoice(
                                                                    i,
                                                                    'mutu_bbm',
                                                                    'normal',
                                                                )
                                                            }
                                                        />
                                                        <CheckToggle
                                                            checked={
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                    'tidak_normal' ||
                                                                slots[i]
                                                                    .mutu_bbm ===
                                                                    'rusak'
                                                            }
                                                            disabled={!canWrite}
                                                            onToggle={() =>
                                                                toggleSlotChoice(
                                                                    i,
                                                                    'mutu_bbm',
                                                                    badVal,
                                                                )
                                                            }
                                                        />
                                                    </div>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kmt-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        NORMAL
                                                    </span>
                                                    <span className="py-1">
                                                        {i === 0
                                                            ? 'T. NORMAL'
                                                            : 'RUSAK'}
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            PENGUKURAN BERAT JENIS
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            12
                                        </td>
                                        <td className={labelCls}>
                                            - TEMPERATUR
                                        </td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.temperatur}
                                                disabled={!canWrite}
                                                placeholder="mis. 29 °C"
                                                onChange={(e) =>
                                                    setField(
                                                        'temperatur',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={labelCls}>- DENSITY</td>
                                        <td className={tdCls} colSpan={6}>
                                            <input
                                                type="text"
                                                value={value.density}
                                                disabled={!canWrite}
                                                placeholder="mis. 0.845"
                                                onChange={(e) =>
                                                    setField(
                                                        'density',
                                                        e.target.value,
                                                    )
                                                }
                                                className={cellInput}
                                            />
                                        </td>
                                    </tr>

                                    <tr>
                                        <td colSpan={8} className={sectionCls}>
                                            UNLOADING
                                        </td>
                                    </tr>
                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            13
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            PEMBACAAN FLOWMETER
                                            (SEBELUM-SESUDAH/JIKA ADA)
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kfm-val-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .flowmeter_sebelum ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'flowmeter_sebelum',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                    <input
                                                        type="text"
                                                        value={
                                                            slots[i]
                                                                .flowmeter_sesudah ??
                                                            ''
                                                        }
                                                        disabled={!canWrite}
                                                        placeholder="-"
                                                        onChange={(e) =>
                                                            setSlot(
                                                                i,
                                                                'flowmeter_sesudah',
                                                                e.target.value,
                                                            )
                                                        }
                                                        className={
                                                            cellCenterInput
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kfm-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        SEBELUM
                                                    </span>
                                                    <span className="py-1">
                                                        SESUDAH
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>

                                    <tr>
                                        <td className={noCls} rowSpan={2}>
                                            14
                                        </td>
                                        <td className={labelCls} rowSpan={2}>
                                            KONDISI TANGKI
                                        </td>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kkt-chk-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black">
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_tangki ===
                                                            'kosong'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_tangki',
                                                                'kosong',
                                                            )
                                                        }
                                                    />
                                                    <CheckToggle
                                                        checked={
                                                            slots[i]
                                                                .kondisi_tangki ===
                                                            'tidak_kosong'
                                                        }
                                                        disabled={!canWrite}
                                                        onToggle={() =>
                                                            toggleSlotChoice(
                                                                i,
                                                                'kondisi_tangki',
                                                                'tidak_kosong',
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                    <tr>
                                        {([0, 1, 2] as const).map((i) => (
                                            <td
                                                key={`kkt-lbl-${i}`}
                                                colSpan={2}
                                                className="border border-black p-0"
                                            >
                                                <div className="grid grid-cols-2 divide-x divide-black bg-neutral-50 text-center text-[10px] font-bold">
                                                    <span className="py-1">
                                                        KOSONG
                                                    </span>
                                                    <span className="py-1">
                                                        T. KOSONG
                                                    </span>
                                                </div>
                                            </td>
                                        ))}
                                    </tr>
                                </>
                            )}
                        </tbody>
                    </table>

                    {/* SUDUT BAWAH: KIRI TRANSPORTIR, KANAN PETUGAS PENERIMA DENGAN TTD BARCODE */}
                    <div className="mt-5 grid grid-cols-2 gap-8 px-4 pb-2 text-center text-xs">
                        <div className="flex flex-col items-center justify-end pt-6">
                            <div className="h-16" />
                            <input
                                type="text"
                                value={value.nama_transportir}
                                disabled={!canWrite}
                                placeholder={
                                    isMobil
                                        ? 'Nama Transportir'
                                        : 'Nama Transportir Laut / Kapal'
                                }
                                onChange={(e) =>
                                    setField(
                                        'nama_transportir',
                                        e.target.value,
                                    )
                                }
                                className="w-56 border-b border-black bg-transparent pb-0.5 text-center text-xs font-bold uppercase outline-none focus:bg-yellow-50"
                            />
                            <span className="mt-1 text-[11px] font-bold tracking-wide uppercase">
                                TRANSPORTIR
                            </span>
                        </div>

                        <div className="flex flex-col items-center">
                            <div className="flex items-center gap-1 text-[11px] font-bold uppercase">
                                <input
                                    type="text"
                                    value={value.lokasi_ttd}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setField('lokasi_ttd', e.target.value)
                                    }
                                    className="w-24 border-b border-dotted border-black bg-transparent text-right text-[11px] font-bold uppercase outline-none focus:bg-yellow-50"
                                />
                                <span>,</span>
                                <input
                                    type="date"
                                    value={value.tanggal_ttd}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setField('tanggal_ttd', e.target.value)
                                    }
                                    className="bg-transparent text-[11px] font-bold outline-none focus:bg-yellow-50"
                                />
                            </div>

                            <div className="my-2 flex min-h-[72px] flex-col items-center justify-center">
                                {value.petugas_qr ? (
                                    <a
                                        href={value.petugas_verify_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        title="Klik untuk cek verifikasi TTD Barcode"
                                        className="inline-flex flex-col items-center gap-1"
                                    >
                                        <img
                                            src={value.petugas_qr}
                                            alt="TTD Barcode Petugas Penerima"
                                            className="size-16 border border-neutral-300 bg-white p-0.5"
                                        />
                                        <span className="text-[9px] font-medium text-neutral-600">
                                            TTD BARCODE TERVERIFIKASI
                                        </span>
                                    </a>
                                ) : (
                                    <div className="flex flex-col items-center gap-1 rounded border border-dashed border-neutral-400 px-3 py-2 text-[10px] text-neutral-500">
                                        <QrCode className="size-5" />
                                        <span>
                                            TTD Barcode muncul setelah formulir
                                            disimpan
                                        </span>
                                    </div>
                                )}
                            </div>

                            <input
                                type="text"
                                value={value.nama_petugas_penerima}
                                disabled={!canWrite}
                                placeholder="Nama Petugas Penerima"
                                onChange={(e) =>
                                    setField(
                                        'nama_petugas_penerima',
                                        e.target.value,
                                    )
                                }
                                className="w-56 border-b border-black bg-transparent pb-0.5 text-center text-xs font-bold uppercase outline-none focus:bg-yellow-50"
                            />
                            <span className="mt-1 text-[11px] font-bold tracking-wide uppercase">
                                PETUGAS PENERIMA
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

function MobilePenerimaanForm({
    value,
    isMobil,
    slots,
    activeSlot,
    setActiveSlot,
    canWrite,
    saving,
    tanks,
    errorList,
    setField,
    setDetail,
    setSlot,
    toggleSlotChoice,
    onSubmit,
}: {
    value: PenerimaanBbmRecord;
    isMobil: boolean;
    slots: [KompartemenSlot, KompartemenSlot, KompartemenSlot];
    activeSlot: 0 | 1 | 2;
    setActiveSlot: (slot: 0 | 1 | 2) => void;
    canWrite: boolean;
    saving: boolean;
    tanks: string[];
    errorList: string[];
    setField: <K extends keyof PenerimaanBbmRecord>(
        key: K,
        val: PenerimaanBbmRecord[K],
    ) => void;
    setDetail: <K extends keyof Omit<PenerimaanBbmDetails, 'kompartemen'>>(
        key: K,
        val: string,
    ) => void;
    setSlot: <K extends keyof KompartemenSlot>(
        slotIndex: 0 | 1 | 2,
        key: K,
        val: KompartemenSlot[K],
    ) => void;
    toggleSlotChoice: <K extends keyof KompartemenSlot>(
        slotIndex: 0 | 1 | 2,
        key: K,
        option: KompartemenSlot[K],
    ) => void;
    onSubmit: () => void;
}) {
    const slot = slots[activeSlot];

    return (
        <div className="flex flex-col gap-3 pb-24">
            {errorList.length > 0 && (
                <div
                    role="alert"
                    className="rounded-xl border border-destructive/40 bg-destructive/10 px-3 py-2.5 text-xs text-destructive"
                >
                    {errorList[0]}
                </div>
            )}

            <datalist id="ff-mobile-unit-tanks">
                {tanks.map((tank) => (
                    <option key={tank} value={tank} />
                ))}
            </datalist>

            {/* Identitas Pengiriman */}
            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3.5">
                <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 text-sm font-semibold">
                        {isMobil ? (
                            <Truck className="size-4 text-primary" />
                        ) : (
                            <Ship className="size-4 text-primary" />
                        )}
                        <span>Data Pengiriman</span>
                    </div>
                    <Badge variant="outline" className="text-[11px]">
                        {value.no_dokumen}
                    </Badge>
                </div>

                <div className="grid grid-cols-1 gap-2.5">
                    <MobileField label="1. Tanggal">
                        <Input
                            type="date"
                            value={value.tanggal}
                            disabled={!canWrite}
                            onChange={(e) => setField('tanggal', e.target.value)}
                        />
                    </MobileField>
                    <MobileField label="Keterlambatan">
                        <Input
                            value={value.keterlambatan}
                            disabled={!canWrite}
                            placeholder="-"
                            onChange={(e) =>
                                setField('keterlambatan', e.target.value)
                            }
                        />
                    </MobileField>

                    {isMobil ? (
                        <>
                            <div className="grid grid-cols-2 gap-2">
                                <MobileField label="2. Jam Keluar Depot">
                                    <Input
                                        value={
                                            value.details.jam_keluar_depot ?? ''
                                        }
                                        disabled={!canWrite}
                                        placeholder="08.58"
                                        onChange={(e) =>
                                            setDetail(
                                                'jam_keluar_depot',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                                <MobileField label="3. Jam Masuk PLTD">
                                    <Input
                                        value={
                                            value.details.jam_masuk_pltd ?? ''
                                        }
                                        disabled={!canWrite}
                                        placeholder="09.17"
                                        onChange={(e) =>
                                            setDetail(
                                                'jam_masuk_pltd',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                            </div>
                            <MobileField label="4. No. Pol. Transportir">
                                <Input
                                    value={
                                        value.details.no_pol_transportir ?? ''
                                    }
                                    disabled={!canWrite}
                                    placeholder="DT. 9872 LE"
                                    onChange={(e) =>
                                        setDetail(
                                            'no_pol_transportir',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                            <MobileField label="5. No. Delivery Order">
                                <Input
                                    value={value.no_delivery_order}
                                    disabled={!canWrite}
                                    placeholder="8147 416 220"
                                    onChange={(e) =>
                                        setField(
                                            'no_delivery_order',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                            <div className="grid grid-cols-2 gap-2">
                                <MobileField label="6. Volume Angkut">
                                    <Input
                                        value={value.volume_angkut}
                                        disabled={!canWrite}
                                        placeholder="10.000 KL"
                                        onChange={(e) =>
                                            setField(
                                                'volume_angkut',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                                <MobileField label="7. Kode Gudang">
                                    <Input
                                        value={value.kode_gudang}
                                        disabled={!canWrite}
                                        placeholder="8014"
                                        onChange={(e) =>
                                            setField(
                                                'kode_gudang',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                            </div>
                            <MobileField label="8. Tanki Storage">
                                <Input
                                    list="ff-mobile-unit-tanks"
                                    value={value.tanki_storage}
                                    disabled={!canWrite}
                                    placeholder="LFO 2"
                                    onChange={(e) =>
                                        setField('tanki_storage', e.target.value)
                                    }
                                />
                            </MobileField>
                            <MobileField label="9. Transportir">
                                <Input
                                    value={value.transportir}
                                    disabled={!canWrite}
                                    placeholder="PT. ANS JAYA ENERGI"
                                    onChange={(e) =>
                                        setField('transportir', e.target.value)
                                    }
                                />
                            </MobileField>
                            <MobileField label="10. No. Segel">
                                <Input
                                    value={value.details.no_segel ?? ''}
                                    disabled={!canWrite}
                                    placeholder="90977, 978, 979, 980, 90981"
                                    onChange={(e) =>
                                        setDetail('no_segel', e.target.value)
                                    }
                                />
                            </MobileField>
                        </>
                    ) : (
                        <>
                            <div className="grid grid-cols-2 gap-2">
                                <MobileField label="2. Tanggal Datang">
                                    <Input
                                        value={
                                            value.details.tanggal_datang ?? ''
                                        }
                                        disabled={!canWrite}
                                        onChange={(e) =>
                                            setDetail(
                                                'tanggal_datang',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                                <MobileField label="3. Tanggal Keluar">
                                    <Input
                                        value={
                                            value.details.tanggal_keluar ?? ''
                                        }
                                        disabled={!canWrite}
                                        onChange={(e) =>
                                            setDetail(
                                                'tanggal_keluar',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                            </div>
                            <MobileField label="4. No. BL">
                                <Input
                                    value={value.details.no_bl ?? ''}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setDetail('no_bl', e.target.value)
                                    }
                                />
                            </MobileField>
                            <MobileField label="5. No. Delivery Order">
                                <Input
                                    value={value.no_delivery_order}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setField(
                                            'no_delivery_order',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                            <div className="grid grid-cols-2 gap-2">
                                <MobileField label="6. Isi Muatan">
                                    <Input
                                        value={value.volume_angkut}
                                        disabled={!canWrite}
                                        onChange={(e) =>
                                            setField(
                                                'volume_angkut',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                                <MobileField label="7. Kode Gudang">
                                    <Input
                                        value={value.kode_gudang}
                                        disabled={!canWrite}
                                        onChange={(e) =>
                                            setField(
                                                'kode_gudang',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </MobileField>
                            </div>
                        </>
                    )}
                </div>
            </div>

            {/* Checklist & Unloading per Kompartemen */}
            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3.5">
                <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 text-sm font-semibold">
                        <ShieldCheck className="size-4 text-primary" />
                        <span>Checklist & Unloading</span>
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-1.5 rounded-lg bg-muted p-1">
                    {([0, 1, 2] as const).map((idx) => (
                        <button
                            key={idx}
                            type="button"
                            onClick={() => setActiveSlot(idx)}
                            className={cn(
                                'rounded-md py-1.5 text-xs font-medium transition-colors',
                                activeSlot === idx
                                    ? 'bg-background text-foreground shadow-xs'
                                    : 'text-muted-foreground',
                            )}
                        >
                            Kompartemen {idx + 1}
                        </button>
                    ))}
                </div>

                {isMobil ? (
                    <div className="flex flex-col gap-3">
                        <MobileChoiceGroup
                            label="11. Kondisi Segel"
                            options={[
                                { value: 'normal', label: 'Normal' },
                                { value: 'abnormal', label: 'Abnormal' },
                            ]}
                            value={slot.kondisi_segel ?? ''}
                            disabled={!canWrite}
                            onToggle={(v) =>
                                toggleSlotChoice(
                                    activeSlot,
                                    'kondisi_segel',
                                    v as KompartemenSlot['kondisi_segel'],
                                )
                            }
                        />
                        <div className="grid grid-cols-2 gap-2">
                            <MobileField label="12. Sounding Depot (mm)">
                                <Input
                                    value={slot.sounding_depot ?? ''}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setSlot(
                                            activeSlot,
                                            'sounding_depot',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                            <MobileField label="Sounding PLTD (mm)">
                                <Input
                                    value={slot.sounding_pltd ?? ''}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setSlot(
                                            activeSlot,
                                            'sounding_pltd',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                        </div>
                        <MobileChoiceGroup
                            label="13. Mutu / Warna / Bau BBM"
                            options={[
                                { value: 'normal', label: 'Normal' },
                                {
                                    value:
                                        activeSlot === 0
                                            ? 'tidak_normal'
                                            : 'rusak',
                                    label:
                                        activeSlot === 0
                                            ? 'T. Normal'
                                            : 'Rusak',
                                },
                            ]}
                            value={
                                slot.mutu_bbm === 'tidak_normal' ||
                                slot.mutu_bbm === 'rusak'
                                    ? activeSlot === 0
                                        ? 'tidak_normal'
                                        : 'rusak'
                                    : (slot.mutu_bbm ?? '')
                            }
                            disabled={!canWrite}
                            onToggle={(v) =>
                                toggleSlotChoice(
                                    activeSlot,
                                    'mutu_bbm',
                                    v as KompartemenSlot['mutu_bbm'],
                                )
                            }
                        />
                    </div>
                ) : (
                    <div className="flex flex-col gap-3">
                        <MobileField label="8. Sounding Cargo Portside (mm)">
                            <Input
                                value={slot.portside_mm ?? ''}
                                disabled={!canWrite}
                                onChange={(e) =>
                                    setSlot(
                                        activeSlot,
                                        'portside_mm',
                                        e.target.value,
                                    )
                                }
                            />
                        </MobileField>
                        <MobileChoiceGroup
                            label="Status Portside"
                            options={[
                                { value: 'sesuai', label: 'Sesuai' },
                                { value: 'tidak_sesuai', label: 'T. Sesuai' },
                            ]}
                            value={slot.portside_status ?? ''}
                            disabled={!canWrite}
                            onToggle={(v) =>
                                toggleSlotChoice(
                                    activeSlot,
                                    'portside_status',
                                    v as KompartemenSlot['portside_status'],
                                )
                            }
                        />
                        <MobileField label="9. Sounding Cargo Starboard (mm)">
                            <Input
                                value={slot.starboard_mm ?? ''}
                                disabled={!canWrite}
                                onChange={(e) =>
                                    setSlot(
                                        activeSlot,
                                        'starboard_mm',
                                        e.target.value,
                                    )
                                }
                            />
                        </MobileField>
                        <MobileChoiceGroup
                            label="Status Starboard"
                            options={[
                                { value: 'sesuai', label: 'Sesuai' },
                                { value: 'tidak_sesuai', label: 'T. Sesuai' },
                            ]}
                            value={slot.starboard_status ?? ''}
                            disabled={!canWrite}
                            onToggle={(v) =>
                                toggleSlotChoice(
                                    activeSlot,
                                    'starboard_status',
                                    v as KompartemenSlot['starboard_status'],
                                )
                            }
                        />
                        <div className="grid grid-cols-2 gap-2">
                            <MobileField label="10. Tangki Bunker (Kiri)">
                                <Input
                                    value={slot.bunker_sebelum ?? ''}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setSlot(
                                            activeSlot,
                                            'bunker_sebelum',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                            <MobileField label="Tangki Bunker (Kanan)">
                                <Input
                                    value={slot.bunker_sesudah ?? ''}
                                    disabled={!canWrite}
                                    onChange={(e) =>
                                        setSlot(
                                            activeSlot,
                                            'bunker_sesudah',
                                            e.target.value,
                                        )
                                    }
                                />
                            </MobileField>
                        </div>
                        <MobileChoiceGroup
                            label="11. Mutu / Warna / Bau BBM"
                            options={[
                                { value: 'normal', label: 'Normal' },
                                {
                                    value:
                                        activeSlot === 0
                                            ? 'tidak_normal'
                                            : 'rusak',
                                    label:
                                        activeSlot === 0
                                            ? 'T. Normal'
                                            : 'Rusak',
                                },
                            ]}
                            value={
                                slot.mutu_bbm === 'tidak_normal' ||
                                slot.mutu_bbm === 'rusak'
                                    ? activeSlot === 0
                                        ? 'tidak_normal'
                                        : 'rusak'
                                    : (slot.mutu_bbm ?? '')
                            }
                            disabled={!canWrite}
                            onToggle={(v) =>
                                toggleSlotChoice(
                                    activeSlot,
                                    'mutu_bbm',
                                    v as KompartemenSlot['mutu_bbm'],
                                )
                            }
                        />
                    </div>
                )}

                <div className="grid grid-cols-2 gap-2 pt-1">
                    <MobileField label="Flowmeter Sebelum">
                        <Input
                            value={slot.flowmeter_sebelum ?? ''}
                            disabled={!canWrite}
                            onChange={(e) =>
                                setSlot(
                                    activeSlot,
                                    'flowmeter_sebelum',
                                    e.target.value,
                                )
                            }
                        />
                    </MobileField>
                    <MobileField label="Flowmeter Sesudah">
                        <Input
                            value={slot.flowmeter_sesudah ?? ''}
                            disabled={!canWrite}
                            onChange={(e) =>
                                setSlot(
                                    activeSlot,
                                    'flowmeter_sesudah',
                                    e.target.value,
                                )
                            }
                        />
                    </MobileField>
                </div>

                <MobileChoiceGroup
                    label={
                        isMobil
                            ? '16. Kondisi Tangki Mobil'
                            : '14. Kondisi Tangki'
                    }
                    options={[
                        { value: 'kosong', label: 'Kosong' },
                        { value: 'tidak_kosong', label: 'T. Kosong' },
                    ]}
                    value={slot.kondisi_tangki ?? ''}
                    disabled={!canWrite}
                    onToggle={(v) =>
                        toggleSlotChoice(
                            activeSlot,
                            'kondisi_tangki',
                            v as KompartemenSlot['kondisi_tangki'],
                        )
                    }
                />
            </div>

            {/* Pengukuran Berat Jenis */}
            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3.5">
                <div className="flex items-center gap-2 text-sm font-semibold">
                    <Thermometer className="size-4 text-primary" />
                    <span>Pengukuran Berat Jenis</span>
                </div>
                <div className="grid grid-cols-2 gap-2">
                    <MobileField label="Temperatur">
                        <Input
                            value={value.temperatur}
                            disabled={!canWrite}
                            onChange={(e) =>
                                setField('temperatur', e.target.value)
                            }
                        />
                    </MobileField>
                    <MobileField label="Density">
                        <Input
                            value={value.density}
                            disabled={!canWrite}
                            onChange={(e) => setField('density', e.target.value)}
                        />
                    </MobileField>
                </div>
            </div>

            {/* Penanda Tangan + TTD BARCODE di sudut kanan bawah */}
            <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3.5">
                <div className="flex items-center gap-2 text-sm font-semibold">
                    <UserCheck className="size-4 text-primary" />
                    <span>Penanda Tangan</span>
                </div>
                <div className="grid grid-cols-2 gap-2">
                    <MobileField label="Lokasi">
                        <Input
                            value={value.lokasi_ttd}
                            disabled={!canWrite}
                            onChange={(e) =>
                                setField('lokasi_ttd', e.target.value)
                            }
                        />
                    </MobileField>
                    <MobileField label="Tanggal TTD">
                        <Input
                            type="date"
                            value={value.tanggal_ttd}
                            disabled={!canWrite}
                            onChange={(e) =>
                                setField('tanggal_ttd', e.target.value)
                            }
                        />
                    </MobileField>
                </div>
                <MobileField label="Nama Transportir">
                    <Input
                        value={value.nama_transportir}
                        disabled={!canWrite}
                        onChange={(e) =>
                            setField('nama_transportir', e.target.value)
                        }
                    />
                </MobileField>
                <MobileField label="Nama Petugas Penerima">
                    <Input
                        value={value.nama_petugas_penerima}
                        disabled={!canWrite}
                        onChange={(e) =>
                            setField('nama_petugas_penerima', e.target.value)
                        }
                    />
                </MobileField>

                <div className="flex items-center justify-end pt-1">
                    {value.petugas_qr ? (
                        <a
                            href={value.petugas_verify_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex flex-col items-center gap-1 rounded-lg border border-border bg-background p-2.5 text-center"
                        >
                            <img
                                src={value.petugas_qr}
                                alt="TTD Barcode Petugas Penerima"
                                className="size-16"
                            />
                            <span className="text-[10px] font-semibold text-foreground">
                                TTD Barcode Petugas Penerima
                            </span>
                        </a>
                    ) : (
                        <div className="flex items-center gap-2 rounded-lg border border-dashed border-border px-3 py-2 text-[11px] text-muted-foreground">
                            <QrCode className="size-4" />
                            <span>TTD Barcode otomatis dibuat setelah simpan</span>
                        </div>
                    )}
                </div>
            </div>

            {canWrite && (
                <StickyActionBar>
                    <Button
                        type="button"
                        onClick={onSubmit}
                        disabled={saving}
                        className="w-full gap-2"
                    >
                        <Save className="size-4" />
                        {saving ? 'Menyimpan…' : 'Simpan Formulir'}
                    </Button>
                </StickyActionBar>
            )}
        </div>
    );
}

function MobileField({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <label className="flex flex-col gap-1">
            <span className="text-[11px] font-medium text-muted-foreground">
                {label}
            </span>
            {children}
        </label>
    );
}

function MobileChoiceGroup({
    label,
    options,
    value,
    disabled,
    onToggle,
}: {
    label: string;
    options: Array<{ value: string; label: string }>;
    value: string;
    disabled: boolean;
    onToggle: (value: string) => void;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <span className="text-[11px] font-medium text-muted-foreground">
                {label}
            </span>
            <div className="grid grid-cols-2 gap-2">
                {options.map((opt) => {
                    const active = value === opt.value;

                    return (
                        <button
                            key={opt.value}
                            type="button"
                            disabled={disabled}
                            onClick={() => onToggle(opt.value)}
                            className={cn(
                                'flex h-9 items-center justify-center gap-1.5 rounded-lg border text-xs font-medium transition-colors',
                                active
                                    ? 'border-primary bg-primary/10 text-primary'
                                    : 'border-border bg-background text-foreground',
                            )}
                        >
                            {active && <Check className="size-3.5" />}
                            <span>{opt.label}</span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

export { Clock, FileText, Fuel, Gauge };
