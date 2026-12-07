import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { useSignaturePad } from '@/hooks/use-signature-pad';
import type { StrokeInput } from '@/lib/signature-stroke';
import { isBlank, normalizeStroke } from '@/lib/signature-stroke';

/**
 * The box where a signature is drawn each time (board «Trazar la firma»), with the finger, a pen or the mouse: only where it
 * passed is kept, never pressure or time. «Borrar» starts over; «No puedo trazar» is the way for whoever cannot draw (or
 * uses only the keyboard): the signature goes without a stroke, and the acta says so.
 */
export default function SignaturePad({
    onChange,
    onCannotTrace,
    disabled = false,
}: {
    /** The stroke as the server takes it, or null while nothing valid is drawn. */
    onChange: (stroke: StrokeInput | null) => void;
    onCannotTrace: () => void;
    disabled?: boolean;
}) {
    const { canvas, lines, box, clear, handlers } = useSignaturePad();

    useEffect(() => {
        onChange(isBlank(lines) ? null : normalizeStroke(lines, box));
    }, [lines, box, onChange]);

    return (
        // 5:2, the shape of the acta's box: the stroke keeps its shape. Capped so a large screen does not get a wall to sign on;
        // the box starts where the content starts, and its buttons span the content, as the document and its buttons do.
        <div className="flex w-full flex-col gap-2">
            <div className="relative aspect-[5/2] w-full max-w-[600px] rounded-xl border border-input bg-card">
                <span
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-x-6 bottom-10 border-b border-dashed border-border"
                />
                <canvas
                    ref={canvas}
                    role="img"
                    aria-label="Recuadro para trazar la firma"
                    className="absolute inset-0 size-full touch-none text-foreground"
                    {...(disabled ? {} : handlers)}
                />
            </div>
            <div className="flex justify-between gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="h-11 text-base"
                    disabled={disabled || isBlank(lines)}
                    onClick={clear}
                >
                    Borrar
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    className="h-11 text-base text-primary"
                    disabled={disabled}
                    onClick={onCannotTrace}
                >
                    No puedo trazar
                </Button>
            </div>
        </div>
    );
}
