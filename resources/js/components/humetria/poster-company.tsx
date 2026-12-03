import { usePage } from '@inertiajs/react';
import Initials from '@/components/humetria/initials';

/**
 * Whose poster it is, at the head of its sheet, as the printed poster (`x-print.poster`) puts it: the company's logo for light
 * pages, alone, or its initials and name while it has none. Paper is light, so the logo is that one even in the dark theme.
 */
export default function PosterCompany({ company }: { company: string }) {
    const { brand } = usePage().props;
    const logo = brand?.logo ?? null;

    if (logo !== null) {
        return (
            <img
                src={logo.url}
                alt={company}
                width={logo.width}
                height={logo.height}
                className="h-13 w-auto max-w-72 object-contain object-left"
            />
        );
    }

    return (
        <span className="flex min-w-0 items-center gap-3 font-semibold">
            <Initials
                name={company}
                kind="company"
                className="size-8 text-caption"
            />
            <span className="truncate">{company}</span>
        </span>
    );
}
