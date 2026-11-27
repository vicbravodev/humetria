import { Form } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import RulesNumberField from '@/components/expenses/rules-number-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/expenses/settings';
import type { ExpenseSettingData } from '@/types';

/**
 * The rules of Gastos for the whole company: how many managers approve, the amount above which one more does, the
 * business days before the next one steps in, the days to prove an advance and whether an open one blocks another.
 */
export default function RulesCard({
    setting,
}: {
    setting: ExpenseSettingData;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <section aria-label="Reglas" className="card p-[22px]">
            <Form
                {...update.form(tenantSlug)}
                options={{ preserveScroll: true }}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6 md:grid-cols-2">
                            <RulesNumberField
                                name="approval_levels"
                                label="Niveles de aprobación"
                                hint="Cuántos jefes, de la línea de mando, aprueban antes de contabilidad. De 1 a 5."
                                range={[1, 5]}
                                defaultValue={setting.approvalLevels}
                                error={errors['approval_levels']}
                            />
                            <div className="grid content-start gap-2">
                                <Label htmlFor="expenses-threshold">
                                    Umbral para un nivel más (pesos)
                                </Label>
                                <Input
                                    id="expenses-threshold"
                                    name="threshold"
                                    inputMode="decimal"
                                    placeholder="Sin umbral"
                                    defaultValue={setting.threshold ?? ''}
                                    aria-describedby="expenses-threshold-hint"
                                    aria-invalid={
                                        errors['threshold'] !== undefined ||
                                        undefined
                                    }
                                />
                                <p
                                    id="expenses-threshold-hint"
                                    className="text-caption text-muted-foreground"
                                >
                                    Arriba de este monto aprueba un jefe más.
                                    Déjalo vacío si no hace falta.
                                </p>
                                <InputError message={errors['threshold']} />
                            </div>
                            <RulesNumberField
                                name="escalation_business_days"
                                label="Días hábiles para contestar"
                                hint="Si el jefe no contesta en estos días, pasa al siguiente hacia arriba. De 1 a 30."
                                range={[1, 30]}
                                defaultValue={setting.escalationBusinessDays}
                                error={errors['escalation_business_days']}
                            />
                            <RulesNumberField
                                name="proof_business_days"
                                label="Días hábiles para comprobar un anticipo"
                                hint="Desde la última fecha del gasto, o desde la entrega si fue después. De 1 a 60."
                                range={[1, 60]}
                                defaultValue={setting.proofBusinessDays}
                                error={errors['proof_business_days']}
                            />
                        </div>
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="expenses-block-open-advances"
                                name="block_open_advances"
                                value="1"
                                defaultChecked={setting.blockOpenAdvances}
                            />
                            <Label
                                htmlFor="expenses-block-open-advances"
                                className="leading-snug"
                            >
                                No dejar pedir otro anticipo mientras haya uno
                                sin comprobar
                            </Label>
                        </div>
                        <div className="flex justify-end">
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                Guardar reglas
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}
