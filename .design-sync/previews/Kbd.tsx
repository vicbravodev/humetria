import { Kbd } from 'humetria';

export const Shortcuts = () => (
    <div className="flex items-center gap-3 text-sm text-muted-foreground">
        <span className="flex items-center gap-1">
            Buscar <Kbd>⌘</Kbd>
            <Kbd>K</Kbd>
        </span>
        <span className="flex items-center gap-1">
            Cerrar <Kbd>Esc</Kbd>
        </span>
        <span className="flex items-center gap-1">
            Abrir <Kbd>↵</Kbd>
        </span>
    </div>
);

export const OnTooltip = () => (
    <div className="inline-flex items-center gap-2 rounded-md bg-foreground px-3 py-1.5 text-sm text-background">
        Ocultar el menú <Kbd tone="inverse">⌘</Kbd>
        <Kbd tone="inverse">B</Kbd>
    </div>
);
