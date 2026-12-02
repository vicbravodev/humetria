import InputError from '@/components/humetria/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import type { CareersApplyForm } from '@/types';

/** «Sus datos»: who is responsible, and each consent apart (LFPDPPP): the process, required; the talent pool, WhatsApp and the AI, optional. */
export default function CareersApplyConsents({
    company,
    form,
    hasNotice,
    error,
}: {
    company: string;
    form: CareersApplyForm;
    hasNotice: boolean;
    error?: string | undefined;
}) {
    const consent = (id: string, label: string, note?: string) => (
        <label
            htmlFor={id}
            className="flex min-h-11 cursor-pointer items-start gap-3"
        >
            <Checkbox
                id={id}
                name={id}
                value="1"
                className="mt-1"
                required={id === 'consent_process'}
            />
            <span className="text-base">
                {label}{' '}
                {note !== undefined && (
                    <span className="text-muted-foreground">{note}</span>
                )}
            </span>
        </label>
    );

    return (
        <fieldset className="flex flex-col gap-3 border-t pt-4">
            <legend className="text-card-title">Sus datos</legend>
            <p className="text-base">
                {company} es responsable de sus datos.{' '}
                {hasNotice && (
                    <a
                        href="#aviso"
                        className="text-primary underline underline-offset-4"
                    >
                        Lea el aviso de privacidad
                    </a>
                )}
            </p>
            {consent(
                'consent_process',
                'Acepto que usen mis datos para este proceso de selección.',
                'Obligatorio.',
            )}
            <InputError message={error} />
            {form.talentPool !== null &&
                consent(
                    'talent_pool',
                    `Guarden mis datos ${form.talentPool} para avisarme de otras vacantes.`,
                    'Opcional.',
                )}
            {consent(
                'consent_whatsapp',
                'Quiero recibir por WhatsApp los avisos de esta postulación (novedades, entrevistas y propuestas). Puedo darme de baja respondiendo STOP.',
                'Opcional.',
            )}
            {form.ai && (
                <div className="flex flex-col gap-2 rounded-lg bg-accent px-4 py-3">
                    <p className="text-base">
                        Una inteligencia artificial de apoyo compara su CV con
                        los requisitos, sin su nombre, foto, edad, sexo ni datos
                        de contacto. Una persona decide siempre.
                    </p>
                    {consent(
                        'opposes_ai',
                        'No quiero que revisen mi CV con inteligencia artificial.',
                    )}
                </div>
            )}
        </fieldset>
    );
}
