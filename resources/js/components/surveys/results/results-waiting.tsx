import { Clock } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';

/** An application without results yet: an anonymous one until it closes, an identified one until it launches. */
export default function ResultsWaiting({
    anonymous,
    closesOn,
}: {
    anonymous: boolean;
    closesOn: string;
}) {
    return anonymous ? (
        <EmptyState icon={Clock} title="Los resultados se abren al cerrar">
            En una encuesta anónima nadie ve resultados mientras la aplicación
            sigue abierta: así nadie puede deducir quién contestó por el momento
            en que llegó su respuesta. Esta cierra el {closesOn}.
        </EmptyState>
    ) : (
        <EmptyState icon={Clock} title="Todavía no hay resultados">
            Las respuestas de una encuesta identificada se leen en cuanto la
            aplicación se lanza.
        </EmptyState>
    );
}
