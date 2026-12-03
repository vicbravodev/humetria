import PrintButton from '@/components/humetria/print-button';
import { Button } from '@/components/ui/button';

/** What the poster page does: open the printed sheet of the center (or of all) and record where it was hung. */
export default function PosterActions({
    center,
    printUrl,
    onRecord,
}: {
    center: string | null;
    printUrl: string;
    onRecord: () => void;
}) {
    return (
        <div className="grid gap-2">
            <PrintButton
                href={printUrl}
                label={
                    center === null
                        ? 'Imprimir los carteles'
                        : `Imprimir el de ${center}`
                }
            />
            <Button variant="outline" onClick={onRecord}>
                Registrar dónde lo pegaste
            </Button>
        </div>
    );
}
