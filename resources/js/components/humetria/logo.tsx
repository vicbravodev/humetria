import { cn } from '@/lib/utils';

const files = {
    logo: ['humetria-horizontal-color', 'humetria-horizontal-color-oscuro'],
    symbol: ['humetria-simbolo-color', 'humetria-simbolo-color-oscuro'],
    seal: ['humetria-sello-hecho-con-gris', 'humetria-sello-hecho-con-blanco'],
} as const;

/**
 * Humetría's mark, in the file of the page's mode. `tone` fixes it to one mode: inside a miniature drawn in the other mode
 * (a light portal on a dark page), where the page's mode would pick the file that does not show.
 */
export default function Logo({
    kind = 'logo',
    className,
    tone,
}: {
    kind?: 'logo' | 'symbol' | 'seal';
    className?: string | undefined;
    tone?: 'light' | 'dark' | undefined;
}) {
    const [light, dark] = files[kind];

    if (tone !== undefined) {
        return (
            <img
                src={`/brand/${tone === 'light' ? light : dark}.svg`}
                alt="Humetría"
                className={cn('w-auto', className)}
            />
        );
    }

    return (
        <>
            <img
                src={`/brand/${light}.svg`}
                alt="Humetría"
                className={cn('w-auto dark:hidden', className)}
            />
            <img
                src={`/brand/${dark}.svg`}
                alt="Humetría"
                className={cn('hidden w-auto dark:block', className)}
            />
        </>
    );
}
