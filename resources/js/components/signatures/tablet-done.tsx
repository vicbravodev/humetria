import { CircleCheck } from 'lucide-react';
import TabletFrame from '@/components/signatures/tablet-frame';
import { Button } from '@/components/ui/button';

/**
 * Signed on the tablet: the document and the folio of its acta, which the person sees and prints from their pages or asks RH
 * for. Then their other documents, or «Terminar».
 */
export default function TabletDone({
    signed,
    more,
    idle,
    onList,
    onLeave,
}: {
    signed: { title: string; folio: string };
    /** Whether documents still wait for the person. */
    more: boolean;
    idle: string | null;
    onList: () => void;
    onLeave: () => void;
}) {
    return (
        <TabletFrame
            title="Firmado"
            lead={
                <>
                    Su firma de «{signed.title}» quedó en su acta, folio{' '}
                    <span className="whitespace-nowrap">{signed.folio}</span>.
                </>
            }
            idle={idle}
        >
            <CircleCheck aria-hidden className="size-16 text-primary" />
            <div className="flex w-full flex-col gap-3">
                {more && (
                    <Button
                        size="lg"
                        className="h-14 text-lead"
                        onClick={onList}
                    >
                        Ver mis otros documentos
                    </Button>
                )}
                <Button
                    variant={more ? 'outline' : 'default'}
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLeave}
                >
                    Terminar
                </Button>
            </div>
        </TabletFrame>
    );
}
