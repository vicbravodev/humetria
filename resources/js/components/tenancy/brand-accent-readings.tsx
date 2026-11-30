import BrandAccentRow from '@/components/tenancy/brand-accent-row';
import { accentNote } from '@/lib/accent-note';
import type { AccentReading } from '@/types';

/**
 * «Tu color / Cómo se verá» (honest about contrast): the accent picked beside what the pages show in light and dark, and,
 * where the palette moved it to read at 4.5:1, by how much. On a phone each mode's name goes above its pair.
 */
export default function BrandAccentReadings({
    picked,
    light,
    dark,
}: {
    picked: string;
    light: AccentReading;
    dark: AccentReading;
}) {
    return (
        <div
            role="group"
            aria-label="Tu color y cómo se verá"
            className="flex flex-col gap-3 rounded-lg bg-muted p-4"
        >
            <div className="grid grid-cols-2 items-center gap-2 text-sm sm:grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)]">
                <span className="hidden sm:block" />
                <span className="text-meta text-muted-foreground">
                    Tu color
                </span>
                <span className="text-meta text-muted-foreground">
                    Cómo se verá
                </span>
                <BrandAccentRow mode="light" picked={picked} reading={light} />
                <BrandAccentRow mode="dark" picked={picked} reading={dark} />
            </div>
            <p className="ph-mask text-sm text-muted-foreground">
                {accentNote(picked, light, dark)}
            </p>
        </div>
    );
}
