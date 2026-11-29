import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import PortalAttentionProgress from '@/components/expenses/portal-attention-progress';
import { Badge } from '@/components/ui/badge';
import { attentionTitle, dueLabel } from '@/lib/expenses/portal';
import { shortSpan } from '@/lib/leave/format';
import { show } from '@/routes/portal/expenses/requests';
import type { PortalExpenseAttention } from '@/types';

/** One thing that waits on the person, the whole card the way to it: what to do, by when, and how far it is. */
export default function PortalAttentionCard({
    slug,
    today,
    item,
}: {
    slug: string;
    today: string;
    item: PortalExpenseAttention;
}) {
    const late = item.kind === 'overdue';

    return (
        <li className="min-w-0">
            <Link
                href={show.url({ tenant: slug, request: item.id })}
                className="flex items-center gap-3 card border-primary p-4 transition-colors duration-fast ease-out hover:bg-accent/50"
            >
                <span className="flex min-w-0 flex-1 flex-col gap-2.5">
                    <span className="flex flex-wrap items-center justify-between gap-2">
                        <span className="font-semibold">
                            {attentionTitle(item)}
                        </span>
                        {item.proofDueOn !== null &&
                            (item.kind === 'prove' || late) && (
                                <Badge
                                    variant={late ? 'destructive' : 'warning'}
                                >
                                    {dueLabel(today, item.proofDueOn)}
                                </Badge>
                            )}
                    </span>
                    <span className="truncate text-base text-muted-foreground">
                        {item.reason} · {shortSpan(item.startsOn, item.endsOn)}
                    </span>
                    <PortalAttentionProgress item={item} />
                </span>
                <ChevronRight
                    aria-hidden
                    className="size-5 shrink-0 text-muted-foreground"
                />
            </Link>
        </li>
    );
}
