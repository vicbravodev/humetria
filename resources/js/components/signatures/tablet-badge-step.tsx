import { useState } from 'react';
import TabletFrame from '@/components/signatures/tablet-frame';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The badge, typed: the number printed on it, in any case, with or without dashes. Nothing of anyone yet: whoever finds a badge
 * learns nothing from it. The browser neither suggests nor keeps it.
 */
export default function TabletBadgeStep({
    notice,
    idle,
    onBadge,
    onLeave,
}: {
    notice: string | null;
    idle: string | null;
    onBadge: (code: string) => void;
    onLeave: () => void;
}) {
    const [typed, setTyped] = useState('');

    return (
        <TabletFrame
            title="Escriba su gafete"
            lead="Para firmar sus documentos. La tableta no muestra su nombre todavía."
            idle={idle}
        >
            {notice !== null && (
                <Notice tone="info" size="portal" className="text-left">
                    {notice}
                </Notice>
            )}
            <form
                className="flex w-full max-w-sm flex-col gap-3 text-left"
                autoComplete="off"
                onSubmit={(event) => {
                    event.preventDefault();
                    onBadge(typed.trim());
                }}
            >
                <Label htmlFor="tablet-badge" className="text-lg">
                    Número de su gafete
                </Label>
                <Input
                    id="tablet-badge"
                    name="tablet-badge"
                    value={typed}
                    maxLength={32}
                    required
                    autoFocus
                    autoComplete="off"
                    autoCorrect="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    className="h-14 text-center font-mono text-2xl"
                    aria-describedby="tablet-badge-hint"
                    onChange={(event) => setTyped(event.target.value)}
                />
                <p
                    id="tablet-badge-hint"
                    className="text-base text-muted-foreground"
                >
                    Viene impreso bajo el código de su gafete, por ejemplo
                    K7M2-Q9XR-4T8P.
                </p>
                <Button type="submit" size="lg" className="h-14 text-lead">
                    Continuar
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLeave}
                >
                    Cancelar
                </Button>
            </form>
        </TabletFrame>
    );
}
