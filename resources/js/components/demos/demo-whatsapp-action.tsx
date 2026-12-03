import { Link, usePage } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { index as conversations } from '@/routes/conversations';
import type { ConversationBadge, DemoRequestRow } from '@/types';

/**
 * The request's WhatsApp: «Abrir conversación», with what waits unread, once there is one; «Escribir por WhatsApp» before,
 * which shows the template it sends and asks to confirm it; disabled, with its reason, while nothing can go out.
 */
export default function DemoWhatsAppAction({
    request,
}: {
    request: DemoRequestRow;
}) {
    const { chats } = usePage<{
        chats: Record<string, ConversationBadge>;
    }>().props;
    const chat = chats[request.id];

    if (chat === undefined) {
        return null;
    }

    if (chat.id !== null) {
        return (
            <Button asChild variant="outline">
                <Link href={conversations.url({ query: { c: chat.id } })}>
                    <MessageCircle aria-hidden />
                    Abrir conversación
                    {chat.unread > 0 && (
                        <Badge variant="count" className="ml-auto">
                            {chat.unread}
                            <span className="sr-only"> sin leer</span>
                        </Badge>
                    )}
                </Link>
            </Button>
        );
    }

    return chat.refusal === null ? (
        <Button asChild variant="outline">
            <Link href={conversations.url({ query: { request: request.id } })}>
                <MessageCircle aria-hidden />
                Escribir por WhatsApp
            </Link>
        </Button>
    ) : (
        <div className="flex flex-col gap-1">
            <Button variant="outline" disabled>
                <MessageCircle aria-hidden />
                Escribir por WhatsApp
            </Button>
            <p className="text-sm text-muted-foreground">{chat.refusal}</p>
        </div>
    );
}
