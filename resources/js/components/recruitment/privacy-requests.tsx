import { Inbox } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import PrivacyRequestsTable from '@/components/recruitment/privacy-requests-table';
import type { DataRequestRow } from '@/types';

/** The requests of a tab, or what makes them appear when there are none. */
export default function PrivacyRequests({
    requests,
    answered,
    searching,
    today,
    onAnswer,
    onDeliver,
}: {
    requests: DataRequestRow[];
    answered: boolean;
    searching: boolean;
    today: string;
    onAnswer: (request: DataRequestRow) => void;
    onDeliver: (request: DataRequestRow) => void;
}) {
    if (requests.length === 0) {
        const title = searching
            ? 'Ninguna solicitud coincide'
            : answered
              ? 'Aún no atiendes solicitudes'
              : 'Sin solicitudes por atender';

        return (
            <EmptyState
                icon={Inbox}
                title={title}
                {...(searching ? { action: <ClearFiltersAction /> } : {})}
            >
                Un candidato pide sus datos desde el enlace de su postulación.
                Te avisamos por correo y aquí corre su plazo.
            </EmptyState>
        );
    }

    return (
        <>
            {!answered && (
                <p className="text-sm text-muted-foreground">
                    Primero la que vence antes.
                </p>
            )}
            <PrivacyRequestsTable
                requests={requests}
                answered={answered}
                today={today}
                onAnswer={onAnswer}
                onDeliver={onDeliver}
            />
        </>
    );
}
