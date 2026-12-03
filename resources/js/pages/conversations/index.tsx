import { Head } from '@inertiajs/react';
import ConversationsInbox from '@/components/conversations/conversations-inbox';
import NoticesButton from '@/components/conversations/notices-button';
import PageHeader from '@/components/humetria/page-header';
import { cn } from '@/lib/utils';
import type {
    InboxFilters,
    InboxRow,
    InboxView,
    MessageRow,
    NoticePreferences,
    OpenConversation,
    Paginated,
    StartOffer,
} from '@/types';

/**
 * Conversaciones (lienzo «Conversaciones de WhatsApp en la consola»): the WhatsApp chats of the staff with whoever asked for a
 * demo. The list at the left and the conversation open beside it; on a phone, one or the other.
 */
export default function Conversations(props: {
    filters: InboxFilters;
    counts: Record<InboxView, number>;
    inbox: Paginated<InboxRow>;
    conversation: OpenConversation | null;
    messages: Paginated<MessageRow> | null;
    start: StartOffer | null;
    /** False while WhatsApp is off in this deployment: the history stays readable, nothing tells to start one. */
    offered: boolean;
    /** «Mis avisos»: asked for when its card opens. */
    notices?: NoticePreferences;
}) {
    const { notices, ...inbox } = props;
    // On a phone the conversation open is a screen of its own: the page's title gives its room to the messages.
    const shown = props.conversation !== null || props.start !== null;

    return (
        <>
            <Head title="Conversaciones" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <div className={cn(shown && 'max-xl:hidden')}>
                    <PageHeader
                        title="Conversaciones"
                        description="WhatsApp con quienes pidieron una demo, desde el número oficial."
                    >
                        <NoticesButton notices={notices} />
                    </PageHeader>
                </div>
                <ConversationsInbox {...inbox} />
            </div>
        </>
    );
}
