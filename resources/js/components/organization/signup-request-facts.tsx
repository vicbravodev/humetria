import { readablePhone } from '@/lib/phone';
import type { SignupRequestRow } from '@/types';

/** «Lo que envió»: what the person wrote on the form, as they wrote it; what they left empty says so. */
export default function SignupRequestFacts({
    request,
}: {
    request: SignupRequestRow;
}) {
    const facts = [
        {
            label: 'Celular',
            value:
                request.mobile === null
                    ? 'No lo dio'
                    : readablePhone(request.mobile),
        },
        { label: 'Correo', value: request.email ?? 'No lo dio' },
        { label: 'Sexo', value: request.gender_label },
        { label: 'Puesto', value: request.job_title ?? 'No lo dio' },
    ];

    return (
        <section className="grid gap-2 rounded-lg bg-muted p-4">
            <h3 className="text-caption text-muted-foreground">Lo que envió</h3>
            <dl className="grid gap-2 text-sm">
                {facts.map((fact) => (
                    <div
                        key={fact.label}
                        className="flex justify-between gap-4"
                    >
                        <dt className="text-muted-foreground">{fact.label}</dt>
                        <dd className="ph-mask min-w-0 text-right font-medium break-words tabular-nums">
                            {fact.value}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
