import { cn } from '@/lib/utils';

const WEIGHT = {
    medium: 'after:font-medium',
    semibold: 'after:font-semibold',
};

/**
 * A label that turns heavier when chosen without growing: an invisible copy at the chosen weight shares its grid column, so
 * it is already as wide as its chosen self and choosing it never pushes the ones beside it (DESIGN.md, «Elegido sin moverse»).
 */
export default function SteadyText({
    text,
    weight,
}: {
    text: string;
    weight: keyof typeof WEIGHT;
}) {
    return (
        <span
            data-label={text}
            className={cn(
                'inline-grid after:invisible after:h-0 after:content-[attr(data-label)]',
                WEIGHT[weight],
            )}
        >
            {text}
        </span>
    );
}
