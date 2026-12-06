import { Clock } from 'lucide-react';
import PolicySwitch from '@/components/attendance/policy-switch';
import NumberStepper from '@/components/humetria/number-stepper';
import SettingRow from '@/components/humetria/setting-row';
import { steppedCapHours, typedNumber } from '@/lib/attendance/policy-numbers';
import type { AttendancePolicy } from '@/types';

/**
 * «Horas extra» (criterios 2.3 and 2.10): whether every day with overtime waits for a decision, and the internal weekly cap,
 * off by default; off, its hours are not sent and the server saves none. The company's base: a center may keep its own.
 */
export default function PolicyOvertime({
    draft,
    onChange,
    errors,
    legalCapHours,
}: {
    draft: AttendancePolicy;
    onChange: (patch: Partial<AttendancePolicy>) => void;
    errors: Partial<Record<string, string>>;
    /** The legal weekly overtime cap of the year in course: the most the internal one may be. */
    legalCapHours: number;
}) {
    const cap = draft.internalOvertimeCapHours;

    return (
        <SettingRow
            icon={Clock}
            title="Horas extra"
            description="La base de la empresa; un centro puede tener la suya. Todo lo trabajado se registra y entra al reporte, esté autorizado o no."
        >
            <PolicySwitch
                name="overtime_requires_authorization"
                label="Las horas extra requieren autorización"
                hint="Cada día con extra queda por autorizar, también los anteriores."
                checked={draft.overtimeRequiresAuthorization}
                onChange={(overtimeRequiresAuthorization) =>
                    onChange({ overtimeRequiresAuthorization })
                }
            />
            <PolicySwitch
                name="internal_overtime_cap_on"
                label="Tope interno de horas extra"
                hint="Solo avisa. Los avisos legales y el pago doble y triple no cambian."
                checked={cap !== null}
                onChange={(on) =>
                    onChange({
                        internalOvertimeCapHours: on ? legalCapHours : null,
                    })
                }
            />
            {cap !== null && (
                <div className="max-w-xs">
                    <NumberStepper
                        id="policy-internal_overtime_cap_hours"
                        name="internal_overtime_cap_hours"
                        label="Horas a la semana"
                        suffix="h"
                        hint={`De 1 a ${legalCapHours}, el tope legal de este año.`}
                        value={String(cap)}
                        error={errors['internal_overtime_cap_hours']}
                        onChange={(value) =>
                            onChange({
                                internalOvertimeCapHours: typedNumber(value),
                            })
                        }
                        onStep={(direction) =>
                            onChange({
                                internalOvertimeCapHours: steppedCapHours(
                                    cap,
                                    direction,
                                    legalCapHours,
                                ),
                            })
                        }
                    />
                </div>
            )}
        </SettingRow>
    );
}
