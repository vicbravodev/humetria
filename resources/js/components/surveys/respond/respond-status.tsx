import {
    Ban,
    CircleCheck,
    CirclePause,
    Hourglass,
    type LucideIcon,
} from 'lucide-react';
import StatusMessage from '@/components/humetria/status-message';
import LinkUnavailable from '@/components/link-unavailable';
import type { UnavailableReason } from '@/types/survey-respond';

type Message = {
    icon: LucideIcon;
    caption: string;
    title: string;
    body: string;
};

function messageOf(
    reason: Exclude<UnavailableReason, 'invalid' | 'cancelled'>,
    days: { opensOn: string; closesOn: string },
): Message {
    switch (reason) {
        case 'not_open':
            return {
                icon: Hourglass,
                caption: 'Aún no abre',
                title: `Esta encuesta abre el ${days.opensOn}`,
                body: 'Vuelva a abrir este mismo enlace a partir de ese día. Las preguntas lo estarán esperando.',
            };
        case 'closed':
            return {
                icon: Ban,
                caption: 'Encuesta cerrada',
                title: 'Esta encuesta ya cerró',
                body: `Cerró el ${days.closesOn} y ya no recibe respuestas. Si cree que es un error, pregunte a Recursos Humanos.`,
            };
        case 'answered':
            return {
                icon: CircleCheck,
                caption: 'Ya contestó',
                title: 'Ya contestó esta encuesta',
                body: 'Cada enlace sirve una sola vez y sus respuestas ya están guardadas. No hace falta hacer nada más.',
            };
        case 'suspended':
            return {
                icon: CirclePause,
                caption: 'No disponible',
                title: 'La encuesta no está disponible por ahora',
                body: 'Intente más tarde o comuníquese con el área de Recursos Humanos de su empresa.',
            };
    }
}

/** Why the link takes no answers now (boards ContestarCerrada, ContestarAunNoAbre, ContestarYaContesto), with what to do. */
export default function RespondStatus({
    reason,
    opensOn,
    closesOn,
}: {
    reason: UnavailableReason;
    opensOn: string;
    closesOn: string;
}) {
    if (reason === 'invalid' || reason === 'cancelled') {
        return (
            <LinkUnavailable>
                Revise que lo haya abierto completo. Si su empresa le envió uno
                nuevo, use el más reciente.
            </LinkUnavailable>
        );
    }
    const message = messageOf(reason, { opensOn, closesOn });

    return (
        <StatusMessage
            icon={message.icon}
            caption={message.caption}
            title={message.title}
        >
            {message.body}
        </StatusMessage>
    );
}
