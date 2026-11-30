import { Head } from '@inertiajs/react';
import KioskThanks from '@/components/surveys/respond/kiosk-thanks';
import RespondFrame from '@/components/surveys/respond/respond-frame';
import RespondRunner from '@/components/surveys/respond/respond-runner';
import RespondStatus from '@/components/surveys/respond/respond-status';
import { useForgetPanelStorage } from '@/hooks/use-forget-panel-storage';
import { useKioskRound } from '@/hooks/use-kiosk-reset';
import { parseDefinition } from '@/lib/survey-definition';
import type { KioskProps } from '@/types/survey-respond';

export default function Kiosk(survey: KioskProps) {
    useForgetPanelStorage();
    const round = useKioskRound(survey.submitUrl);
    const parsed =
        survey.state === 'answering'
            ? parseDefinition(survey.definition, survey.mode)
            : null;

    if (parsed?.ok === true) {
        return (
            <>
                <Head title={survey.title} />
                <RespondRunner
                    key={round.key}
                    survey={survey}
                    definition={parsed.value}
                    onDiscard={round.discard}
                />
            </>
        );
    }

    return (
        <RespondFrame
            company={survey.companyName}
            mode={survey.mode}
            kiosk={survey.title}
            centered
        >
            <Head title={survey.title} />
            {survey.state === 'thanks' ? (
                <KioskThanks
                    mode={survey.mode}
                    url={survey.submitUrl}
                    seconds={survey.resetSeconds}
                />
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
