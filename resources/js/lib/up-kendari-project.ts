/** Shapes of the Input Project of UP Kendari (App\Support\UpKendariProject). */
import { dateLabel } from '@/lib/up-kendari-formulir';

export type ProjectField = {
    key: string;
    label: string;
    type: 'text' | 'textarea' | 'date' | 'select';
    required?: boolean;
    options?: string[];
    /** Shown in the table of the list. */
    list?: boolean;
    max?: number;
    placeholder?: string;
};

export type ProjectDefinition = {
    key: string;
    title: string;
    /** One record in words: "Peralatan", "Sertifikat". */
    noun: string;
    heading: string[];
    fields: ProjectField[];
    title_field: string;
    /** The field that places a record in a semester; null = printed in every report. */
    date_field: string | null;
    files: { label: string; pdf: boolean } | null;
    specs: boolean;
};

export type ProjectFile = {
    path: string;
    name: string;
    url: string;
    pdf: boolean;
};

export type ProjectSpecs = {
    judul: string;
    items: { label: string; isi: string }[];
};

export type ProjectRecord = {
    id: number | null;
    data: Record<string, string>;
    specs: ProjectSpecs;
    files: ProjectFile[];
};

export type ProjectListItem = {
    id: number;
    title: string;
    data: Record<string, string>;
    files: ProjectFile[];
    specs_count: number;
};

export type ProjectLimits = {
    files: number;
    file_kb: number;
    request_kb: number;
};

/** A stored value as it reads in a list. */
export function fieldText(field: ProjectField, value: string): string {
    return field.type === 'date' && value ? dateLabel(value) : value;
}
