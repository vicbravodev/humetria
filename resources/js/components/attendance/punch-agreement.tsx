import { KeyRound } from 'lucide-react';
import { useCallback, useState } from 'react';
import AgreementCard from '@/components/attendance/agreement-card';
import PunchAgreementTrace from '@/components/attendance/punch-agreement-trace';
import SignSteps from '@/components/humetria/sign-steps';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-frame';
import { useAgreementSignature } from '@/hooks/use-agreement-signature';
import { AGREEMENT_SIGNS } from '@/lib/attendance/punch-agreement';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import { TIME_RECORD } from '@/lib/attendance/punch-view';
import type { StrokeInput } from '@/lib/signature-stroke';
import { accept, options } from '@/routes/attendance/device/agreement';

const STEPS = ['Lea el acuerdo', 'Trace su firma', 'Confirme con su llave'];

/**
 * Before the first mark (criterio 5.1), or when its text changed: a step of its own, «leer, trazar, firmar». The agreement whole
 * with the line the acta adds, the pad (or «No puedo trazar»: the key alone, and the acta says so), and the key of who marked
 * here. Signed, back to Marcar to mark; «Ahora no» goes back without signing.
 */
export default function PunchAgreement({
    company,
    slug,
    agreement,
    on,
}: {
    company: string;
    slug: string;
    agreement: Agreement;
    on: {
        signed: () => void;
        outdated: (agreement: Agreement) => void;
        forgotten: () => void;
        later: () => void;
    };
}) {
    const { sign, state } = useAgreementSignature(
        { options: options.url(slug), accept: accept.url(slug) },
        on,
    );
    const [stroke, setStroke] = useState<StrokeInput | null>(null);
    const [traced, setTraced] = useState(true);
    const drawn = useCallback(
        (next: StrokeInput | null) => setStroke(next),
        [],
    );
    const working = state === 'working';

    return (
        <WorkerFrame
            company={company}
            area={TIME_RECORD}
            actions={
                <>
                    <Button
                        className="h-14 w-full text-lead font-semibold"
                        disabled={working || (traced && stroke === null)}
                        onClick={() =>
                            void sign(agreement.version, traced ? stroke : null)
                        }
                    >
                        <KeyRound aria-hidden="true" />
                        Firmar el acuerdo
                    </Button>
                    <Button
                        variant="outline"
                        className="h-14 w-full text-lead"
                        disabled={working}
                        onClick={on.later}
                    >
                        Ahora no
                    </Button>
                </>
            }
        >
            <div className="flex w-full max-w-md flex-col gap-5">
                <div className="flex flex-col gap-2">
                    <p className="text-base font-medium text-primary">
                        Acuerdo de registro · versión {agreement.version}
                    </p>
                    <h1 className="text-title-portal text-balance">
                        Antes de marcar, firme el acuerdo
                    </h1>
                    <p className="text-muted-foreground">
                        {company} le pide firmar cómo se registra su jornada.
                        Léalo completo: es el texto que queda en el acta de su
                        firma.
                    </p>
                </div>
                <SignSteps
                    steps={STEPS}
                    current={!traced || stroke !== null ? 2 : 1}
                />
                <AgreementCard
                    body={`${agreement.body}\n\n${AGREEMENT_SIGNS}`}
                />
                <PunchAgreementTrace
                    traced={traced}
                    onTraced={setTraced}
                    onStroke={drawn}
                    state={state}
                />
            </div>
        </WorkerFrame>
    );
}
