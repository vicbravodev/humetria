import ConversationList from '@/components/conversations/conversation-list';
import ConversationPane from '@/components/conversations/conversation-pane';
import { cn } from '@/lib/utils';
import type {
    InboxFilters,
    InboxRow,
    InboxView,
    MessageRow,
    OpenConversation,
    Paginated,
    StartOffer,
} from '@/types';

/**
 * From 1280 px the list (384 px, so its search and its three views fit with their counts) and the conversation beside it;
 * below, beside the console's menu there is no room for both, so they are two screens: the list, or the conversation with
 * its way back.
 */
export default function ConversationsInbox({
    filters,
    counts,
    inbox,
    conversation,
    messages,
    start,
}: {
    filters: InboxFilters;
    counts: Record<InboxView, number>;
    inbox: Paginated<InboxRow>;
    conversation: OpenConversation | null;
    messages: Paginated<MessageRow> | null;
    start: StartOffer | null;
}) {
    const shown = conversation !== null || start !== null;

    return (
        <div className="grid items-start gap-6 xl:grid-cols-[384px_minmax(0,1fr)]">
            <ConversationList
                className={cn(shown && 'max-xl:hidden')}
                filters={filters}
                counts={counts}
                inbox={inbox}
                openId={conversation?.id ?? null}
            />
            <ConversationPane
                className={cn(!shown && 'max-xl:hidden')}
                conversation={conversation}
                messages={messages}
                start={start}
                empty={inbox.total === 0 && filters.q === ''}
            />
        </div>
    );
}
