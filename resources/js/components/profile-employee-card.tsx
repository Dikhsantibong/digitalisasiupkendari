import { Form } from '@inertiajs/react';
import { BadgeCheck, ContactRound } from 'lucide-react';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import {
    EmployeeDocumentsSection,
    EmployeePersonalSection,
    useEmployeeDocuments,
} from '@/components/employee-personal-data';
import type {
    EmployeePersonalData,
    EmployeePersonalOptions,
} from '@/components/employee-personal-data';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type ProfileStatus = {
    filled: number;
    total: number;
    missing: string[];
};

type Props = {
    employee: EmployeePersonalData & { not_owned_data: string[] };
    options: EmployeePersonalOptions;
    status: ProfileStatus;
};

/** The sections of the employee form, inside the one card of the profile page. */
const PLAIN_SECTION = 'rounded-none border-0 bg-transparent p-0';

/** Data Pegawai: what the user fills in themself of the own row in Master Pegawai. */
export function ProfileEmployeeCard(props: Props) {
    const { status } = props;
    const complete = status.missing.length === 0;
    // A saved form starts again from what the server holds: a new sertifikat has its id then.
    const [saves, setSaves] = useState(0);

    return (
        <div
            id="data-pegawai"
            className="scroll-mt-20 rounded-2xl border border-border bg-card p-4 shadow-xs sm:p-5"
        >
            <div className="flex items-center gap-3 border-b border-border/70 pb-3.5">
                <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <ContactRound className="size-5" />
                </div>
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-base font-semibold text-foreground">
                            Data Pegawai
                        </h2>
                        {complete ? (
                            <Badge
                                variant="secondary"
                                className="gap-1 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                            >
                                <BadgeCheck className="size-3.5" />
                                Lengkap
                            </Badge>
                        ) : (
                            <Badge variant="outline" className="text-xs">
                                {status.filled} dari {status.total} terisi
                            </Badge>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Isi sendiri data Anda. Hanya terlihat oleh Anda dan
                        pengelola data pegawai.
                    </p>
                </div>
            </div>

            {!complete && (
                <p className="mt-3.5 rounded-xl border border-amber-300 bg-amber-50 px-3 py-2 text-[12.5px] leading-snug text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                    <span className="font-semibold">Belum diisi:</span>{' '}
                    {status.missing.join(', ')}. Boleh disimpan bertahap.
                </p>
            )}

            <EmployeeDataForm
                key={saves}
                {...props}
                onSaved={() => setSaves((count) => count + 1)}
            />
        </div>
    );
}

function EmployeeDataForm({
    employee,
    options,
    onSaved,
}: Props & { onSaved: () => void }) {
    const documents = useEmployeeDocuments(employee, options);

    return (
        <Form
            {...ProfileController.updateEmployee.form()}
            transform={(data) => ({
                ...data,
                contract_status:
                    data.contract_status === 'none' ? '' : data.contract_status,
                education_level:
                    data.education_level === 'none' ? '' : data.education_level,
                ...documents.payload(),
            })}
            options={{ preserveScroll: true }}
            encType="multipart/form-data"
            onSuccess={onSaved}
            className="mt-4 flex flex-col gap-5"
        >
            {({ errors, processing }) => (
                <>
                    <EmployeePersonalSection
                        employee={employee}
                        options={options}
                        errors={errors}
                        notOwned={employee.not_owned_data}
                        className={PLAIN_SECTION}
                    />
                    <EmployeeDocumentsSection
                        employee={employee}
                        options={options}
                        errors={errors}
                        documents={documents}
                        className={`${PLAIN_SECTION} border-t border-border pt-5`}
                    />
                    <Button
                        disabled={processing}
                        data-test="save-employee-data-button"
                        className="w-full sm:w-fit"
                    >
                        Simpan Data Pegawai
                    </Button>
                </>
            )}
        </Form>
    );
}
