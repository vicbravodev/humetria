import { SlidersHorizontal } from 'lucide-react';
import NumberStepper from '@/components/humetria/number-stepper';
import SettingRow from '@/components/humetria/setting-row';
import {
    latenessFrom,
    type PolicyNumber,
    steppedNumber,
    typedNumber,
} from '@/lib/attendance/policy-numbers';
import { precisionNote } from '@/lib/attendance/policy-preview';
import type { AttendancePolicy } from '@/types';

type Field = {
    key: PolicyNumber;
    name: string;
    label: string;
    suffix: string;
    hint: (draft: AttendancePolicy) => string;
};

const FIELDS: readonly Field[] = [
    {
        key: 'retentionMonths',
        name: 'retention_months',
        label: 'Conservación',
        suffix: 'meses',
        hint: () => 'Después de la baja, de 12 a 120.',
    },
    {
        key: 'lateToleranceMinutes',
        name: 'late_tolerance_minutes',
        label: 'Tolerancia de retardo',
        suffix: 'min',
        hint: (draft) =>
            `Retardo a partir del minuto ${latenessFrom(draft.lateToleranceMinutes)}. Solo se muestra: Humetria no descuenta tiempo ni marca faltas.`,
    },
    {
        key: 'maxAccuracyM',
        name: 'max_accuracy_m',
        label: 'Precisión de la ubicación',
        suffix: 'm',
        hint: (draft) => precisionNote(draft.maxAccuracyM),
    },
];

/** The three numbers of the policy in a row, each moved with − and + or typed. */
export default function PolicyNumbers({
    draft,
    onChange,
    errors,
}: {
    draft: AttendancePolicy;
    onChange: (patch: Partial<AttendancePolicy>) => void;
    errors: Partial<Record<string, string>>;
}) {
    return (
        <SettingRow
            icon={SlidersHorizontal}
            title="Plazos y márgenes"
            description="El mínimo del registro es mientras dure la relación de trabajo y 12 meses más; puedes ampliarlo. Hoy Humetría no borra nada: ese plazo se dice a cada persona al aceptar el registro."
        >
            <div className="grid gap-4 xl:grid-cols-3">
                {FIELDS.map((field) => (
                    <NumberStepper
                        key={field.key}
                        id={`policy-${field.name}`}
                        name={field.name}
                        label={field.label}
                        suffix={field.suffix}
                        hint={field.hint(draft)}
                        value={String(draft[field.key])}
                        error={errors[field.name]}
                        onChange={(value) =>
                            onChange({ [field.key]: typedNumber(value) })
                        }
                        onStep={(direction) =>
                            onChange({
                                [field.key]: steppedNumber(
                                    field.key,
                                    draft[field.key],
                                    direction,
                                ),
                            })
                        }
                    />
                ))}
            </div>
        </SettingRow>
    );
}
