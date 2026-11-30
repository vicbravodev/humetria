import { Lock, TriangleAlert, UserRound } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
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
    kiosk = false,
}: {
    survey: RespondProps;
    questions: number;
    name: string;
    nameError: string | undefined;
    onName: (name: string) => void;
    /** On a tablet the browser offers no name: it would be the person before's. */
    kiosk?: boolean;
}) {
    const anonymous = survey.mode === 'anonymous';
    const Icon = anonymous ? Lock : UserRound;

    return (
        <section className="flex w-full flex-col gap-5">
            <div className="flex flex-col gap-2">
                <p className="text-caption caps text-primary">
                    Encuesta · {questions}{' '}
                    {questions === 1 ? 'pregunta' : 'preguntas'}
                </p>
                <h1 className="text-title-portal text-balance">
                    {survey.title}
                </h1>
            </div>
            <Notice tone="info" size="portal" icon={Icon}>
                <p className="font-medium">{survey.notice}</p>
            </Notice>
            {survey.minGroupWarning && (
                <Notice size="portal" icon={TriangleAlert}>
                    <p>{groupNoticeText(1)}</p>
                </Notice>
            )}
            {survey.askName && (
                <div className="flex flex-col gap-2">
                    <Label htmlFor="respondent-name" className="text-base">
                        Su nombre completo
                    </Label>
                    <Input
                        id="respondent-name"
                        autoComplete={kiosk ? 'off' : 'name'}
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
                <dl className="flex flex-col gap-1 card p-4 text-base">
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
