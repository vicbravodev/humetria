import MessageFailure from '@/components/conversations/message-failure';
import MessageFile from '@/components/conversations/message-file';
import { statusLine } from '@/lib/conversations';
import { cn } from '@/lib/utils';
import type { MessageRow } from '@/types';

/** One message: the staff's at the right on the accent, the person's at the left on a card, and under it when and how far it went. */
export default function MessageBubble({ message }: { message: MessageRow }) {
    const outbound = message.direction === 'outbound';

    return (
        <li
            data-message={message.id}
            className={cn(
                'flex max-w-[min(420px,85%)] flex-col gap-1.5 rounded-xl px-4 py-3 text-sm',
                outbound ? 'self-end bg-accent' : 'self-start card',
            )}
        >
            <span className="sr-only">
                {outbound ? 'Humetría:' : 'La persona:'}
            </span>
            {message.file !== null && (
                <MessageFile type={message.type} file={message.file} />
            )}
            {message.type === 'unsupported' ? (
                <p className="text-muted-foreground">
                    Este tipo de mensaje (sticker, ubicación o contacto) no se
                    muestra aquí.
                </p>
            ) : (
                message.body !== null && (
                    <p className="break-words whitespace-pre-wrap">
                        {message.body}
                    </p>
                )
            )}
            <p
                className={cn(
                    'text-caption text-muted-foreground',
                    outbound && 'text-right',
                )}
            >
                {statusLine(message)}
            </p>
            {outbound && message.status === 'failed' && (
                <MessageFailure message={message} />
            )}
        </li>
    );
}
