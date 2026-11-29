import { Lock, TriangleAlert, UserRound } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { groupNoticeText } from '@/lib/group-minimum';
import type { RespondProps } from '@/types/survey-respond';

/**
 * What the person reads before the first question (board Contestar, welcome): the survey, what it keeps of them, their
 * name when it keeps it, the fields of this application, and that only the questions marked «Obligatoria» must be answered.
 */
export default function RespondWelcome({
    survey,
    questions,
    name,
    nameError,
    onName,
}: {
    survey: RespondProps;
    questions: number;
    name: string;
    nameError: string | undefined;
    onName: (name: string) => void;
}) {
    const anonymous = survey.mode === 'anonymous';
    const Icon = anonymous ? Lock : UserRound;

    return (
        <section className="flex w-full flex-col gap-5">
            <div className="flex flex-col gap-2">
                <p className="text-caption font-medium tracking-[0.02em] text-primary uppercase">
                    Encuesta · {questions}{' '}
                    {questions === 1 ? 'pregunta' : 'preguntas'}
                </p>
                <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em] text-balance">
                    {survey.title}
                </h1>
            </div>
            <div className="flex items-start gap-3 rounded-xl bg-accent px-4 py-3.5 text-base leading-6 text-accent-foreground">
                <Icon
                    aria-hidden="true"
                    className="mt-0.5 size-5 shrink-0 text-primary"
                />
                <p className="font-medium">{survey.notice}</p>
            </div>
            {survey.minGroupWarning && (
                <div className="flex items-start gap-3 rounded-xl bg-warning px-4 py-3.5 text-base leading-6 text-warning-foreground">
                    <TriangleAlert
                        aria-hidden="true"
                        className="mt-0.5 size-5 shrink-0"
                    />
                    <p>{groupNoticeText(1)}</p>
                </div>
            )}
            {survey.askName && (
                <div className="flex flex-col gap-2">
                    <Label htmlFor="respondent-name" className="text-base">
                        Su nombre completo
                    </Label>
                    <Input
                        id="respondent-name"
                        autoComplete="name"
                        maxLength={120}
                        value={name}
                        aria-invalid={nameError !== undefined}
                        aria-describedby={
                            nameError === undefined
                                ? 'respondent-name-hint'
                                : 'respondent-name-hint respondent-name-error'
                        }
                        onChange={(event) => onName(event.target.value)}
                        className="h-12 text-base"
                    />
                    <p
                        id="respondent-name-hint"
                        className="text-sm text-muted-foreground"
                    >
                        Escríbalo como quiere que RH lo lea.
                    </p>
                    <InputError
                        id="respondent-name-error"
                        message={nameError}
                    />
                </div>
            )}
            {survey.fields !== null && survey.fields.length > 0 && (
                <dl className="flex flex-col gap-1 rounded-xl border bg-card p-4 text-base">
                    {survey.fields.map((field) => (
                        <div
                            key={field.label}
                            className="flex flex-wrap gap-x-2"
                        >
                            <dt className="text-muted-foreground">
                                {field.label}
                            </dt>
                            <dd className="font-medium">{field.value}</dd>
                        </div>
                    ))}
                </dl>
            )}
            <p className="text-base text-muted-foreground">
                Las preguntas sin «Obligatoria» puede dejarlas sin contestar.
                Puede contestar hasta el {survey.closesOn}.
            </p>
        </section>
    );
}
