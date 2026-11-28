import type { FormEvent } from 'react';
import Combobox from '@/components/humetria/combobox';
import CareersApplyContact from '@/components/recruitment/careers-apply-contact';
import CareersApplyConsents from '@/components/recruitment/careers-apply-consents';
import CareersApplyQuestion from '@/components/recruitment/careers-apply-question';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { CareersApplyForm as Form } from '@/types';

/**
 * «Postularme a esta vacante»: name, email, mobile, CV, the vacancy's questions, where the person saw it and the consents.
 * Never age, sex, marital status nor a photo. The fields carry the names Tarea 13's ApplyRequest reads.
 */
export default function CareersApplyForm({
    company,
    title,
    place,
    form,
    hasNotice,
}: {
    company: string;
    title: string;
    place: string | null;
    form: Form;
    hasNotice: boolean;
}) {
    // Seam: Tarea 13 posts this form to careers.apply (signed ticket, honeypot, throttle) and shows its errors and receipt.
    const submit = (event: FormEvent<HTMLFormElement>) =>
        event.preventDefault();

    return (
        <section
            aria-labelledby="apply"
            className="scroll-mt-[84px] rounded-[14px] border bg-card p-6"
        >
            <form onSubmit={submit} className="flex flex-col gap-5">
                <div className="flex flex-col gap-1">
                    <h2 id="apply" className="text-2xl font-semibold">
                        Postularme a esta vacante
                    </h2>
                    <p className="text-muted-foreground">
                        {[title, place]
                            .filter((part) => part !== null)
                            .join(' · ')}
                        . Le toma unos 5 minutos. No le pedimos edad, sexo,
                        estado civil ni foto.
                    </p>
                </div>
                <CareersApplyContact />
                {form.questions.map((question) => (
                    <CareersApplyQuestion
                        key={question.id}
                        question={question}
                    />
                ))}
                {form.sources.length > 0 && (
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="source_id">
                            ¿Dónde vio la vacante?
                        </Label>
                        <Combobox
                            id="source_id"
                            name="source_id"
                            source={{ options: form.sources }}
                            placeholder="Elija una opción"
                        />
                    </div>
                )}
                <CareersApplyConsents
                    company={company}
                    form={form}
                    hasNotice={hasNotice}
                />
                <Button
                    type="submit"
                    className="h-14 w-full text-lg font-semibold"
                >
                    Enviar mi postulación
                </Button>
            </form>
        </section>
    );
}
