import { Gauge } from 'lucide-react';
import CreateSurveyButton from '@/components/engagement/create-survey-button';
import EmptyState from '@/components/humetria/empty-state';

const STEPS = [
    {
        title: 'Revisa las preguntas',
        body: 'Son las mismas para todos y se contestan en unos 10 minutos.',
    },
    {
        title: 'Elige a quién invitar',
        body: 'Las personas de tu empresa con correo reciben su enlace, de un solo uso.',
    },
    {
        title: 'Lanza y sigue el avance',
        body: 'Ves cuántas personas contestaron, nunca qué ni quién.',
    },
];

/** No climate survey yet: the three steps to the first one and, for who manages climate, the button to start it. */
export default function ClimateFirstTime({
    canManage,
}: {
    canManage: boolean;
}) {
    return (
        <EmptyState
            icon={Gauge}
            title="Todavía no hay una encuesta de clima"
            steps={STEPS}
            {...(canManage
                ? {
                      action: (
                          <CreateSurveyButton label="Preparar la primera encuesta" />
                      ),
                  }
                : {})}
        >
            Nadie recibe nada hasta que la lances.
        </EmptyState>
    );
}
