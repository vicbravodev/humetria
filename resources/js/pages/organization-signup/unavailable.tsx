import { Head } from '@inertiajs/react';
import { Clock, UserPlus } from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import LinkUnavailable from '@/components/link-unavailable';
import PersonFrame from '@/components/person-frame';

/** A signup link that takes no requests: paused for now, closed or expired, or one that never was (nor its company). */
export default function SignupUnavailable({
    reason,
    company,
}: {
    reason: 'paused' | 'closed' | 'unknown';
    company: string | null;
}) {
    return (
        <PersonFrame
            company={company ?? 'Alta de personal'}
            area={
                company === null
                    ? undefined
                    : { icon: UserPlus, label: 'Alta de personal' }
            }
            centered
        >
            <Head
                title={
                    reason === 'paused'
                        ? 'Enlace en pausa'
                        : 'Enlace no disponible'
                }
            />
            {company === null || reason === 'unknown' ? (
                <LinkUnavailable>
                    Pida a Recursos Humanos el enlace o el cartel vigente.
                </LinkUnavailable>
            ) : reason === 'paused' ? (
                <StatusMessage
                    icon={Clock}
                    caption="Enlace en pausa"
                    title="Este enlace está pausado por ahora"
                >
                    Recursos Humanos de {company} pausó las solicitudes. Vuelva
                    a intentarlo más tarde con el mismo enlace o pregunte a
                    Recursos Humanos.
                </StatusMessage>
            ) : (
                <StatusMessage
                    icon={Clock}
                    caption="Enlace cerrado"
                    title="Este enlace ya no recibe solicitudes"
                >
                    Ya venció o Recursos Humanos lo cerró. Pida a Recursos
                    Humanos de {company} que lo renueve o que le dé otro.
                </StatusMessage>
            )}
        </PersonFrame>
    );
}
