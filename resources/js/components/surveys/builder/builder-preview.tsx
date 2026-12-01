import PillChoice from '@/components/humetria/pill-choice';
import PreviewPhone from '@/components/surveys/builder/preview-phone';
import { useSurveyPreview } from '@/hooks/use-survey-preview';
import type { SurveyDefinition } from '@/lib/survey-definition';

/**
 * «Vista previa en celular»: the survey as the person sees it, one section per screen, only the sections its rules show
 * for the answers given here. It follows every change. Beside the editor (`lg`) it stays in sight as the page scrolls:
 * the card never grows past the window, the phone gives up height first.
 */
export default function BuilderPreview({
    definition,
    identified,
}: {
    definition: SurveyDefinition;
    identified: boolean;
}) {
    const preview = useSurveyPreview(definition);

    return (
        <section
            className="flex flex-col gap-4 card p-5 lg:max-h-[calc(100dvh-7rem)]"
            aria-labelledby="vista-previa"
        >
            <div className="flex flex-col gap-1">
                <h2 id="vista-previa" className="text-card-title">
                    Vista previa en celular
                </h2>
                <p className="text-sm text-muted-foreground">
                    Así la ve la persona, una sección por pantalla. Se actualiza
                    con cada cambio, y solo muestra las secciones que dejan ver
                    las respuestas que des aquí.
                </p>
            </div>
            {preview.visible.length > 1 && (
                <PillChoice
                    name="preview-section"
                    legend="Sección que se ve"
                    options={preview.visible.map((key) => ({
                        value: key,
                        label: `Sección ${definition.sections.findIndex((s) => s.key === key) + 1}`,
                    }))}
                    value={preview.current}
                    onChange={preview.go}
                />
            )}
            <PreviewPhone preview={preview} identified={identified} />
        </section>
    );
}
