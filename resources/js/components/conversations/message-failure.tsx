import { router } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { failureText, OPEN_PROPS } from '@/lib/conversations';
import { retry } from '@/routes/conversations';
import type { MessageRow } from '@/types';

/**
 * Why a message of the staff did not go out and, only when it may go out again, «Reintentar»; a refused retry says why under
 * it, whatever the conversation shows below (the box to write, a pause, the resume).
 */
export default function MessageFailure({ message }: { message: MessageRow }) {
    const [sending, setSending] = useState(false);
    const [refused, setRefused] = useState<string | undefined>(undefined);
    const again = () =>
        router.post(
            retry.url(message.id),
            {},
            {
                only: OPEN_PROPS,
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSending(true);
                    setRefused(undefined);
                },
                onError: (errors) => setRefused(errors['retry']),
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
                    // Its words, not its padding, line up with the reason at the right.
                    className="-me-2.5 text-destructive"
                    disabled={sending}
                    onClick={again}
                >
                    <RotateCw aria-hidden />
                    Reintentar
                </Button>
            )}
            <InputError message={refused} className="basis-full justify-end" />
        </div>
    );
}
