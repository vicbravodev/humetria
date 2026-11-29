import { Head } from '@inertiajs/react';
import { ClipboardCheck, Hourglass, Users } from 'lucide-react';
import HighlightsCard from '@/components/engagement/results/highlights-card';
import ManagerItems from '@/components/engagement/results/manager-items';
import SummaryThemes from '@/components/engagement/results/summary-themes';
import StateMessage from '@/components/worker-access/state-message';
import WorkerFrame from '@/components/worker-frame';
import { home } from '@/routes/worker';
import type { ManagerFeedback } from '@/types';

/**
 * What the manager's group said about them, in usted: each question against the company, the best and the worst, and the
 * summary of the comments. Group figures only: never an answer or a comment, and not how many people there are.
 */
export default function PortalFeedback({
    slug,
    company,
    survey,
    feedback,
}: {
    slug: string;
    company: string;
    survey: { name: string } | null;
    /** With the minimum per group the survey froze. */
    feedback: (ManagerFeedback & { minGroup: number }) | null;
}) {
    const empty = survey === null || feedback === null;

    return (
        <WorkerFrame company={company} centered={empty} back={home.url(slug)}>
            <Head title="Retroalimentación de su equipo" />
            {empty ? (
                // The same screen whether the survey is still open, the group was too small or the person has no team: it never says which.
                <StateMessage
                    icon={Hourglass}
                    title="Todavía no hay resultados para mostrar"
                >
                    Cuando haya resultados de su equipo los verá aquí, en este
                    mismo enlace.
                </StateMessage>
            ) : (
                <>
                    <div className="flex flex-col gap-2">
                        <p className="font-medium text-primary">
                            {survey.name}
                        </p>
                        <h1 className="text-title-portal">
                            Lo que dijo su equipo
                        </h1>
                        <ul className="flex flex-col gap-1.5 text-muted-foreground">
                            <li className="flex items-start gap-2">
                                <ClipboardCheck
                                    aria-hidden
                                    className="mt-0.5 size-5 shrink-0"
                                />
                                Solo se muestran resultados de grupo
                            </li>
                            <li className="flex items-start gap-2">
                                <Users
                                    aria-hidden
                                    className="mt-0.5 size-5 shrink-0"
                                />
                                {feedback.line
                                    ? 'Resultado de su equipo completo'
                                    : 'Resultado de quienes le reportan directamente'}
                            </li>
                        </ul>
                    </div>
                    <ManagerItems portal items={feedback.items} />
                    <HighlightsCard
                        portal
                        strengths={feedback.strengths}
                        opportunities={feedback.opportunities}
                        minGroup={feedback.minGroup}
                    />
                    {feedback.summary !== null && (
                        <SummaryThemes portal summary={feedback.summary} />
                    )}
                </>
            )}
        </WorkerFrame>
    );
}
