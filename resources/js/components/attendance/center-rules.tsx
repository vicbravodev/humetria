import { Link } from '@inertiajs/react';
import CenterRuleRow from '@/components/attendance/center-rule-row';
import CenterRulesReasonDialog from '@/components/attendance/center-rules-reason-dialog';
import { useCenterRuleRows } from '@/hooks/use-center-rule-rows';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { show as policy } from '@/routes/tenant/attendance/policy';
import type { CenterMarkMode, CenterRules as Rules, TimeRules } from '@/types';

/**
 * The rules a center may keep of its own (criterio 4.1): its lateness tolerance, out of zone, the QR on the start and end and
 * on the breaks, and its overtime (authorization and internal cap). Tightening one saves at once; loosening one asks why
 * first. In the field only the tolerance and the overtime show. Locked without the owner's permission, and the QR of a center
 * without zones.
 */
export default function CenterRules({
    centerId,
    rules,
    timeRules,
    mode,
    zones,
    canManage,
}: {
    centerId: string;
    rules: Rules;
    timeRules: TimeRules;
    mode: CenterMarkMode;
    zones: number;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const { rows, errors, loosening, close } = useCenterRuleRows({
        centerId,
        rules,
        timeRules,
        mode,
        zones,
    });

    return (
        <div className="flex flex-col gap-4 border-t pt-6">
            <div className="flex flex-col gap-0.5">
                <h3 className="text-sm font-medium">Reglas de este centro</h3>
                <p className="text-sm text-pretty text-muted-foreground">
                    {rules.allowed ? (
                        `Cada regla se hereda de la política de la empresa o es propia de este centro. Aflojar una pide un motivo y queda en la bitácora.${mode === 'field' ? ' En campo solo aplican la tolerancia y las horas extra.' : ''}`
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
                {rows.map((row, index) => (
                    <CenterRuleRow
                        key={row.id}
                        id={row.id}
                        title={row.title}
                        reading={row.reading}
                        choices={row.choices}
                        choice={row.choice}
                        onChoose={row.onChoose}
                        canManage={canManage}
                        error={
                            errors[row.name] ??
                            (index === 0 ? errors['rules'] : undefined)
                        }
                    />
                ))}
            </div>
            <CenterRulesReasonDialog
                centerId={centerId}
                change={loosening}
                onOpenChange={(open) => !open && close()}
            />
        </div>
    );
}
