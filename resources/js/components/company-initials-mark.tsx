import Initials from '@/components/humetria/initials';

/**
 * A company with no logo: its initials, and its name beside them. Folded to the initials alone (`symbol`), or `alone`
 * where the company is named right beside it, the name stays for screen readers, so the link around it still says where
 * it goes.
 */
export default function CompanyInitialsMark({
    name,
    kind,
    alone,
    className,
}: {
    name: string;
    kind: 'logo' | 'symbol';
    /** The initials alone in place of a logo, at their own size (`className` is the logo's height). */
    alone?: boolean | undefined;
    className?: string | undefined;
}) {
    const named = kind === 'logo' && alone !== true;

    return (
        <span className="flex min-w-0 items-center gap-2.5">
            <Initials
                name={name}
                kind="company"
                className={kind === 'symbol' ? className : undefined}
            />
            <span className={named ? 'truncate font-semibold' : 'sr-only'}>
                {name}
            </span>
        </span>
    );
}
