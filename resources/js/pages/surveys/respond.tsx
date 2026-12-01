import { Head } from '@inertiajs/react';
import RespondFrame from '@/components/surveys/respond/respond-frame';
import RespondRunner from '@/components/surveys/respond/respond-runner';
import RespondStatus from '@/components/surveys/respond/respond-status';
import RespondThanks from '@/components/surveys/respond/respond-thanks';
import { useForgetKeptAnswers } from '@/hooks/use-kept-answers';
import { parseDefinition } from '@/lib/survey-definition';
import type { RespondProps } from '@/types/survey-respond';

export default function Respond(survey: RespondProps) {
    useForgetKeptAnswers(survey);
    const parsed =
        survey.state === 'answering'
            ? parseDefinition(survey.definition, survey.mode)
            : null;

    if (parsed?.ok === true) {
        return (
            <>
                <Head title={survey.title} />
                <RespondRunner survey={survey} definition={parsed.value} />
            </>
        );
    }

    return (
        <RespondFrame
            company={survey.companyName}
            mode={survey.mode}
            centered
            seal={survey.state === 'thanks' ? 'encuesta-fin' : undefined}
        >
            <Head title={survey.title} />
            {survey.state === 'thanks' ? (
                <RespondThanks mode={survey.mode} />
            ) : (
                <RespondStatus
                    reason={
                        survey.state === 'answering' ? 'invalid' : survey.state
                    }
                    opensOn={survey.opensOn}
                    closesOn={survey.closesOn}
                />
            )}
        </RespondFrame>
    );
}
