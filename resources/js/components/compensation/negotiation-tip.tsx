import Notice from '@/components/humetria/notice';
import { withMxnCode } from '@/lib/mxn';

/** «Para la mesa de negociación» (board V4-Comp-Inicio): about what a point to each group costs a year, and a month of retroactivity. */
export default function NegotiationTip({
    unionized,
    trusted,
}: {
    unionized: string;
    trusted: string;
}) {
    return (
        <Notice tone="info" role="note" aria-labelledby="negotiation-tip">
            <div className="grid gap-1">
                <h2 id="negotiation-tip" className="text-card-title">
                    Para la mesa de negociación
                </h2>
                <p className="text-sm">
                    Cada punto de aumento a sindicalizados cuesta cerca de{' '}
                    <strong className="font-semibold">
                        {withMxnCode(unionized)} al año
                    </strong>
                    {trusted === null ? (
                        '.'
                    ) : (
                        <>
                            ; a confianza, cerca de{' '}
                            <strong className="font-semibold">
                                {withMxnCode(trusted)}
                            </strong>
                            .
                        </>
                    )}{' '}
                    Cada mes de retroactivo suma una doceava parte del costo
                    anual.
                </p>
            </div>
        </Notice>
    );
}
