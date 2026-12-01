import { Lock } from 'lucide-react';

const TIERS = [
    { label: 'Menos de 50 %', fill: 'bg-muted' },
    { label: '50 a 69 %', fill: 'bg-accent' },
    { label: '70 % o más', fill: 'bg-primary' },
];

/** What the fills of the map mean, why some groups are not there and why a theme of a group shown may be protected. */
export default function GroupMapLegend({
    hasHidden,
    hasProtected,
}: {
    hasHidden: boolean;
    hasProtected: boolean;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 text-sm text-muted-foreground">
            <ul className="flex flex-wrap gap-x-4 gap-y-1">
                {TIERS.map((tier) => (
                    <li key={tier.label} className="flex items-center gap-1.5">
                        <span
                            aria-hidden
                            className={`size-3.5 rounded-mark border ${tier.fill}`}
                        />
                        {tier.label}
                    </li>
                ))}
            </ul>
            {hasHidden && (
                <p className="flex items-center gap-1.5">
                    <Lock aria-hidden className="size-4" />
                    Algunos grupos no se muestran para proteger el anonimato.
                </p>
            )}
            {hasProtected && (
                <p className="flex items-center gap-1.5">
                    <Lock aria-hidden className="size-4 shrink-0" />
                    Un tema protegido en un grupo: muy pocas personas de ese
                    grupo contestaron alguna de sus preguntas, y mostrarlo
                    dejaría deducir sus respuestas comparando con otro grupo.
                </p>
            )}
        </div>
    );
}
