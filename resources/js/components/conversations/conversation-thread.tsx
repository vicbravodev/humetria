import { useForm } from '@inertiajs/react';
import ConversationComposer from '@/components/conversations/conversation-composer';
import ConversationHeader from '@/components/conversations/conversation-header';
import ConversationRefused from '@/components/conversations/conversation-refused';
import MessageList from '@/components/conversations/message-list';
import { useConversationRefresh } from '@/hooks/use-conversation-refresh';
import { cn } from '@/lib/utils';
import type {
    ConversationDraft,
    MessageRow,
    OpenConversation,
    Paginated,
} from '@/types';

/**
 * One conversation: who it is with and how long it may still be answered, its messages, and the box to write or, once
 * nothing but a template may go out, why and the template. What was written lives here, above that swap: a send the server
 * refused because the window closed meanwhile keeps its text on screen.
 */
export default function ConversationThread({
    conversation,
    messages,
    className,
}: {
    conversation: OpenConversation;
    messages: Paginated<MessageRow>;
    className?: string | undefined;
}) {
    useConversationRefresh(conversation.id, conversation.unread);
    const draft = useForm<ConversationDraft>({ body: '', file: null });

    return (
        <article
            aria-label={`Conversación con ${conversation.company}`}
            className={cn(
                // Below 1280 px it fills at least the window above the tab bar, so the newest message and the box show as it
                // opens; when its parts need more (a short or sideways phone, a kept draft) it grows and the page scrolls.
                'flex min-h-[calc(100svh-4rem-3rem-var(--tab-bar-clearance))] min-w-0 flex-col overflow-hidden card md:min-h-[calc(100svh-5rem-2px-4rem)] xl:min-h-0',
                className,
            )}
        >
            <ConversationHeader conversation={conversation} />
            <MessageList conversationId={conversation.id} messages={messages} />
            {conversation.refusal === null ? (
                <ConversationComposer
                    conversationId={conversation.id}
                    draft={draft}
                />
            ) : (
                <ConversationRefused
                    conversation={conversation}
                    draft={draft.data.body}
                />
            )}
        </article>
    );
}
