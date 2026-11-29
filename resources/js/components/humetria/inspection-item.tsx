import { Link } from '@inertiajs/react';
import { CircleCheck, CircleDashed } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { missingMark } from '@/lib/inspection-mark';
import { cn } from '@/lib/utils';
import type { InspectionItem as Item } from '@/types';

/** One thing the inspector would ask for: shown with CircleCheck, or missing with CircleDashed, and its one button. */
export default function InspectionItem({
    item,
    primary,
}: {
    item: Item;
    primary: boolean;
}) {
    const ready = item.state === 'done';
    const mark = missingMark(item.state);

    return (
        <li className="grid grid-cols-[28px_minmax(0,1fr)] items-center gap-x-3.5 gap-y-2.5 border-t px-5 py-4 @[560px]:grid-cols-[28px_minmax(0,1fr)_auto]">
            {ready ? (
                <CircleCheck
                    role="img"
                    aria-label="Lo tienes"
                    className="size-7 text-primary"
                />
            ) : (
                <CircleDashed
                    role="img"
                    aria-label={mark.label}
                    className={cn('size-7', mark.className)}
                />
            )}
            <div className="min-w-0">
                <p className="font-medium">{item.title}</p>
                <p className="text-sm text-muted-foreground">
                    {item.detail === null
                        ? item.numeral
                        : `${item.detail} · ${item.numeral}`}
                </p>
            </div>
            {item.href !== null && (
                <Button
                    asChild
                    variant={ready ? 'ghost' : primary ? 'default' : 'outline'}
                    className={cn(
                        'col-start-2 justify-self-start @[560px]:col-start-auto',
                        ready && 'text-primary',
                    )}
                >
                    <Link href={item.href}>
                        {ready ? 'Ver' : (item.action ?? 'Resolver')}
                        <span className="sr-only">: {item.title}</span>
                    </Link>
                </Button>
            )}
        </li>
    );
}
