/** Shapes of the CBM/PDM formulir of UP Kendari (App\Support\UpKendariFormulir). */
import type { SavedPhoto } from '@/components/har/kegiatan-photos';

export type FormulirColumn = {
    key: string;
    label: string;
    unit: string | null;
};

export type FormulirRow = {
    key: string;
    /** Printed on the first of the rows that share it. */
    no: number;
    label: string;
    /** The upright title left of the rows that share a number. */
    group: string | null;
};

export type IdentityField = 'nomor_seri' | 'titik_ambil_data' | 'merk_tipe_oli';
export type TextField = 'analisa' | 'rekomendasi' | 'keterangan';

export type FormulirDefinition = {
    key: string;
    title: string;
    heading: string[];
    identity: { key: IdentityField; label: string }[];
    column_group: string | null;
    columns: FormulirColumn[];
    rows: FormulirRow[];
    text_no: number;
};

export type FormulirRecord = Record<IdentityField | TextField, string> & {
    id: number | null;
    site_unit_id: number | null;
    measured_at: string;
    engine: string;
    values: Record<string, Record<string, string>>;
    photos: SavedPhoto[];
};

export type FormulirListItem = {
    id: number;
    site: string;
    measured_at: string;
    date_label: string;
    engine: string;
    titik_ambil_data: string;
    keterangan: string;
    photos_count: number;
    input_by: string;
};

export type FormulirSite = { id: number; name: string };
export type FormulirMachine = { name: string; serial_number: string };

export const TEXT_FIELDS: { key: TextField; label: string }[] = [
    { key: 'analisa', label: 'Analisa' },
    { key: 'rekomendasi', label: 'Rekomendasi' },
    { key: 'keterangan', label: 'Keterangan' },
];

/** "TBN (mgKOH/g)" */
export function columnTitle(column: FormulirColumn): string {
    return column.unit ? `${column.label} (${column.unit})` : column.label;
}

/** "Senin, 21 Desember 2026" of a yyyy-mm-dd date. */
export function dayDateLabel(date: string): string {
    const value = new Date(`${date}T00:00:00`);

    return Number.isNaN(value.getTime())
        ? ''
        : value.toLocaleDateString('id-ID', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          });
}

/** "21 Desember 2026" of a yyyy-mm-dd date. */
export function dateLabel(date: string): string {
    const value = new Date(`${date}T00:00:00`);

    return Number.isNaN(value.getTime())
        ? ''
        : value.toLocaleDateString('id-ID', {
              day: 'numeric',
              month: 'long',
              year: 'numeric',
          });
}
