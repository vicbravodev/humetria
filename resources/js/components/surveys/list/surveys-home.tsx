import { ClipboardList, Lock } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import NewSurveyDialog from '@/components/surveys/list/new-survey-dialog';
import OpenNow from '@/components/surveys/list/open-now';
import SurveyList from '@/components/surveys/list/survey-list';
import SurveyTemplates from '@/components/surveys/list/survey-templates';
import { Button } from '@/components/ui/button';
import { anonymousMinimumFact } from '@/lib/surveys/list-text';
import type {
    OpenNowCard,
    Paginated,
    SurveyRow,
    SurveyTab,
    SurveyTemplate,
} from '@/types';

const STEPS = [
    {
        title: 'Arma las preguntas',
        body: 'Secciones, tipos de pregunta, bloques de texto y una regla para mostrar u ocultar secciones.',
    },
    {
        title: 'Aplícala las veces que quieras',
        body: 'Cada aplicación tiene sus fechas, su entrada (enlace abierto o plantilla) y sus campos.',
    },
    {
        title: 'Lee y compara',
        body: 'Resultados por pregunta y la comparación entre aplicaciones, por curso o instructor.',
    },
];

/** The home of Encuestas: the surveys the person sees, or how to start when there are none yet. */
export default function SurveysHome(props: {
    surveys: Paginated<SurveyRow>;
    filters: { q: string; tab: SurveyTab };
    tabs: Record<SurveyTab, number>;
    templates: SurveyTemplate[];
    minGroup: number;
    openNow: OpenNowCard[];
    canManage: boolean;
}) {
    const [creating, setCreating] = useState(false);
    const [templatesShown, setTemplatesShown] = useState(false);
    const empty = props.tabs.all === 0;
    const newButton = props.canManage ? (
        <Button onClick={() => setCreating(true)}>Nueva encuesta</Button>
    ) : undefined;
    const facts = [
        ...(empty
            ? []
            : [
                  {
                      icon: ClipboardList,
                      text:
                          props.tabs.all === 1
                              ? '1 encuesta'
                              : `${props.tabs.all} encuestas`,
                  },
              ]),
        { icon: Lock, text: anonymousMinimumFact(props.minGroup) },
    ];

    return (
        <>
            <PageHeader title="Encuestas" facts={facts}>
                {props.canManage && !empty && (
                    <Button
                        variant="outline"
                        onClick={() => setTemplatesShown(true)}
                        aria-expanded={templatesShown}
                    >
                        Usar una plantilla
                    </Button>
                )}
                {newButton}
            </PageHeader>
            {empty && (
                <EmptyState
                    icon={ClipboardList}
                    title="Aún no hay encuestas"
                    steps={STEPS}
                    action={newButton}
                >
                    Arma una encuesta desde cero o parte de una plantilla de
                    Humetria: se crea una copia tuya que puedes editar antes de
                    lanzarla.
                </EmptyState>
            )}
            {(empty || templatesShown) && (
                <SurveyTemplates
                    templates={props.templates}
                    canManage={props.canManage}
                />
            )}
            <OpenNow cards={props.openNow} />
            {!empty && (
                <SurveyList
                    surveys={props.surveys}
                    filters={props.filters}
                    tabs={props.tabs}
                />
            )}
            <NewSurveyDialog open={creating} onOpenChange={setCreating} />
        </>
    );
}
