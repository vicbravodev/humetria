import { router } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { failureText, OPEN_PROPS } from '@/lib/conversations';
import { retry } from '@/routes/conversations';
import type { MessageRow } from '@/types';

/** Why a message of the staff did not go out and, only when it may go out again, «Reintentar». */
export default function MessageFailure({ message }: { message: MessageRow }) {
    const [sending, setSending] = useState(false);
    const again = () =>
        router.post(
            retry.url(message.id),
            {},
            {
                only: OPEN_PROPS,
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSending(true),
                onFinish: () => setSending(false),
            },
        );

    return (
        <div className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1 text-right text-caption text-destructive">
            <span>{failureText(message.failure_cause)}</span>
            {message.retryable && (
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-destructive"
                    disabled={sending}
                    onClick={again}
                >
                    <RotateCw aria-hidden />
                    Reintentar
                </Button>
            )}
        </div>
    );
}
