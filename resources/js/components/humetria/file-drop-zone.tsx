import { Upload } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { OptionalMark } from '@/components/ui/label';
import { useFileDrop } from '@/hooks/use-file-drop';
import { cn } from '@/lib/utils';

type Look = 'zone' | 'tile' | 'button' | 'outline';

/**
 * How it looks: the wide dashed zone (lit while a file is held over it), a big dashed tile, tall or not, a button or a quiet
 * outline button beside the main one.
 */
function looks(
    look: Look,
    tall: boolean,
    state: { over: boolean; invalid: boolean },
): string {
    if (look === 'button') {
        return buttonVariants({ className: 'h-12 w-full' });
    }

    if (look === 'outline') {
        return buttonVariants({ variant: 'outline' });
    }

    if (look === 'tile') {
        return cn(
            'flex flex-col items-center justify-center gap-1.5 rounded-xl border border-dashed bg-card px-3 text-center font-medium transition-colors duration-fast ease-out hover:bg-accent',
            tall ? 'min-h-30' : 'min-h-22',
        );
    }

    return cn(
        'flex min-h-[88px] items-center gap-3.5 rounded-xl border-[1.5px] border-dashed border-input bg-card px-4 py-3.5 transition-colors duration-instant ease-out hover:bg-muted',
        state.over && 'border-primary bg-accent',
        state.invalid && 'border-destructive',
    );
}

/**
 * What it shows: on the wide zone, its icon in a square beside the title and the hint (or the names chosen); on a tile,
 * the icon over the title and the hint; on a button, the icon and the title (on a phone, the outline one only its icon).
 */
function face(
    look: Look,
    Icon: LucideIcon,
    text: {
        title: string;
        hint: string | undefined;
        chosen: string[];
        optional: boolean;
    },
): ReactNode {
    const { title, hint, chosen, optional } = text;

    if (look !== 'zone') {
        return (
            <>
                <Icon
                    aria-hidden
                    className={cn(look === 'tile' && 'size-6 text-primary')}
                />
                {/* Beside the main action on a phone, the outline button is its icon alone; its name stays for screen readers. */}
                {look === 'outline' ? (
                    <span className="max-sm:sr-only">{title}</span>
                ) : (
                    title
                )}
                {hint !== undefined && look === 'tile' && (
                    <span className="text-meta font-normal text-muted-foreground">
                        {hint}
                    </span>
                )}
            </>
        );
    }

    return (
        <>
            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                <Icon aria-hidden className="size-5" />
            </span>
            <span className="flex min-w-0 flex-col gap-0.5">
                <span className="font-medium">
                    {title}
                    {optional && <OptionalMark />}
                </span>
                {chosen.length > 0 ? (
                    <span className="truncate text-sm text-primary">
                        {chosen.join(', ')}
                    </span>
                ) : (
                    hint !== undefined && (
                        <span className="text-sm text-muted-foreground">
                            {hint}
                        </span>
                    )
                )}
            </span>
        </>
    );
}

/** The camera at the back of the phone. */
const CAMERA: { capture: 'environment' } = { capture: 'environment' };

/**
 * A zone to drop a file on or to click (C4, rediseño v2), in place of the native «Choose File». The real input lives
 * inside, visually hidden: it takes the focus, Enter or Space opens the picker, and a form sends it under its `name` as
 * before. A dropped file is put in that input. With `onFiles` the zone hands the files over and forgets them (the caller
 * lists them, as the portal's photos do, and the same photo can be taken again); without it, it names what was chosen.
 * As a tile or a button (the portal's «Tomar foto», «Subir factura») it can go straight to the camera at the back of the
 * phone (`capture`).
 */
export default function FileDropZone({
    title,
    hint,
    accept,
    name,
    id,
    multiple = false,
    invalid = false,
    describedBy,
    testId,
    icon = Upload,
    look = 'zone',
    tall,
    capture,
    onFiles,
    optional = false,
}: {
    title: string;
    hint?: string;
    accept: string;
    name?: string;
    id?: string;
    multiple?: boolean;
    invalid?: boolean;
    describedBy?: string;
    testId?: string;
    icon?: LucideIcon;
    /** The wide zone, a big tile, a button that reads as the main action of a card, or an outline one beside that action. */
    look?: Look;
    /** A taller tile, for the main way to add a receipt. */
    tall?: boolean;
    /** Straight to the camera at the back of the phone, for the photo of a ticket. */
    capture?: boolean;
    onFiles?: (files: File[]) => void;
    /** Marks the zone as optional beside its title, with the shared mark of Label. */
    optional?: boolean;
}) {
    const { chosen, over, zone, onChange } = useFileDrop(onFiles);

    return (
        <label
            {...zone}
            className={cn(
                'cursor-pointer has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                looks(look, tall === true, { over, invalid }),
            )}
        >
            {face(look, icon, { title, hint, chosen, optional })}
            <input
                id={id}
                name={name}
                type="file"
                accept={accept}
                multiple={multiple}
                {...(capture === true ? CAMERA : {})}
                aria-invalid={invalid ? true : undefined}
                aria-describedby={describedBy}
                data-testid={testId}
                className="sr-only"
                onChange={onChange}
            />
        </label>
    );
}
