import { Maximize2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * The file of the receipt open, inside the page (lienzo Revisión): its PDF in a frame or its photo, each served by the
 * panel's own address for it; a receipt with only its XML says so. «Ver en grande» opens the viewer.
 */
export default function ReviewPreview({
    kind,
    href,
    label,
    onEnlarge,
}: {
    kind: 'pdf' | 'photo' | null;
    href: string | null;
    label: string;
    onEnlarge: () => void;
}) {
    return (
        <div className="relative flex min-h-[260px] items-center justify-center bg-muted p-5 pb-16">
            {kind === 'pdf' && href !== null && (
                <iframe
                    src={href}
                    title={label}
                    className="h-[340px] w-full rounded-sm border bg-card shadow-raised"
                />
            )}
            {kind === 'photo' && href !== null && (
                <img
                    src={href}
                    alt={label}
                    className="max-h-[340px] max-w-full rounded-sm object-contain shadow-raised"
                />
            )}
            {kind === null && (
                <p className="max-w-xs text-center text-meta text-muted-foreground">
                    Este comprobante trae solo su XML. Ábrelo en grande para
                    leerlo.
                </p>
            )}
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={onEnlarge}
                className="absolute right-4 bottom-4 bg-card"
            >
                <Maximize2 aria-hidden />
                Ver en grande
            </Button>
        </div>
    );
}
