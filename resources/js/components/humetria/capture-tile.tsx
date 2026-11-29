import type { LucideIcon } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** How it looks: a dashed tile, tall or not, or a button. */
function looks(look: 'tile' | 'button', tall: boolean): string {
    if (look === 'button') {
        return buttonVariants({ className: 'h-12 w-full' });
    }

    return cn(
        'flex flex-col items-center justify-center gap-1.5 rounded-[14px] border border-dashed bg-card px-3 text-center font-medium transition-colors duration-150 ease-out hover:bg-accent/50',
        tall ? 'min-h-30' : 'min-h-22',
    );
}

/** The camera at the back of the phone. */
const CAMERA: { capture: 'environment' } = { capture: 'environment' };

/**
 * A big tile that opens the camera or the files of the phone (lienzo PortalComprobar: «Tomar foto», «Subir factura»): a
 * label around a native file input, visually hidden, so it takes the focus and Enter opens it. It hands the chosen file
 * over (`onFile`) and forgets it, so the same photo can be taken again.
 */
export default function CaptureTile({
    id,
    accept,
    capture = false,
    icon: Icon,
    title,
    hint,
    tall = false,
    look = 'tile',
    onFile,
}: {
    id: string;
    accept: string;
    /** Straight to the camera at the back of the phone, for the photo of a ticket. */
    capture?: boolean;
    icon: LucideIcon;
    title: string;
    hint?: string;
    tall?: boolean;
    /** A dashed tile, or a button that reads as the main action of a card. */
    look?: 'tile' | 'button';
    onFile: (file: File) => void;
}) {
    return (
        <label
            htmlFor={id}
            className={cn(
                'cursor-pointer has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                looks(look, tall),
            )}
        >
            <Icon
                aria-hidden
                className={cn(look === 'tile' && 'size-6 text-primary')}
                strokeWidth={1.75}
            />
            {title}
            {hint !== undefined && look === 'tile' && (
                <span className="text-meta font-normal text-muted-foreground">
                    {hint}
                </span>
            )}
            <input
                id={id}
                type="file"
                accept={accept}
                {...(capture ? CAMERA : {})}
                className="sr-only"
                onChange={(event) => {
                    const file = event.target.files?.[0];

                    if (file !== undefined) {
                        onFile(file);
                    }

                    event.target.value = '';
                }}
            />
        </label>
    );
}
