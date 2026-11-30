import { Head } from '@inertiajs/react';
import LinkContinue from '@/components/worker-access/link-continue';
import LinkProblem from '@/components/worker-access/link-problem';

/** A one-time link opened: «Continuar» while it works; one screen for every link that does not. */
export default function AccessLink({
    company,
    opens,
    firstUse,
    firstStep,
    homeUrl,
}: {
    company: string;
    /** Whether the link still works; «Continuar» posts to this page's own address, so the token is in no prop. */
    opens: boolean;
    /** Whether it is the link RH issued: the person's first use, so «Continuar» is preceded by the three steps. */
    firstUse: boolean;
    /** The last of those steps: their first entry, or their documents for someone who is joining. */
    firstStep: 'attendance' | 'onboarding';
    homeUrl: string;
}) {
    return (
        <>
            <Head title="Entrar a mi portal" />
            {opens ? (
                <LinkContinue
                    company={company}
                    firstUse={firstUse}
                    firstStep={firstStep}
                />
            ) : (
                <LinkProblem company={company} homeUrl={homeUrl} />
            )}
        </>
    );
}
