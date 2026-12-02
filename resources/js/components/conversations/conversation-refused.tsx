import { useForm, usePage } from '@inertiajs/react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { OPEN_PROPS } from '@/lib/conversations';
import { resume as resumeRoute } from '@/routes/conversations';
import type { OpenConversation } from '@/types';

/**
 * Nothing but a template may go out now: why, and, once the window closed, the resume template in the words the person will
 * read with its button, disabled with its reason while it cannot go out yet. What was being written stays on screen.
 */
export default function ConversationRefused({
    conversation,
    draft,
}: {
    conversation: OpenConversation;
    draft: string;
}) {
    const form = useForm({});
    const { errors } = usePage().props;
    const { resume } = conversation;
    const send = () =>
        form.post(resumeRoute.url(conversation.id), {
            only: OPEN_PROPS,
            preserveScroll: true,
            preserveState: true,
        });

    return (
        <div className="flex flex-col gap-3 border-t px-4 py-4 md:px-6">
            {draft.trim() !== '' && (
                <Textarea
                    readOnly
                    aria-label="Lo que escribiste, sin enviar"
                    value={draft}
                    rows={2}
                    className="min-h-20"
                />
            )}
            <Notice>{conversation.refusal}</Notice>
            {resume !== null && (
                <>
                    {resume.preview !== null && (
                        <div className="card px-4 py-3 text-sm">
                            <p className="text-caption text-muted-foreground">
                                Se enviará esta plantilla:
                            </p>
                            <p>{resume.preview}</p>
                        </div>
                    )}
                    <Button
                        className="self-start"
                        disabled={resume.refusal !== null || form.processing}
                        onClick={send}
                    >
                        Retomar conversación
                    </Button>
                    {resume.refusal !== null && (
                        <p className="text-sm text-muted-foreground">
                            {resume.refusal}
                        </p>
                    )}
                    <InputError message={errors['resume'] ?? errors['retry']} />
                </>
            )}
        </div>
    );
}
