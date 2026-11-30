import CompanyInitialsMark from '@/components/company-initials-mark';
import { cn } from '@/lib/utils';

/**
 * The company's logo as a preview of «Marca» draws it, small: the one for the mode, the light one on a white plate in dark
 * mode when there is no dark one (where it will be read), or its initials while it has none.
 */
export default function BrandPreviewLogo({
    name,
    logo,
    darkLogo,
    dark = false,
    className,
}: {
    name: string;
    logo: string | null;
    darkLogo: string | null;
    dark?: boolean;
    className?: string;
}) {
    if (logo === null) {
        return (
            <CompanyInitialsMark
                name={name}
                kind="symbol"
                alone
                className="size-5"
            />
        );
    }

    const plate = dark && darkLogo === null;

    return (
        <span
            className={cn(
                'inline-flex min-w-0',
                plate && 'light rounded-sm bg-card p-0.5',
            )}
        >
            <img
                src={dark && darkLogo !== null ? darkLogo : logo}
                alt=""
                className={cn(
                    'w-auto min-w-0 object-contain object-left',
                    className,
                )}
            />
        </span>
    );
}
