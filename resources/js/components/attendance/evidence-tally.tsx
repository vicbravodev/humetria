import { MapPin, QrCode } from 'lucide-react';
import type { Tally } from '@/lib/attendance/person';
import { cn } from '@/lib/utils';

const STATE = {
    not_required: 'No se pide',
    field: 'En campo',
    remote: 'A distancia',
    erased: 'Ubicación borrada',
    kiosk: 'Tableta del centro',
};

/**
 * One question of evidence for a set of marks, in words with its icon (design system, EvidenceTally): «Código 3 de 4»,
 * «En zona 4 de 4», «No se pide», «En campo», «Tableta del centro». The tone warns only when a mark it was asked of did not meet it.
 */
export default function EvidenceTally({
    kind,
    tally,
}: {
    kind: 'qr' | 'zone';
    tally: Tally;
}) {
    const Icon = kind === 'qr' ? QrCode : MapPin;
    const short = tally.met < tally.of;
    const text =
        tally.state === undefined
            ? `${kind === 'qr' ? 'Código' : 'En zona'} ${tally.met} de ${tally.of}`
            : STATE[tally.state];

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 text-sm whitespace-nowrap',
                short ? 'text-warning-foreground' : 'text-muted-foreground',
            )}
        >
            <Icon aria-hidden className="size-4 shrink-0" />
            {text}
        </span>
    );
}
