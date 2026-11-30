import type { AccentReading } from '@/types';

const PAGES = {
    light: { label: 'Modo claro', page: 'bg-background light' },
    dark: { label: 'Modo oscuro', page: 'bg-background dark' },
} as const;

/**
 * One mode of «Tu color / Cómo se verá»: the picked color as a button and a link would wear it, and the shown one with
 * their words. The picked one may not read on that page (that is the point): it is drawn without words, and the note
 * under the table tells its contrast.
 */
export default function BrandAccentRow({
    mode,
    picked,
    reading,
}: {
    mode: keyof typeof PAGES;
    picked: string;
    reading: AccentReading;
}) {
    const cell = `flex min-h-12 flex-wrap items-center gap-x-3 gap-y-1 rounded-md border p-3 ${PAGES[mode].page}`;

    return (
        <>
            <span className="col-span-2 font-medium sm:col-span-1">
                {PAGES[mode].label}
            </span>
            <span aria-hidden className={cell}>
                <span
                    className="h-6 w-14 rounded-md"
                    style={{ backgroundColor: picked }}
                />
                <span
                    className="h-1 w-10 rounded-full"
                    style={{ backgroundColor: picked }}
                />
            </span>
            <span aria-hidden className={cell}>
                <span
                    className="rounded-md px-2.5 py-1 text-caption text-primary-foreground"
                    style={{ backgroundColor: reading.shown }}
                >
                    Guardar
                </span>
                <span className="text-caption" style={{ color: reading.shown }}>
                    Enlace
                </span>
            </span>
        </>
    );
}
