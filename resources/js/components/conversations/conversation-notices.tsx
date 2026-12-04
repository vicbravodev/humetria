import { useConversationNotices } from '@/hooks/use-conversation-notices';

/** The browser's notice of a new message, for whoever attends conversations; it shows nothing on the page. */
export default function ConversationNotices({ unread }: { unread: number }) {
    useConversationNotices(unread);

    return null;
}
