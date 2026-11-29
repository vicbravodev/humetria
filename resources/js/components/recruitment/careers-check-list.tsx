import { Check } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/** A list whose items each start with an icon: what the vacancy asks, what it does day to day, what it offers. */
export default function CareersCheckList({
    items,
    icon: Icon = Check,
    iconClassName,
    className,
}: {
    items: string[];
    icon?: LucideIcon;
    iconClassName?: string;
    className?: string;
}) {
    return (
        <ul className={cn('flex flex-col gap-2.5', className)}>
            {items.map((item) => (
                <li key={item} className="flex items-start gap-2.5">
                    <Icon
                        aria-hidden
                        className={cn(
                            'mt-1 size-5 shrink-0 text-primary',
                            iconClassName,
                        )}
                    />
                    <span>{item}</span>
                </li>
            ))}
        </ul>
    );
}
