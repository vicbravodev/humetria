import { useCallback, useState } from 'react';
import Notice from '@/components/humetria/notice';
import SignaturePad from '@/components/humetria/signature-pad';
import DocumentSheet from '@/components/signatures/document-sheet';
import TabletFrame from '@/components/signatures/tablet-frame';
import { Button } from '@/components/ui/button';
import type { StrokeInput } from '@/lib/signature-stroke';
import type { SignableDocument } from '@/types';

/**
 * A document to sign on the tablet: its text in full, as the acta will keep it, then the box to draw the signature. On the tablet
 * the stroke is required (its level is badge, PIN and stroke): whoever cannot draw signs from their phone or on paper.
 */
export default function TabletDocument({
    document,
    idle,
    onTraced,
    onBack,
}: {
    document: SignableDocument;
    idle: string | null;
    onTraced: (stroke: StrokeInput) => void;
    onBack: () => void;
}) {
    const [stroke, setStroke] = useState<StrokeInput | null>(null);
    const [cannot, setCannot] = useState(false);
    const drawn = useCallback(
        (next: StrokeInput | null) => setStroke(next),
        [],
    );

    return (
        <TabletFrame
            title="Lea el documento"
            lead="Es el texto que queda en el acta de su firma. Después trace su firma."
            idle={idle}
            wide
        >
            <div className="flex w-full flex-col gap-5 text-left">
                <DocumentSheet document={document} />
                <section
                    aria-labelledby="tablet-trace"
                    className="flex flex-col items-center gap-3"
                >
                    <h2 id="tablet-trace" className="self-start text-h3">
                        Trace su firma
                    </h2>
                    <SignaturePad
                        onChange={drawn}
                        onCannotTrace={() => setCannot(true)}
                    />
                    {cannot && (
                        <Notice tone="info" size="portal" className="w-full">
                            Firme desde su celular o pida a RH la hoja en papel.
                        </Notice>
                    )}
                </section>
                <div className="flex flex-col gap-3 sm:flex-row-reverse">
                    <Button
                        size="lg"
                        className="h-14 text-lead sm:flex-1"
                        disabled={stroke === null}
                        onClick={() => stroke !== null && onTraced(stroke)}
                    >
                        Firmar con mi PIN
                    </Button>
                    <Button
                        variant="outline"
                        size="lg"
                        className="h-14 text-lead sm:flex-1"
                        onClick={onBack}
                    >
                        Volver a la lista
                    </Button>
                </div>
            </div>
        </TabletFrame>
    );
}
