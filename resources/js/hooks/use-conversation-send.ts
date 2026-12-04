import type { InertiaFormProps } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { OPEN_PROPS } from '@/lib/conversations';
import { attach, reply } from '@/routes/conversations';
import type { ConversationDraft } from '@/types';

/**
 * Sends what was written: the text, or the file with the text as its caption. Only the conversation refreshes; a send that
 * goes out empties the box, and one the server refuses keeps it.
 */
export function useConversationSend(
    conversationId: string,
    draft: InertiaFormProps<ConversationDraft>,
): (event: FormEvent) => void {
    return (event: FormEvent) => {
        event.preventDefault();
        const options = {
            only: OPEN_PROPS,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => draft.reset(),
        };

        if (draft.data.file === null) {
            draft.transform(({ body }) => ({ body }));
            draft.post(reply.url(conversationId), options);
        } else {
            draft.transform(({ body, file }) => ({ file, caption: body }));
            draft.post(attach.url(conversationId), {
                ...options,
                forceFormData: true,
            });
        }
    };
}
