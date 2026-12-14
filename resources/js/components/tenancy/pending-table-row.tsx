import { Link } from '@inertiajs/react';
import {
    Briefcase,
    Calendar,
    ClipboardList,
    Clock,
    Inbox,
    Laptop,
    MessageCircle,
    MessageSquareWarning,
    Receipt,
    ShieldCheck,
    UserPlus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { pendingToolLabel } from '@/lib/pending';
import { cn } from '@/lib/utils';
import type { PendingRow } from '@/types';

const ICONS: Record<string, LucideIcon> = {
    vacations: Calendar,
    expenses: Receipt,
    attendance: Clock,
    onboarding: UserPlus,
    signups: ClipboardList,
    recruitment: Briefcase,
    complaints: MessageSquareWarning,
    telework: Laptop,
    screenings: ShieldCheck,
    channels: MessageCircle,
};

/** A row of Pendientes: the tool with its icon, what waits, whose, since when and when it falls due, and the way to resolve it. */
export default function PendingTableRow({ row }: { row: PendingRow }) {
    const Icon = ICONS[row.tool] ?? Inbox;
    const tool = (
        <>
            <Icon aria-hidden className="size-3.5" />
            {pendingToolLabel(row.tool)}
        </>
    );

    return (
        <TableRow>
            {/* Between a tablet and a wide screen the sidebar leaves no room for the tool's own column: it goes above the title. */}
            <TableCell className="text-meta text-muted-foreground md:max-xl:hidden">
                <span className="inline-flex items-center gap-1.5">{tool}</span>
            </TableCell>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                <span className="hidden items-center gap-1.5 text-meta font-normal text-muted-foreground md:max-xl:flex">
                    {tool}
                </span>
                {row.title}
            </TableCell>
            {/* On a phone a row is a card: with no one named, the cell takes no place and «Desde» starts at its edge (important: StackedTable shows every cell). */}
            <TableCell
                className={cn(
                    'whitespace-normal',
                    row.subject === null &&
                        row.detail === null &&
                        'max-md:hidden!',
                )}
            >
                <span className="flex flex-col">
                    {row.subject !== null && <span>{row.subject}</span>}
                    {row.detail !== null && (
                        <span className="text-meta text-muted-foreground">
                            {row.detail}
                        </span>
                    )}
                </span>
            </TableCell>
            <TableCell className="text-muted-foreground">
                <span className="flex flex-col">
                    <span>{row.since}</span>
                    {row.dueOn !== null && (
                        <span className="text-meta">{row.dueOn}</span>
                    )}
                </span>
            </TableCell>
            <TableCell className="pr-6 text-right max-md:ms-auto">
                <Button variant="outline" size="sm" asChild>
                    <Link href={row.href}>{row.action}</Link>
                </Button>
            </TableCell>
        </TableRow>
    );
}
