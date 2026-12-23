import { Head } from '@inertiajs/react';
import { ProjectForm } from '@/components/up-kendari/project-form';
import { ProjectList } from '@/components/up-kendari/project-list';
import type {
    ProjectDefinition,
    ProjectLimits,
    ProjectListItem,
    ProjectRecord,
} from '@/lib/up-kendari-project';

export type ProjectPageProps = {
    project: ProjectDefinition;
    can_write: boolean;
    limits: ProjectLimits;
    /** The opened (or new) record; null on the list. */
    record: ProjectRecord | null;
    records?: ProjectListItem[];
    filters?: { year: number | null };
    options?: { years: number[] };
};

/** One Input Project of UP Kendari: its list, or the form of a record. */
export function UpKendariProjectPage(props: ProjectPageProps) {
    const { project, record } = props;

    return (
        <>
            <Head title={project.title} />
            {record ? (
                <ProjectForm
                    // Another record (or the new one once saved) starts from its own data.
                    key={record.id ?? 'baru'}
                    project={project}
                    record={record}
                    limits={props.limits}
                    canWrite={props.can_write}
                />
            ) : (
                <ProjectList
                    project={project}
                    records={props.records ?? []}
                    year={props.filters?.year ?? null}
                    years={props.options?.years ?? []}
                    canWrite={props.can_write}
                />
            )}
        </>
    );
}
