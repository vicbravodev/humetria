import { KeyRound } from 'lucide-react';
import { useCallback, useState } from 'react';
import SignaturePad from '@/components/humetria/signature-pad';
import { Button } from '@/components/ui/button';
import { useDocumentSignature } from '@/hooks/use-document-signature';
import type { Voice } from '@/lib/signatures/sign-messages';
import { signMessage } from '@/lib/signatures/sign-messages';
import type { StrokeInput } from '@/lib/signature-stroke';

const COPY = {
    usted: {
        trace: 'Trace su firma',
        confirm: 'Confirme con su llave',
        kept: 'Su firma se traza cada vez y queda solo en el acta de este documento. No se guarda para usarla después.',
        keyOnly:
            'Firmará solo con su llave. El acta lo dirá y mostrará su nombre.',
        button: 'Confirmar con su llave',
        how: 'Con su huella, su rostro o el PIN de este dispositivo.',
    },
    tu: {
        trace: 'Traza tu firma',
        confirm: 'Confirma con tu llave',
        kept: 'Tu firma se traza cada vez y queda solo en el acta de este documento. No se guarda para usarla después.',
        keyOnly:
            'Firmarás solo con tu llave. El acta lo dirá y mostrará tu nombre.',
        button: 'Confirmar con mi llave',
        how: 'Con tu huella, tu rostro o el PIN de este dispositivo.',
    },
} satisfies Record<Voice, Record<string, string>>;

/**
 * Drawing the signature and confirming it with the key (board «Trazar la firma»), in the voice of the page: «usted» in the
 * person's pages, «tú» in the panel. «No puedo trazar» signs with the key alone, and the acta says so; a document signed
 * without a stroke has no pad.
 */
export default function SignForm({
    withStroke,
    urls,
    voice,
    onStep,
}: {
    withStroke: boolean;
    urls: { options: string; store: string };
    voice: Voice;
    /** The step that comes now: drawing (1) or confirming (2). */
    onStep: (step: number) => void;
}) {
    const copy = COPY[voice];
    const { sign, state } = useDocumentSignature(urls);
    const [stroke, setStroke] = useState<StrokeInput | null>(null);
    const [traced, setTraced] = useState(withStroke);
    const ready = !traced || stroke !== null;
    const drawn = useCallback(
        (next: StrokeInput | null) => {
            setStroke(next);
            onStep(next === null ? 1 : 2);
        },
        [onStep],
    );

    return (
        <section aria-labelledby="sign-trace" className="flex flex-col gap-4">
            <h2 id="sign-trace" className="text-h3">
                {traced ? copy.trace : copy.confirm}
            </h2>
            {traced ? (
                <>
                    <SignaturePad
                        onChange={drawn}
                        onCannotTrace={() => {
                            setTraced(false);
                            onStep(2);
                        }}
                        disabled={state === 'working'}
                    />
                    <p className="text-muted-foreground">{copy.kept}</p>
                </>
            ) : (
                withStroke && (
                    <p className="rounded-lg bg-accent p-3 text-accent-foreground">
                        {copy.keyOnly}{' '}
                        <button
                            type="button"
                            className="font-medium text-primary underline underline-offset-4"
                            onClick={() => {
                                setTraced(true);
                                onStep(1);
                            }}
                        >
                            Volver a trazar
                        </button>
                    </p>
                )
            )}
            <div className="flex flex-col gap-2 border-t pt-4">
                <Button
                    className="h-12 w-full text-base font-semibold sm:w-auto sm:self-start"
                    disabled={!ready || state === 'working'}
                    onClick={() => void sign(traced ? stroke : null)}
                >
                    <KeyRound aria-hidden="true" />
                    {copy.button}
                </Button>
                <p className="text-sm text-muted-foreground">{copy.how}</p>
                {state !== 'idle' && state !== 'working' && (
                    <p role="alert" className="text-destructive">
                        {signMessage(state, voice)}
                    </p>
                )}
            </div>
        </section>
    );
}
