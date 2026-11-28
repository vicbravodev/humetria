import type { FormEvent } from 'react';
import InputError from '@/components/humetria/input-error';
import CareersApplyConsents from '@/components/recruitment/careers-apply-consents';
import CareersApplyContact from '@/components/recruitment/careers-apply-contact';
import CareersApplyProblem from '@/components/recruitment/careers-apply-problem';
import CareersApplyQuestion from '@/components/recruitment/careers-apply-question';
import CareersApplyReceived from '@/components/recruitment/careers-apply-received';
import CareersApplySource from '@/components/recruitment/careers-apply-source';
import { Button } from '@/components/ui/button';
import { useCareersApply } from '@/hooks/use-careers-apply';
import type { CareersApplyForm as Form } from '@/types';

/**
 * «Postularme a esta vacante»: name, email, mobile, CV, the vacancy's questions, where the person saw it and the consents.
 * Never age, sex, marital status nor a photo. It goes to careers.apply with the page's signed ticket and a field only a bot
 * fills; if sending fails, everything typed stays in the form.
 */
export default function CareersApplyForm({
    company,
    title,
    place,
    url,
    form,
    hasNotice,
}: {
    company: string;
    title: string;
    place: string | null;
    url: string;
    form: Form;
    hasNotice: boolean;
}) {
    const apply = useCareersApply(url);
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        apply.send(event.currentTarget);
    };

    if (apply.received) {
        return <CareersApplyReceived title={title} />;
    }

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
                {apply.problem !== undefined && (
                    <CareersApplyProblem
                        problem={apply.problem}
                        processing={apply.processing}
                        onRetry={apply.retry}
                    />
                )}
                <InputError message={apply.errors.ticket} />
                <input type="hidden" name="ticket" value={form.ticket} />
                {/* Only a bot fills this field: hidden from people, from the keyboard and from screen readers. */}
                <div aria-hidden className="sr-only">
                    <label htmlFor="website">No llene este campo</label>
                    <input
                        id="website"
                        type="text"
                        name="website"
                        tabIndex={-1}
                        autoComplete="off"
                    />
                </div>
                <CareersApplyContact errors={apply.errors} />
                {form.questions.map((question) => (
                    <CareersApplyQuestion
                        key={question.id}
                        question={question}
                        error={apply.errors[`answers.${question.id}`]}
                    />
                ))}
                <CareersApplySource
                    sources={form.sources}
                    error={apply.errors.source_id}
                />
                <CareersApplyConsents
                    company={company}
                    form={form}
                    hasNotice={hasNotice}
                    error={apply.errors.consent_process}
                />
                <Button
                    type="submit"
                    disabled={apply.processing}
                    className="h-14 w-full text-lg font-semibold"
                >
                    {apply.processing ? 'Enviando…' : 'Enviar mi postulación'}
                </Button>
            </form>
        </section>
    );
}
