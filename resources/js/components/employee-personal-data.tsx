import { ExternalLink, FileText, Plus, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { prepareImageFile } from '@/lib/image-upload';
import type { EmployeeDetail, EmployeeFormOptions } from '@/types';

const NO_SELECTION = 'none';

/** Mirrors EmployeeRequest. */
const MAX_CERTIFICATES = 20;

type CertificateDraft = {
    key: string;
    id: number | null;
    name: string;
    /** yyyy-mm-dd, empty when not known. */
    valid_until: string;
    url: string | null;
    file: File | null;
};

type SectionProps = {
    employee?: EmployeeDetail;
    options: EmployeeFormOptions;
    errors: Record<string, string>;
};

const megabytes = (kb: number) =>
    `${(kb / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`;

/** The ijazah file and the list of certificates, which the form sends next to its own fields. */
export function useEmployeeDocuments(
    employee: EmployeeDetail | undefined,
    options: EmployeeFormOptions,
) {
    const [diploma, setDiploma] = useState<File | null>(null);
    const [diplomaRemoved, setDiplomaRemoved] = useState(false);
    const [certificates, setCertificates] = useState<CertificateDraft[]>(() =>
        (employee?.certificates ?? []).map((certificate) => ({
            key: `saved-${certificate.id}`,
            ...certificate,
            valid_until: certificate.valid_until ?? '',
            file: null,
        })),
    );
    const nextKey = useRef(0);

    const patch = (key: string, change: Partial<CertificateDraft>) =>
        setCertificates((rows) =>
            rows.map((row) => (row.key === key ? { ...row, ...change } : row)),
        );

    /** Makes a photo smaller, and refuses a file the server would not take. */
    const accept = async (
        file: File,
        replaced: File | null,
    ): Promise<File | null> => {
        const ready = file.type.startsWith('image/')
            ? await prepareImageFile(file)
            : file;

        if (!ready) {
            return null;
        }

        if (ready.size > options.max_document_kb * 1024) {
            toast.error(
                `Berkas terlalu besar. Maksimal ${megabytes(options.max_document_kb)} per berkas.`,
            );

            return null;
        }

        const chosen = [diploma, ...certificates.map((row) => row.file)]
            .filter((other) => other !== null && other !== replaced)
            .reduce((sum, other) => sum + (other?.size ?? 0), ready.size);

        // Some room is left for the other fields of the form.
        if (chosen > (options.max_request_kb - 512) * 1024) {
            toast.error(
                'Total berkas dalam sekali simpan terlalu besar. Simpan dulu, lalu tambahkan berkas berikutnya.',
            );

            return null;
        }

        return ready;
    };

    return {
        diploma,
        diplomaRemoved,
        certificates,
        chooseDiploma: async (file: File) => {
            const ready = await accept(file, diploma);

            if (ready) {
                setDiploma(ready);
                setDiplomaRemoved(false);
            }
        },
        removeDiploma: () => {
            setDiploma(null);
            setDiplomaRemoved(true);
        },
        addCertificate: () => {
            nextKey.current += 1;
            const key = `new-${nextKey.current}`;
            setCertificates((rows) => [
                ...rows,
                {
                    key,
                    id: null,
                    name: '',
                    valid_until: '',
                    url: null,
                    file: null,
                },
            ]);
        },
        renameCertificate: (key: string, name: string) => patch(key, { name }),
        dateCertificate: (key: string, valid_until: string) =>
            patch(key, { valid_until }),
        chooseCertificate: async (row: CertificateDraft, file: File) => {
            const ready = await accept(file, row.file);

            if (ready) {
                patch(row.key, { file: ready });
            }
        },
        removeCertificate: (key: string) =>
            setCertificates((rows) => rows.filter((row) => row.key !== key)),
        payload: () => ({
            ...(diploma ? { diploma } : {}),
            remove_diploma: diplomaRemoved ? '1' : '0',
            sync_certificates: '1',
            certificates: certificates.map((row) => ({
                id: row.id ?? '',
                name: row.name,
                valid_until: row.valid_until,
                ...(row.file ? { file: row.file } : {}),
            })),
        }),
    };
}

export function EmployeePersonalSection({
    employee,
    options,
    errors,
}: SectionProps) {
    return (
        <section className="flex flex-col gap-4 rounded-md border border-border bg-card p-4">
            <h2 className="text-base font-semibold text-foreground">
                Kontrak &amp; Data Pribadi
            </h2>

            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Status Kontrak"
                    error={errors.contract_status}
                >
                    <OptionSelect
                        name="contract_status"
                        value={employee?.contract_status}
                        options={options.contract_statuses}
                    />
                </FormField>

                <FormField label="No. HP" htmlFor="phone" error={errors.phone}>
                    <Input
                        id="phone"
                        name="phone"
                        type="tel"
                        defaultValue={employee?.phone ?? ''}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="No. KTP"
                    htmlFor="id_card_number"
                    hint="16 angka"
                    error={errors.id_card_number}
                >
                    <Input
                        id="id_card_number"
                        name="id_card_number"
                        inputMode="numeric"
                        defaultValue={employee?.id_card_number ?? ''}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="No. NPWP"
                    htmlFor="npwp"
                    hint="15 atau 16 angka"
                    error={errors.npwp}
                >
                    <Input
                        id="npwp"
                        name="npwp"
                        inputMode="numeric"
                        defaultValue={employee?.npwp ?? ''}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="Email"
                    htmlFor="personal_email"
                    hint="Email pribadi pegawai, bukan email untuk login."
                    error={errors.personal_email}
                >
                    <Input
                        id="personal_email"
                        name="personal_email"
                        type="email"
                        defaultValue={employee?.personal_email ?? ''}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="Alamat"
                    htmlFor="address"
                    error={errors.address}
                >
                    <Textarea
                        id="address"
                        name="address"
                        rows={2}
                        maxLength={500}
                        defaultValue={employee?.address ?? ''}
                    />
                </FormField>

                <FormField
                    label="KPJ BPJS Ketenagakerjaan"
                    htmlFor="bpjs_kpj"
                    error={errors.bpjs_kpj}
                >
                    <Input
                        id="bpjs_kpj"
                        name="bpjs_kpj"
                        defaultValue={employee?.bpjs_kpj ?? ''}
                        maxLength={32}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="Kode TK BPJS Ketenagakerjaan"
                    htmlFor="bpjs_member_code"
                    error={errors.bpjs_member_code}
                >
                    <Input
                        id="bpjs_member_code"
                        name="bpjs_member_code"
                        defaultValue={employee?.bpjs_member_code ?? ''}
                        maxLength={32}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="No. BPJS Kesehatan"
                    htmlFor="bpjs_health_number"
                    error={errors.bpjs_health_number}
                >
                    <Input
                        id="bpjs_health_number"
                        name="bpjs_health_number"
                        defaultValue={employee?.bpjs_health_number ?? ''}
                        maxLength={32}
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    label="No. Rekening DPLK"
                    htmlFor="dplk_account_number"
                    hint="BNI Simponi"
                    error={errors.dplk_account_number}
                >
                    <Input
                        id="dplk_account_number"
                        name="dplk_account_number"
                        defaultValue={employee?.dplk_account_number ?? ''}
                        maxLength={32}
                        autoComplete="off"
                    />
                </FormField>

                <div className="sm:col-span-2">
                    <FormField
                        label="Keterangan"
                        htmlFor="notes"
                        error={errors.notes}
                    >
                        <Textarea
                            id="notes"
                            name="notes"
                            rows={2}
                            maxLength={2000}
                            defaultValue={employee?.notes ?? ''}
                        />
                    </FormField>
                </div>
            </div>
        </section>
    );
}

export function EmployeeDocumentsSection({
    employee,
    options,
    errors,
    documents,
}: SectionProps & { documents: ReturnType<typeof useEmployeeDocuments> }) {
    return (
        <section className="flex flex-col gap-4 rounded-md border border-border bg-card p-4">
            <div className="flex flex-col gap-1">
                <h2 className="text-base font-semibold text-foreground">
                    Ijazah &amp; Sertifikat
                </h2>
                <p className="text-xs text-muted-foreground">
                    Berkas PDF atau foto (JPG, PNG, WebP), maksimal{' '}
                    {megabytes(options.max_document_kb)} per berkas. Hanya
                    terlihat oleh yang berhak mengubah data pegawai.
                </p>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    label="Jenjang Pendidikan"
                    error={errors.education_level}
                >
                    <OptionSelect
                        name="education_level"
                        value={employee?.education_level}
                        options={options.education_levels}
                    />
                </FormField>

                <FormField label="Berkas Ijazah" error={errors.diploma}>
                    <DocumentPicker
                        label="ijazah"
                        file={documents.diploma}
                        url={
                            documents.diplomaRemoved
                                ? null
                                : (employee?.diploma_url ?? null)
                        }
                        onChoose={documents.chooseDiploma}
                        onRemove={documents.removeDiploma}
                    />
                </FormField>
            </div>

            <div className="flex flex-col gap-3 border-t border-border pt-4">
                <div className="flex items-center justify-between gap-2">
                    <h3 className="text-[13px] font-medium text-foreground">
                        Sertifikat
                    </h3>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={documents.addCertificate}
                        disabled={
                            documents.certificates.length >= MAX_CERTIFICATES
                        }
                    >
                        <Plus className="size-4" />
                        Tambah Sertifikat
                    </Button>
                </div>

                {documents.certificates.length === 0 && (
                    <p className="text-xs text-muted-foreground">
                        Belum ada sertifikat.
                    </p>
                )}

                {documents.certificates.map((row, index) => (
                    <div
                        key={row.key}
                        className="relative grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_minmax(0,1fr)_auto] sm:items-start"
                    >
                        <FormField
                            label={`Nama sertifikat ${index + 1}`}
                            htmlFor={`certificate-${row.key}`}
                            required
                            error={errors[`certificates.${index}.name`]}
                        >
                            <Input
                                id={`certificate-${row.key}`}
                                value={row.name}
                                onChange={(event) =>
                                    documents.renameCertificate(
                                        row.key,
                                        event.target.value,
                                    )
                                }
                                maxLength={160}
                                placeholder="mis. Ahli K3 Umum"
                                autoComplete="off"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Berlaku sampai"
                            htmlFor={`certificate-until-${row.key}`}
                            error={errors[`certificates.${index}.valid_until`]}
                        >
                            <Input
                                id={`certificate-until-${row.key}`}
                                type="date"
                                max="9999-12-31"
                                value={row.valid_until}
                                onChange={(event) =>
                                    documents.dateCertificate(
                                        row.key,
                                        event.target.value,
                                    )
                                }
                            />
                        </FormField>
                        <FormField
                            label="Berkas"
                            error={
                                errors[`certificates.${index}.file`] ??
                                errors[`certificates.${index}.id`]
                            }
                        >
                            <DocumentPicker
                                label={`sertifikat ${index + 1}`}
                                file={row.file}
                                url={row.url}
                                onChoose={(file) =>
                                    documents.chooseCertificate(row, file)
                                }
                            />
                        </FormField>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="absolute right-0 bottom-0 h-9 text-destructive hover:bg-destructive/10 hover:text-destructive sm:static sm:mt-6"
                            onClick={() => documents.removeCertificate(row.key)}
                            aria-label={`Hapus sertifikat ${index + 1}`}
                        >
                            <Trash2 className="size-4" />
                        </Button>
                    </div>
                ))}
            </div>
        </section>
    );
}

function OptionSelect({
    name,
    value,
    options,
}: {
    name: string;
    value?: string | null;
    options: { value: string; label: string }[];
}) {
    return (
        <Select name={name} defaultValue={value ?? NO_SELECTION}>
            <SelectTrigger className="w-full">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NO_SELECTION}>Belum diisi</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function DocumentPicker({
    label,
    file,
    url,
    onChoose,
    onRemove,
}: {
    label: string;
    file: File | null;
    url: string | null;
    onChoose: (file: File) => void;
    onRemove?: () => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const filled = file !== null || url !== null;

    return (
        <div className="flex min-h-9 flex-wrap items-center gap-2">
            <input
                ref={input}
                type="file"
                accept="application/pdf,image/jpeg,image/png,image/webp"
                aria-label={`Berkas ${label}`}
                className="sr-only"
                onChange={(event) => {
                    const chosen = event.target.files?.[0];
                    event.target.value = '';

                    if (chosen) {
                        onChoose(chosen);
                    }
                }}
            />
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="h-9"
                onClick={() => input.current?.click()}
            >
                <Upload className="size-4" />
                {filled ? 'Ganti' : 'Pilih Berkas'}
            </Button>
            {file ? (
                <span className="flex min-w-0 items-center gap-1.5 text-[13px] text-foreground">
                    <FileText className="size-4 shrink-0 text-primary" />
                    <span className="truncate">{file.name}</span>
                </span>
            ) : url ? (
                <a
                    href={url}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1.5 text-[13px] font-medium text-primary hover:underline"
                >
                    <ExternalLink className="size-4" />
                    Lihat berkas
                </a>
            ) : (
                <span className="text-[13px] text-muted-foreground">
                    Belum ada berkas
                </span>
            )}
            {filled && onRemove && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="h-9 text-destructive hover:bg-destructive/10 hover:text-destructive"
                    onClick={onRemove}
                    aria-label={`Hapus berkas ${label}`}
                >
                    <Trash2 className="size-4" />
                </Button>
            )}
        </div>
    );
}
