import ConfirmDialog from '@/components/humetria/confirm-dialog';
import Notice from '@/components/humetria/notice';
import PlanLimitNotice from '@/components/humetria/plan-limit-notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { planUsage } from '@/lib/limits';
import { store } from '@/routes/tenant/recruitment/hires';
import type { ProfileHire } from '@/types';

const PEOPLE = { singular: 'persona', plural: 'personas' };

/**
 * «Contratar» once the candidate accepted their offer (estado-plan-sin-lugares): the position, the center, the first day
 * and the pay; the seats of the plan, and, with none left, why it cannot hire yet. It asks before hiring.
 */
export default function CandidateProfileHire({
    applicationId,
    name,
    hire,
}: {
    applicationId: string | null;
    name: string;
    /** Null until the candidate accepts, or for whoever does not make offers. */
    hire: ProfileHire | null;
}) {
    const tenant = useTenantSlug();

    if (hire === null || applicationId === null) {
        return null;
    }

    const full = hire.limit !== null && planUsage(hire.limit, PEOPLE).full;

    return (
        <div
            data-slot="candidate-profile-hire"
            className="flex flex-col gap-4 border-t pt-4"
        >
            <dl className="m-0 grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-x-6 gap-y-4">
                {hire.facts.map((fact) => (
                    <div key={fact.label}>
                        <dt className="text-sm text-muted-foreground">
                            {fact.label}
                        </dt>
                        <dd className="mt-0.5 font-medium tabular-nums">
                            {fact.value}
                        </dd>
                    </div>
                ))}
            </dl>
            <PlanLimitNotice limit={hire.limit} what="personas" noun={PEOPLE} />
            {full && (
                <Notice>
                    <strong>
                        Tu plan no tiene lugares; amplíalo para contratar.
                    </strong>{' '}
                    La oferta aceptada queda guardada: cuando haya lugar,
                    contratas desde aquí con un clic.
                </Notice>
            )}
            <div className="flex justify-end">
                <ConfirmDialog
                    trigger={<Button disabled={full}>Contratar</Button>}
                    title={`¿Contratar a ${name}?`}
                    description="Al contratar se da de alta como empleado, se abre su expediente de ingreso y recibe su invitación al portal."
                    confirmLabel="Contratar"
                    destructive={false}
                    preserveScroll
                    form={store.form({ tenant, application: applicationId })}
                />
            </div>
        </div>
    );
}
