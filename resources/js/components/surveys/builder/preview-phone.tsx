import { usePage } from '@inertiajs/react';
import { Lock, User } from 'lucide-react';
import { useEffect, useRef } from 'react';
import FlowProgress from '@/components/humetria/flow-progress';
import PreviewQuestion from '@/components/surveys/builder/preview-question';
import RespondNavigation from '@/components/surveys/respond/respond-navigation';
import type { useSurveyPreview } from '@/hooks/use-survey-preview';

/** The phone of the preview: the company, the privacy of the survey, the section on screen and the way through it. */
export default function PreviewPhone({
    preview,
    identified,
}: {
    preview: ReturnType<typeof useSurveyPreview>;
    identified: boolean;
}) {
    const company = usePage().props.tenant?.trade_name ?? '';
    const { section, at, visible, moves } = preview;
    const title = useRef<HTMLHeadingElement>(null);

    // Moving through the preview takes the focus to the title of the section, so a screen reader starts there; a change
    // in the editor leaves the focus where the person is working.
    useEffect(() => {
        if (moves > 0) {
            title.current?.focus();
        }
    }, [moves]);

    return (
        // What the editor has not saved is in no prop: masked in recordings.
        <div
            data-slot="preview-phone"
            className="ph-mask flex w-full max-w-[320px] flex-col gap-5 overflow-hidden rounded-device border-[6px] border-foreground bg-background p-4 shadow-raised"
        >
            <div className="flex items-center justify-between gap-2 border-b pb-3">
                <span className="text-sm font-semibold">{company}</span>
                <span className="flex items-center gap-1 text-sm font-medium text-primary">
                    {identified ? (
                        <User aria-hidden className="size-4" />
                    ) : (
                        <Lock aria-hidden className="size-4" />
                    )}
                    {identified ? 'Con su nombre' : 'Anónima'}
                </span>
            </div>
            {section === undefined ? (
                <p className="text-sm text-muted-foreground">
                    Agrega una sección y sus preguntas para verla aquí.
                </p>
            ) : (
                <>
                    <div
                        key={section.key}
                        data-slot="preview-screen"
                        className="flex flex-col gap-6"
                    >
                        <FlowProgress
                            label={`Sección ${at + 1} de ${visible.length}`}
                            left={null}
                            value={at}
                            max={visible.length}
                        />
                        <h3
                            ref={title}
                            tabIndex={-1}
                            className="text-title-portal text-balance focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            {section.title}
                        </h3>
                        {section.questions.map((question) => (
                            <PreviewQuestion
                                key={question.key}
                                question={question}
                                number={preview.numbers[question.key] ?? 0}
                                response={preview}
                            />
                        ))}
                    </div>
                    <div>
                        <RespondNavigation
                            welcome={false}
                            last={at >= visible.length - 1}
                            sending={false}
                            stops={{
                                back: at <= 0,
                                next: at >= visible.length - 1,
                            }}
                            onBack={() => preview.go(visible[at - 1])}
                            onNext={() => preview.go(visible[at + 1])}
                        />
                    </div>
                </>
            )}
        </div>
    );
}
