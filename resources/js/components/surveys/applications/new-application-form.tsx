import PageHeader from '@/components/humetria/page-header';
import ApplicationFieldsCard from '@/components/surveys/applications/application-fields-card';
import EntryCard from '@/components/surveys/applications/entry-card';
import MinimumNote from '@/components/surveys/applications/minimum-note';
import NameDatesCard from '@/components/surveys/applications/name-dates-card';
import { Button } from '@/components/ui/button';
import { useNewApplication } from '@/hooks/use-new-application';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { modeLabel } from '@/lib/surveys/list-text';
import { formProblem, launchLabel } from '@/lib/surveys/new-application';
import type { ApplicationDraft } from '@/lib/surveys/new-application';
import type { ApplicationSurvey, NewApplicationField } from '@/types';

/** «Nueva aplicación»: its name and days, the values of its fields, how it reaches people; saved as a draft or launched. */
export default function NewApplicationForm(props: {
    survey: ApplicationSurvey;
    version: number;
    fields: NewApplicationField[];
    today: string;
    minGroup: number;
    minRecommend: number;
    minComments: number;
    draft: ApplicationDraft | null;
}) {
    const { survey, version } = props;
    const form = useNewApplication(useTenantSlug(), survey.id, {
        today: props.today,
        draft: props.draft,
    });
    const problem = formProblem(form.errors);

    return (
        <form
            className="flex w-full max-w-[880px] flex-col gap-6"
            aria-label={
                props.draft === null ? 'Nueva aplicación' : 'Editar borrador'
            }
            // Enter in a field never sends it: launching invites people and freezes the version, so only its button does.
            onSubmit={(event) => event.preventDefault()}
        >
            <PageHeader
                caption={`${survey.name} · Versión ${version} · ${modeLabel(survey.mode)}`}
                title={
                    props.draft === null
                        ? 'Nueva aplicación'
                        : 'Editar borrador'
                }
                description={`Una aplicación es una vez que se aplica la encuesta: su nombre, sus fechas, cómo llega y sus campos. Usa las preguntas de la versión ${version}; para cambiarlas, crea una versión nueva desde la encuesta.`}
            />
            <NameDatesCard form={form} today={props.today} />
            <ApplicationFieldsCard
                surveyId={survey.id}
                fields={props.fields}
                form={form}
            />
            <EntryCard form={form} />
            {survey.mode === 'anonymous' && (
                <MinimumNote
                    minGroup={props.minGroup}
                    minRecommend={props.minRecommend}
                    minComments={props.minComments}
                />
            )}
            {problem !== undefined && (
                <p role="alert" className="text-sm text-destructive">
                    {problem}
                </p>
            )}
            <div className="flex flex-col-reverse gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    onClick={form.saveDraft}
                >
                    Guardar borrador
                </Button>
                <Button
                    type="button"
                    disabled={form.processing}
                    onClick={form.launch}
                >
                    {launchLabel(form.state.entry, form.invites)}
                </Button>
            </div>
        </form>
    );
}
