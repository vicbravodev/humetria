import BackToList from '@/components/conversations/back-to-list';
import { Badge } from '@/components/ui/badge';
import { windowLeft } from '@/lib/conversations';
import { readablePhone } from '@/lib/phone';
import type { OpenConversation } from '@/types';

/** Who the conversation is with, the demo request it shows and its stage, and how long text may still go out. */
export default function ConversationHeader({
    conversation,
}: {
    conversation: OpenConversation;
}) {
    const minutes = conversation.window_minutes_left;

    return (
        <header className="flex flex-col gap-3 border-b px-4 py-4 md:px-6">
            <BackToList />
            <div className="flex flex-wrap items-center gap-3">
                <div className="min-w-[220px] flex-1">
                    <h2 className="text-card-title">{conversation.company}</h2>
                    <p className="text-sm text-muted-foreground">
                        {conversation.contact_name} ·{' '}
                        {readablePhone(conversation.phone)}
                        {conversation.request !== null &&
                            ` · Solicitud ${conversation.request.status.toLowerCase()}`}
                    </p>
                </div>
                {minutes === null ? (
                    <Badge variant="outline">Ventana cerrada</Badge>
                ) : (
                    <Badge variant="success">
                        Ventana abierta: {windowLeft(minutes)}
                    </Badge>
                )}
            </div>
        </header>
    );
}
