import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import AssessmentFacts from '@/components/seating/assessment-facts';
import AssessmentHeader from '@/components/seating/assessment-header';
import AssessmentLead from '@/components/seating/assessment-lead';
import AssessmentExtras from '@/components/seating/assessment-extras';
import AssessmentWorkspace from '@/components/seating/assessment-workspace';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import { index as assessments } from '@/routes/tenant/seating/assessments';
import type {
    AssessmentCondition,
    AssessmentFact,
    AssessmentRecord,
    MeasureSuggestions,
    Referral,
    SeatOption,
} from '@/types';

export default function SeatingAssessment({
    workCenter,
    assessment,
    facts,
    conditions,
    lacking,
    suggestions,
    canSign,
    canEdit,
    referrals,
    canRefer,
    canResend,
    canPropose,
    measureKinds,
    minutesTitle,
    canRecordMinutes,
    exemptReason,
    actaUrl,
}: {
    workCenter: { id: string; name: string };
    assessment: AssessmentRecord;
    facts: AssessmentFact[];
    conditions: AssessmentCondition[];
    /** What else the signature will ask for besides the date and the conditions, in words. */
    lacking: string[];
    suggestions: MeasureSuggestions | null;
    canSign: boolean;
    canEdit: boolean;
    referrals: Referral[];
    canRefer: boolean;
    canResend: boolean;
    canPropose: boolean;
    measureKinds: SeatOption[];
    minutesTitle: string | null;
    canRecordMinutes: boolean;
    /** Why HR exempted the position from the seat (criterio C-03); null when it has a seat. */
    exemptReason: string | null;
    /** The acta the Comisión signed with its key; null before it signs (or when signed before there were actas). */
    actaUrl: string | null;
}) {
    const tenantSlug = useTenantSlug();
    const { errors } = usePage().props;
    const fact = (numeral: string) =>
        facts.find((item) => item.numeral === numeral)?.value ?? '';
    const person = fact('VII');
    const list = assessments([tenantSlug, workCenter.id]);
    setLayoutProps({
        breadcrumbs: seatingCrumbs(
            tenantSlug,
            workCenter,
            { title: 'Evaluaciones', href: list },
            { title: person },
        ),
    });

    return (
        <>
            <Head title={`Evaluación de ${person}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <AssessmentHeader
                    person={person}
                    position={fact('VIII')}
                    assessment={{ ...assessment, actaUrl }}
                    canResend={canResend}
                />
                <AssessmentWorkspace
                    assessment={assessment}
                    conditions={conditions}
                    lacking={lacking}
                    canEdit={canEdit}
                    canSign={canSign}
                    signError={errors['sign']}
                    before={
                        <AssessmentLead
                            assessment={assessment}
                            suggestions={suggestions}
                            exemptReason={exemptReason}
                        />
                    }
                    after={
                        <>
                            <div className="card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0">
                                <AssessmentFacts facts={facts} />
                            </div>
                            <AssessmentExtras
                                assessmentId={assessment.id}
                                referrals={referrals}
                                canRefer={canRefer}
                                canPropose={canPropose}
                                measureKinds={measureKinds}
                                suggestions={suggestions}
                                workCenterId={assessment.workCenterId}
                                minutesTitle={minutesTitle}
                                canRecordMinutes={canRecordMinutes}
                            />
                        </>
                    }
                />
            </div>
        </>
    );
}
