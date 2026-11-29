import TemplateCard from '@/components/surveys/list/template-card';
import type { SurveyTemplate } from '@/types';

/** «Empieza con una plantilla»: the templates of Humetria, each one a copy of the company's own once used. */
export default function SurveyTemplates({
    templates,
    canManage,
}: {
    templates: SurveyTemplate[];
    canManage: boolean;
}) {
    return (
        <section
            id="plantillas"
            className="flex scroll-mt-24 flex-col gap-4"
            aria-labelledby="plantillas-title"
        >
            <div className="flex flex-col gap-1">
                <h2 id="plantillas-title" className="text-lg font-semibold">
                    Empieza con una plantilla
                </h2>
                <p className="text-muted-foreground">
                    Cada plantilla trae sus preguntas listas. Al usarla se crea
                    una encuesta tuya: cambias lo que quieras.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {templates.map((template) => (
                    <TemplateCard
                        key={template.key}
                        template={template}
                        canManage={canManage}
                    />
                ))}
            </div>
        </section>
    );
}
