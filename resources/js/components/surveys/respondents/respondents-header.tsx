import { Link } from '@inertiajs/react';
import { Lock, User, Users } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';
import { applicationState, entryLabel } from '@/lib/surveys/detail-text';
import { Button } from '@/components/ui/button';

/** The top of the view by person: whose application it is and that every visit goes to the audit log. */
export default function RespondentsHeader({
    surveyName,
    application,
    answered,
    resultsUrl,
}: {
    surveyName: string;
    application: {
        name: string;
        status: ApplicationStatus;
        entry: EntryChannel;
    };
    answered: number;
    resultsUrl: string;
}) {
    const state = applicationState(application.status);

    return (
        <>
            <PageHeader
                caption={`${surveyName} · Identificada`}
                title={`${application.name} · por persona`}
                status={<Badge variant={state.variant}>{state.label}</Badge>}
                facts={[
                    {
                        icon: User,
                        text: 'Identificada: cada respuesta lleva su nombre',
                    },
                    {
                        icon: Users,
                        text: `${entryLabel(application.entry)} · ${answered} ${answered === 1 ? 'contestó' : 'contestaron'}`,
                    },
                ]}
            >
                <Button variant="outline" asChild>
                    <Link href={resultsUrl}>Ver resumen por pregunta</Link>
                </Button>
            </PageHeader>
            <div className="flex items-start gap-3 rounded-xl border bg-muted px-5 py-3.5">
                <Lock
                    aria-hidden
                    className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                />
                <p className="text-meta">
                    <strong className="font-semibold">
                        Esta encuesta es identificada.
                    </strong>{' '}
                    Cada vez que abres esta vista queda en la bitácora, sin lo
                    que contestaron. Solo la ven quien la gestiona, a quien se
                    la compartieron y quien puede ver todas.
                </p>
            </div>
        </>
    );
}
