import { cn } from '@/lib/utils';
import type { AppIcon } from '@/types';

/**
 * The app's icon as the two phones draw it: iPhone's apple-touch-icon in a rounded square, Android's maskable one in a
 * circle. Humetría's while the company gave none.
 */
export default function BrandAppIconPair({
    icon,
    size = 'size-14',
}: {
    icon: AppIcon | null;
    size?: string;
}) {
    const shapes = [
        {
            label: 'iPhone',
            src: icon?.apple180 ?? '/apple-touch-icon-180.png',
            shape: 'rounded-xl',
        },
        {
            label: 'Android',
            src: icon?.maskable512 ?? '/app-icon-maskable-512.png',
            shape: 'rounded-full',
        },
    ];

    return (
        <div className="flex gap-4">
            {shapes.map(({ label, src, shape }) => (
                <span
                    key={label}
                    className="flex flex-col items-center gap-1.5 text-caption text-muted-foreground"
                >
                    <img
                        src={src}
                        alt={`Ícono en ${label}`}
                        className={cn('ring-1 ring-border', size, shape)}
                    />
                    {label}
                </span>
            ))}
        </div>
    );
}
