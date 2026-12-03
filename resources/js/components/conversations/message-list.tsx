import { router } from '@inertiajs/react';
import { ArrowDown } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import MessageBubble from '@/components/conversations/message-bubble';
import { Button } from '@/components/ui/button';
import { useStickToBottom } from '@/hooks/use-stick-to-bottom';
import { byDay, olderBatches } from '@/lib/conversations';
import type { MessageRow, Paginated } from '@/types';

/**
 * The messages, the oldest at the top under their day, held at the newest while they arrive unless the person scrolled up.
 * The older ones come 50 at a time, with those already on screen, so the refresh keeps every one of them up to date; they
 * appear above without moving what was being read.
 */
export default function MessageList({
    conversationId,
    messages,
}: {
    conversationId: string;
    messages: Paginated<MessageRow>;
}) {
    const list = useRef<HTMLDivElement>(null);
    const newest = messages.data[0];
    const { atEnd, scrollToEnd, onScroll, onGrow } = useStickToBottom(
        list,
        `${conversationId}:${messages.data.length}:${newest?.id ?? ''}:${newest?.status ?? ''}`,
    );
    // How far from the end the list was when the older ones were asked: once they are on top, the same messages stay in view.
    const fromEnd = useRef<number | null>(null);
    const older = () => {
        const element = list.current;
        fromEnd.current =
            element === null ? null : element.scrollHeight - element.scrollTop;
        router.reload({
            only: ['messages'],
            data: { older: olderBatches(messages.data.length) },
        });
    };
    useLayoutEffect(() => {
        const element = list.current;

        if (element !== null && fromEnd.current !== null) {
            element.scrollTop = element.scrollHeight - fromEnd.current;
            fromEnd.current = null;
        }
    }, [messages.data.length]);

    return (
        <div className="relative flex min-h-0 flex-1 flex-col lg:block lg:flex-none">
            <div
                ref={list}
                // Read with the keyboard too: the arrows scroll it once it has the focus.
                role="region"
                aria-label="Mensajes"
                tabIndex={0}
                onScroll={onScroll}
                onLoad={onGrow}
                onLoadedMetadata={onGrow}
                className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto bg-muted px-4 py-5 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring md:px-6 lg:h-[min(60vh,560px)] lg:flex-none"
            >
                {messages.data.length < messages.total && (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="self-center"
                        onClick={older}
                    >
                        Ver mensajes anteriores
                    </Button>
                )}
                {byDay(messages.data).map(({ day, messages: ofDay }) => (
                    <section
                        key={`${day}-${ofDay[0]?.id ?? ''}`}
                        aria-label={day}
                        className="flex flex-col gap-3"
                    >
                        <h3 className="self-center text-caption text-muted-foreground">
                            {day}
                        </h3>
                        <ol className="flex flex-col gap-3">
                            {ofDay.map((message) => (
                                <MessageBubble
                                    key={message.id}
                                    message={message}
                                />
                            ))}
                        </ol>
                    </section>
                ))}
            </div>
            {!atEnd && (
                <Button
                    variant="outline"
                    size="sm"
                    className="absolute right-4 bottom-4 shadow-raised"
                    onClick={scrollToEnd}
                >
                    <ArrowDown aria-hidden />
                    Ver lo más nuevo
                </Button>
            )}
        </div>
    );
}
