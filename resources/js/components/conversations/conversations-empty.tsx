import { Link, usePage } from '@inertiajs/react';
import { MessageCircle, SearchX } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { inboxQuery } from '@/lib/conversations';
import { index } from '@/routes/conversations';
import { index as demoRequests } from '@/routes/demo-requests';
import type { InboxFilters } from '@/types';

/** The list without conversations: none at all (they start from a demo request), or none in this tab or search, with a way out. */
export default function ConversationsEmpty({
    filters,
}: {
    filters: InboxFilters;
}) {
    const { offered } = usePage<{ offered: boolean }>().props;

    if (filters.q.trim() !== '' || filters.view !== 'all') {
        return (
            <EmptyState
                icon={SearchX}
                title="Ninguna conversación coincide"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url({
                                query: inboxQuery({ view: 'all', q: '' }),
                            })}
                        >
                            Ver todas
                        </Link>
                    </Button>
                }
            >
                Prueba con otro nombre, empresa o teléfono, o mira todas.
            </EmptyState>
        );
    }

    if (!offered) {
        return (
            <EmptyState icon={MessageCircle} title="Aún no hay conversaciones">
                WhatsApp no está activo en esta plataforma.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={MessageCircle}
            title="Aún no hay conversaciones"
            action={
                <Button asChild>
                    <Link href={demoRequests()}>Ir a solicitudes de demo</Link>
                </Button>
            }
        >
            Se empiezan desde una solicitud de demo, con «Escribir por
            WhatsApp».
        </EmptyState>
    );
}
