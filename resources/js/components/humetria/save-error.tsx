import { Button } from '@/components/ui/button';

const COPY = {
    // The panel and the person's portal tutean.
    informal: {
        title: 'No se guardaron tus respuestas',
        text: 'Se perdió la conexión. Tus respuestas siguen aquí; vuelve a intentarlo cuando tengas internet.',
    },
    // The public pages (a candidate, a survey) hablan de «usted».
    formal: {
        title: 'No se guardaron sus respuestas',
        text: 'Se perdió la conexión. Sus respuestas siguen aquí; vuelva a intentarlo cuando tenga internet.',
    },
};

/**
 * What a form says when its answers did not reach the server (V3-Estados, «No se pudo guardar»): what happened, that
 * nothing was lost, and the way to try again. `formal` speaks as «usted», for the public pages.
 */
export default function SaveError({
    onRetry,
    processing,
    formal = false,
}: {
    onRetry: () => void;
    processing: boolean;
    formal?: boolean;
}) {
    const copy = formal ? COPY.formal : COPY.informal;

    return (
        <div role="alert" className="flex flex-col gap-4">
            <div className="rounded-xl border border-destructive px-4 py-3.5">
                <p className="font-semibold text-destructive">{copy.title}</p>
                <p className="text-sm">{copy.text}</p>
            </div>
            <div>
                {/* A button of its own, never the submit of the form it sits in: retrying sends once. */}
                <Button type="button" onClick={onRetry} disabled={processing}>
                    Reintentar
                </Button>
            </div>
        </div>
    );
}
