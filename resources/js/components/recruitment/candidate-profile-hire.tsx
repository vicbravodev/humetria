import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import Notice from '@/components/humetria/notice';
import PlanLimitNotice from '@/components/humetria/plan-limit-notice';
import CandidateProfileHireDialog from '@/components/recruitment/candidate-profile-hire-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hireBlocked, hireDescription } from '@/lib/recruitment/hire';
import { store } from '@/routes/tenant/recruitment/hires';
import type { ProfileHire } from '@/types';

const PEOPLE = { singular: 'persona', plural: 'personas' };

/**
 * «Contratar» once the candidate accepted their offer (estado-plan-sin-lugares): the position, the center, the first day
 * and the pay; the seats of the plan, and, with none left, why it cannot hire yet. Someone who already works here is
 * moved instead, which takes no seat. It asks before hiring; a hire, with the area and the person's sex.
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
    const [asking, setAsking] = useState(false);

    if (hire === null || applicationId === null) {
        return null;
    }

    const full = hireBlocked(hire);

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
                {hire.internal ? (
                    <ConfirmDialog
                        trigger={<Button>Contratar</Button>}
                        title={`¿Contratar a ${name}?`}
                        description={hireDescription(true)}
                        confirmLabel="Contratar"
                        destructive={false}
                        preserveScroll
                        form={store.form({
                            tenant,
                            application: applicationId,
                        })}
                    />
                ) : (
                    <>
                        <Button disabled={full} onClick={() => setAsking(true)}>
                            Contratar
                        </Button>
                        <CandidateProfileHireDialog
                            open={asking}
                            onOpenChange={setAsking}
                            tenant={tenant}
                            applicationId={applicationId}
                            name={name}
                            hire={hire}
                        />
                    </>
                )}
            </div>
        </div>
    );
}
