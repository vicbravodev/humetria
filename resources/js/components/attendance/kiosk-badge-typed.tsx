import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * The number printed on the badge, typed: in any case, with or without dashes. The browser neither suggests nor keeps it.
 */
export default function KioskBadgeTyped({
    onBadge,
}: {
    onBadge: (code: string) => void;
}) {
    const [typed, setTyped] = useState('');

    return (
        <form
            className="flex w-full max-w-sm flex-col gap-3 text-left"
            autoComplete="off"
            onSubmit={(event) => {
                event.preventDefault();
                onBadge(typed.trim());
            }}
        >
            <Label htmlFor="kiosk-badge" className="text-lg">
                Número de su gafete
            </Label>
            <Input
                id="kiosk-badge"
                name="kiosk-badge"
                value={typed}
                maxLength={32}
                required
                autoFocus
                autoComplete="off"
                autoCorrect="off"
                autoCapitalize="characters"
                spellCheck={false}
                className="h-14 text-center font-mono text-2xl"
                aria-describedby="kiosk-badge-hint"
                onChange={(event) => setTyped(event.target.value)}
            />
            <p
                id="kiosk-badge-hint"
                className="text-base text-muted-foreground"
            >
                Viene impreso bajo el código de su gafete, por ejemplo
                K7M2-Q9XR-4T8P.
            </p>
            <Button type="submit" size="lg" className="h-14 text-lead">
                Continuar
            </Button>
        </form>
    );
}
