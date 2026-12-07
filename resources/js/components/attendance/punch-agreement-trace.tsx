import SignaturePad from '@/components/humetria/signature-pad';
import type { AgreementSignState } from '@/hooks/use-agreement-signature';
import { signMessage } from '@/lib/signatures/sign-messages';
import type { StrokeInput } from '@/lib/signature-stroke';

/**
 * The stroke of the agreement (board «Trazar la firma»): the pad, or «No puedo trazar» to sign with the key alone (the acta
 * says so) and the way back to the pad; what the key asks; and why the last try did not end in an acta.
 */
export default function PunchAgreementTrace({
    traced,
    onTraced,
    onStroke,
    state,
}: {
    traced: boolean;
    onTraced: (traced: boolean) => void;
    onStroke: (stroke: StrokeInput | null) => void;
    state: AgreementSignState;
}) {
    const working = state === 'working';

    return (
        <section
            aria-labelledby="agreement-trace"
            className="flex flex-col gap-3"
        >
            <h2 id="agreement-trace" className="text-h3">
                {traced ? 'Trace su firma' : 'Confirme con su llave'}
            </h2>
            {traced ? (
                <SignaturePad
                    onChange={onStroke}
                    onCannotTrace={() => onTraced(false)}
                    disabled={working}
                />
            ) : (
                <p className="rounded-lg bg-accent p-3 text-accent-foreground">
                    Firmará solo con su llave. El acta lo dirá y mostrará su
                    nombre.{' '}
                    <button
                        type="button"
                        className="font-medium text-primary underline underline-offset-4"
                        onClick={() => onTraced(true)}
                    >
                        Volver a trazar
                    </button>
                </p>
            )}
            <p className="text-muted-foreground">
                Al tocar «Firmar el acuerdo», confirme con su huella, su rostro
                o su PIN.
            </p>
            {state !== 'idle' && !working && (
                <p role="alert" className="text-destructive">
                    {signMessage(state, 'usted')}
                </p>
            )}
        </section>
    );
}
