import { ArrowDown, ArrowUp, CornerDownLeft } from 'lucide-react';
import Kbd from '@/components/humetria/kbd';

/** The keys the palette answers to, under its results (pantalla Paleta). Hidden on a phone, which has no keyboard. */
export function CommandPaletteFooter() {
    return (
        <div
            aria-hidden
            className="hidden items-center gap-4 border-t bg-muted px-4 py-2.5 text-caption text-muted-foreground sm:flex"
        >
            <span className="flex items-center gap-1.5">
                <Kbd>
                    <ArrowUp />
                </Kbd>
                <Kbd>
                    <ArrowDown />
                </Kbd>
                moverte
            </span>
            <span className="flex items-center gap-1.5">
                <Kbd>
                    <CornerDownLeft />
                </Kbd>
                abrir
            </span>
            <span className="ml-auto flex items-center gap-1.5">
                <Kbd>⌘K</Kbd>
                abrir desde cualquier pantalla
            </span>
        </div>
    );
}
