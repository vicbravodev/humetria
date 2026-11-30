import { CalendarDays, Lock, User, Users } from 'lucide-react';
import type { ReactNode } from 'react';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { groupsFactText } from '@/lib/group-minimum';
import { applicationState, entryLabel } from '@/lib/surveys/detail-text';
import type { PageFact, SurveyResultsApplication } from '@/types';

/** The top of the results of an application: its state, how people entered and its fields, its anonymity and its dates. */
export default function ResultsHeader({
    survey,
    application,
    minGroup,
    children,
}: {
    survey: { name: string; mode: 'anonymous' | 'identified' };
    application: SurveyResultsApplication;
    minGroup: number;
    children?: ReactNode;
}) {
    const state = applicationState(application.status);
    const fields = application.fields.map(
        (field) => `${field.label}: ${field.value}`,
    );
    const facts: PageFact[] = [
        {
            icon: Users,
            text: [entryLabel(application.entry), ...fields].join(' · '),
        },
        survey.mode === 'anonymous'
            ? {
                  icon: Lock,
                  text: `Anónima · ${groupsFactText(minGroup).toLowerCase()}`,
              }
            : {
                  icon: User,
                  text: 'Identificada: cada respuesta lleva su nombre',
              },
        {
            icon: CalendarDays,
            text: `${application.status === 'closed' ? 'Cerró' : 'Cierra'} el ${application.closesOn}`,
        },
    ];

    return (
        <PageHeader
            caption={`Resultados · ${survey.name}`}
            title={application.name}
            status={<Badge variant={state.variant}>{state.label}</Badge>}
            facts={facts}
        >
            {children}
        </PageHeader>
    );
}
