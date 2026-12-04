import { useForm } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import BackToList from '@/components/conversations/back-to-list';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { start as startRoute } from '@/routes/conversations';
import type { StartOffer } from '@/types';

/**
 * «Escribir por WhatsApp» from a demo request: who it goes to and the first template in the words the person will read,
 * sent only when confirmed here; disabled, with its reason, while it cannot go out.
 */
export default function StartOfferCard({
    start,
    className,
}: {
    start: StartOffer;
    className?: string | undefined;
}) {
    const form = useForm({ demo_request_id: start.demo_request_id });

    return (
        <article
            aria-label={`Escribir a ${start.company}`}
            className={cn(
                'flex min-w-0 flex-col overflow-hidden card',
                className,
            )}
        >
            <header className="flex flex-col gap-3 border-b px-4 py-4 md:px-6">
                <BackToList />
                <div>
                    <h2 className="text-card-title">{start.company}</h2>
                    <p className="text-sm text-muted-foreground">
                        {start.contact_name} · Solicitud{' '}
                        {start.request_status.toLowerCase()}
                    </p>
                </div>
            </header>
            <div className="flex flex-col gap-4 px-4 py-5 md:px-6">
                {start.preview !== null && (
                    <Notice tone="info">Se enviará: «{start.preview}»</Notice>
                )}
                <Button
                    className="self-start"
                    disabled={start.refusal !== null || form.processing}
                    onClick={() => form.post(startRoute.url())}
                >
                    <MessageCircle aria-hidden />
                    Escribir por WhatsApp
                </Button>
                {start.refusal !== null && (
                    <p className="text-sm text-muted-foreground">
                        {start.refusal}
                    </p>
                )}
                <InputError message={form.errors.demo_request_id} />
            </div>
        </article>
    );
}
