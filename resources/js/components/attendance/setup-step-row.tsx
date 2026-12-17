import { Link } from '@inertiajs/react';
import StepNumber from '@/components/humetria/step-number';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { setupHref, setupReview, stepBadge } from '@/lib/attendance/setup';
import type { SetupStep } from '@/lib/attendance/setup';

/**
 * One of the five things the registro needs: its number (a check once done, never while half done; in the tone of urgency
 * while a step with a date waits behind another), what is left in a sentence, the date it is asked for, its chip and the
 * button to the page where it is done. Only the step to do now is filled; a done one stays open, outlined, to look it over.
 */
export default function SetupStepRow({
    step,
    number,
    current,
}: {
    step: SetupStep;
    number: number;
    /** The first step still open: the one to do now. */
    current: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const badge = stepBadge(step);
    const link =
        step.action === null
            ? setupReview(tenantSlug, step.key)
            : {
                  label: step.action,
                  href: setupHref(tenantSlug, step.target),
              };

    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-3 px-6 py-4 md:flex-nowrap">
            <StepNumber
                number={number}
                tone={
                    step.complete
                        ? 'done'
                        : current
                          ? 'current'
                          : step.due === null
                            ? 'pending'
                            : 'risk'
                }
            />
            <div className="flex min-w-0 flex-1 basis-60 flex-col gap-0.5">
                <h3 className="font-medium">{step.title}</h3>
                <p className="text-sm text-pretty text-muted-foreground">
                    {step.text}
                </p>
                {step.due !== null && (
                    <p className="text-caption font-semibold text-warning-foreground">
                        {step.due}
                    </p>
                )}
            </div>
            <div className="flex min-w-0 flex-wrap items-center gap-3 max-md:w-full max-md:ps-14 md:max-w-sm md:justify-end">
                <Badge variant={badge.variant}>{badge.label}</Badge>
                <Button
                    asChild
                    size="sm"
                    variant={current ? 'default' : 'outline'}
                    className="h-auto min-h-9 max-w-full py-1.5 whitespace-normal"
                >
                    <Link href={link.href}>{link.label}</Link>
                </Button>
            </div>
        </li>
    );
}
