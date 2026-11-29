import type { LucideIcon } from 'lucide-react';
import { peopleText } from '@/lib/evaluation';

/** One channel the draft reaches people through, with how many it reaches. */
export default function ContactChannelRow({
    icon: Icon,
    label,
    people,
}: {
    icon: LucideIcon;
    label: string;
    people: number;
}) {
    return (
        <div className="flex min-h-13 items-center gap-3 rounded-lg border px-3.5 py-2.5">
            <Icon aria-hidden="true" className="size-5 text-muted-foreground" />
            <span className="flex flex-col">
                <span className="text-sm font-medium">{label}</span>
                <span className="text-caption text-muted-foreground">
                    {peopleText(people)}
                </span>
            </span>
        </div>
    );
}
