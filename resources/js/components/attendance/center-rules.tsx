import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import CenterRuleRow from '@/components/attendance/center-rule-row';
import CenterRulesReasonDialog from '@/components/attendance/center-rules-reason-dialog';
import type { LooseningChange } from '@/components/attendance/center-rules-reason-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    RULE_TITLES,
    loosens,
    ruleChoices,
    rulesWith,
} from '@/lib/attendance/center-rules';
import type { RuleChoice } from '@/lib/attendance/center-rules';
import { rules as saveRules } from '@/routes/tenant/attendance/centers';
import { show as policy } from '@/routes/tenant/attendance/policy';
import type { CenterMarkMode, CenterRule, CenterRules as Rules } from '@/types';

/**
 * The three rules a center may keep of its own (criterio 4.1): out of zone, the QR on the start and end, the QR on the
 * breaks. Tightening one saves at once; loosening one asks why first. Locked in the field, without the owner's permission,
 * and the QR of a center without zones.
 */
export default function CenterRules({
    centerId,
    rules,
    mode,
    zones,
    canManage,
}: {
    centerId: string;
    rules: Rules;
    mode: CenterMarkMode;
    zones: number;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [loosening, setLoosening] = useState<LooseningChange | null>(null);
    const context = { allowed: rules.allowed, field: mode === 'field', zones };
    const choose = (rule: CenterRule, choice: RuleChoice) => {
        const sent = rulesWith(rules.items, rule.key, choice);

        if (loosens(rule, choice)) {
            const label = ruleChoices(rule).find((c) => c.value === choice);
            setLoosening({
                title: RULE_TITLES[rule.key],
                value: label?.label ?? '',
                sent,
            });

            return;
        }

        router.put(
            saveRules.url({ tenant: tenantSlug, workCenter: centerId }),
            sent,
            {
                preserveScroll: true,
                onError: (refused) => setErrors(refused),
                onSuccess: () => setErrors({}),
            },
        );
    };

    return (
        <div className="flex flex-col gap-4 border-t pt-6">
            <div className="flex flex-col gap-0.5">
                <h3 className="text-sm font-medium">Reglas de este centro</h3>
                <p className="text-sm text-pretty text-muted-foreground">
                    {rules.allowed ? (
                        'Cada regla se hereda de la política de la empresa o es propia de este centro. Aflojar una pide un motivo y queda en la bitácora.'
                    ) : (
                        <>
                            Todos los centros marcan con la{' '}
                            <Link
                                href={policy(tenantSlug)}
                                className="font-medium text-primary underline underline-offset-4"
                            >
                                política de la empresa
                            </Link>
                            . Solo el dueño deja que un centro tenga reglas
                            propias.
                        </>
                    )}
                </p>
            </div>
            <div className="divide-y">
                {rules.items.map((rule) => (
                    <CenterRuleRow
                        key={rule.key}
                        rule={rule}
                        context={context}
                        canManage={canManage}
                        error={
                            errors[rule.key] ??
                            (rule.key === 'out_of_zone'
                                ? errors['rules']
                                : undefined)
                        }
                        onChoose={choose}
                    />
                ))}
            </div>
            <CenterRulesReasonDialog
                centerId={centerId}
                change={loosening}
                onOpenChange={(open) => !open && setLoosening(null)}
            />
        </div>
    );
}
