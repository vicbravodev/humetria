import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { SurveyRespondent } from '@/types';

/** Every answer of one person, question by question, in the order of the survey; an unanswered one says so. */
export default function RespondentSheet({
    respondent,
    onClose,
}: {
    respondent: SurveyRespondent | null;
    onClose: () => void;
}) {
    return (
        <Sheet
            open={respondent !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <SheetContent className="w-full gap-4 overflow-y-auto px-5 pt-6 pb-8 sm:max-w-lg">
                <SheetHeader className="gap-1 p-0 pr-12">
                    <SheetTitle className="text-[22px] leading-[30px]">
                        {respondent?.name}
                    </SheetTitle>
                    <SheetDescription>
                        {[
                            respondent?.where,
                            respondent === null
                                ? null
                                : `contestó el ${respondent.submittedOn}`,
                        ]
                            .filter(
                                (part) => part !== null && part !== undefined,
                            )
                            .join(' · ')}
                    </SheetDescription>
                </SheetHeader>
                <dl className="flex flex-col divide-y">
                    {respondent?.answers.map((answer) => (
                        <div
                            key={answer.key}
                            className="flex flex-col gap-1 py-3"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {answer.title}
                            </dt>
                            <dd
                                className={
                                    answer.value === null
                                        ? 'text-muted-foreground'
                                        : 'font-medium text-pretty'
                                }
                            >
                                {answer.value ?? 'Sin contestar'}
                            </dd>
                        </div>
                    ))}
                </dl>
            </SheetContent>
        </Sheet>
    );
}
