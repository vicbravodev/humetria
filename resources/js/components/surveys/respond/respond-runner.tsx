import KioskIdleDialog from '@/components/surveys/respond/kiosk-idle-dialog';
import RespondFrame from '@/components/surveys/respond/respond-frame';
import RespondNavigation from '@/components/surveys/respond/respond-navigation';
import RespondOffline from '@/components/surveys/respond/respond-offline';
import RespondSection from '@/components/surveys/respond/respond-section';
import RespondWelcome from '@/components/surveys/respond/respond-welcome';
import { useSurveyResponse } from '@/hooks/use-survey-response';
import type { SurveyDefinition } from '@/lib/survey-definition';
import type { RespondProps } from '@/types/survey-respond';

/**
 * The survey screen by screen: the welcome, then one section per screen, sent once and whole at the end. On a tablet in modo
 * tableta, `onDiscard` clears the screen of a survey left half answered.
 */
export default function RespondRunner({
    survey,
    definition,
    onDiscard,
}: {
    survey: RespondProps;
    definition: SurveyDefinition;
    onDiscard?: () => void;
}) {
    const kiosk = onDiscard !== undefined;
    const response = useSurveyResponse(definition, survey);
    const { section } = response;
    const questions = definition.sections
        .flatMap((each) => each.questions)
        .filter((question) => question.type !== 'info').length;

    return (
        <RespondFrame
            company={survey.companyName}
            mode={survey.mode}
            kiosk={kiosk ? survey.title : undefined}
            actions={
                <>
                    {response.offline && (
                        <RespondOffline resends={survey.personal} />
                    )}
                    <RespondNavigation
                        welcome={section === undefined}
                        last={response.last}
                        sending={response.sending}
                        onBack={response.back}
                        onNext={response.next}
                    />
                    {kiosk && (
                        <p className="text-sm text-muted-foreground">
                            Al terminar, la pantalla se limpia sola para la
                            siguiente persona. No se guarda nada en esta
                            tableta.
                        </p>
                    )}
                </>
            }
        >
            {kiosk && <KioskIdleDialog onDiscard={onDiscard} />}
            {section === undefined ? (
                <RespondWelcome
                    survey={survey}
                    questions={questions}
                    name={response.name}
                    nameError={response.errorOf('respondent_name')}
                    onName={response.writeName}
                    kiosk={kiosk}
                />
            ) : (
                <RespondSection
                    // A new section is a new element: its title takes the focus as it mounts.
                    key={section.key}
                    section={section}
                    surveyTitle={survey.title}
                    response={response}
                />
            )}
        </RespondFrame>
    );
}
