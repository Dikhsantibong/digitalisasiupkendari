import { MeetingPage } from '@/components/project-leader/meeting-page';
import type { MeetingProps } from '@/components/project-leader/meeting-page';
import { dashboard } from '@/routes';
import input from '@/routes/project-leader/input';
import sheet from '@/routes/project-leader/input/sheet';

export default function ProjectLeaderJadwalMeeting(props: MeetingProps) {
    return <MeetingPage {...props} />;
}

ProjectLeaderJadwalMeeting.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard() },
        { title: 'Input Project Leader', href: input.index() },
        { title: 'Jadwal Meeting JPT', href: sheet.show('jadwal-meeting') },
    ],
};
