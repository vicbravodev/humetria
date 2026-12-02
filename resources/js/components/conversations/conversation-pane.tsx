import { Link } from '@inertiajs/react';
import { MessagesSquare } from 'lucide-react';
import ConversationThread from '@/components/conversations/conversation-thread';
import StartOfferCard from '@/components/conversations/start-offer-card';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/conversations';
import type {
    MessageRow,
    OpenConversation,
    Paginated,
    StartOffer,
} from '@/types';

/** Beside the list: the conversation open, the start from a demo request, or what to do to see one. */
export default function ConversationPane({
    conversation,
    messages,
    start,
    empty,
    className,
}: {
    conversation: OpenConversation | null;
    messages: Paginated<MessageRow> | null;
    start: StartOffer | null;
    /** No conversation at all: the list already says how one starts. */
    empty: boolean;
    className?: string | undefined;
}) {
    if (conversation !== null && messages !== null) {
        return (
            // Keyed by conversation: another one starts with its own draft.
            <ConversationThread
                key={conversation.id}
                conversation={conversation}
                messages={messages}
                className={className}
            />
        );
    }

    if (start !== null) {
        return <StartOfferCard start={start} className={className} />;
    }

    return empty ? null : (
        <div className={className}>
            <EmptyState
                icon={MessagesSquare}
                title="Elige una conversación"
                action={
                    <Button asChild variant="outline">
                        <Link
                            href={index.url({ query: { view: 'unanswered' } })}
                        >
                            Ver las que esperan respuesta
                        </Link>
                    </Button>
                }
            >
                Ábrela de la lista para leerla y contestar.
            </EmptyState>
        </div>
    );
}
