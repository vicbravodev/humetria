import { CalendarDays, Link2, Lock, User, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { datesFact, entryFact } from '@/lib/surveys/application-text';
import { applicationState } from '@/lib/surveys/detail-text';
import { modeLabel } from '@/lib/surveys/list-text';
import type {
    ApplicationDetail,
    ApplicationParticipation,
    ApplicationSurvey,
    PageFact,
} from '@/types';

/** The top of an application: its survey and version, its state, how it reaches people, its mode and its days. */
export default function ApplicationHeader({
    survey,
    application,
    participation,
    children,
}: {
    survey: ApplicationSurvey;
    application: ApplicationDetail;
    participation: ApplicationParticipation;
    children?: ReactNode;
}) {
    const state = applicationState(application.status);
    const facts: PageFact[] = [
        {
            icon: application.entry === 'open_link' ? Link2 : Users,
            text: entryFact(
                application.entry,
                application.status,
                participation.invited,
            ),
        },
        {
            icon: survey.mode === 'anonymous' ? Lock : User,
            text: modeLabel(survey.mode),
        },
        { icon: CalendarDays, text: datesFact(application.dates) },
    ];

    return (
        <PageHeader
            caption={`${survey.name} · Versión ${application.version}`}
            title={application.name}
            status={<Badge variant={state.variant}>{state.label}</Badge>}
            facts={facts}
        >
            {children}
        </PageHeader>
    );
}
