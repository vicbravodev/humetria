import { cn } from '@/lib/utils';
import type { Brand } from '@/types';

type Logo = NonNullable<Brand['logo']>;

/**
 * The logo of a company: the one for light, and on a dark page its own dark version when it has one, or the light one on a
 * white plate (as «Marca» shows it) when it has none: a dark logo made for white would vanish on a dark page.
 */
export default function CompanyLogoImage({
    name,
    logo,
    darkLogo,
    className,
}: {
    name: string;
    logo: Logo;
    darkLogo: Logo | null;
    className?: string | undefined;
}) {
    const image = (shown: Logo, look: string) => (
        <img
            src={shown.url}
            alt={name}
            width={shown.width}
            height={shown.height}
            className={cn('w-auto max-w-full object-contain', look, className)}
        />
    );

    return (
        <>
            {image(logo, 'dark:hidden')}
            {darkLogo === null ? (
                <span className="light hidden max-w-full rounded-md bg-card p-1 dark:inline-flex">
                    {image(logo, '')}
                </span>
            ) : (
                image(darkLogo, 'hidden dark:block')
            )}
        </>
    );
}
