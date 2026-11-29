import { Link } from '@inertiajs/react';
import HumiCardFrame from '@/components/assistant/humi-card-frame';
import type { StatusState, ToolCard } from '@/lib/assistant/tool-cards';
import { Badge } from '@/components/ui/badge';

/** The state of a norm as a Badge (Badge.md): up to date done well, in progress live, pending a look, the rest still. */
const VARIANT: Record<
    StatusState,
    'success' | 'default' | 'warning' | 'secondary'
> = {
    up_to_date: 'success',
    in_progress: 'default',
    pending: 'warning',
    not_applicable: 'secondary',
};

/** Where each norm stands: its name, its state in words and color, and the counts behind it. */
export default function HumiStatusCard({
    card,
}: {
    card: Extract<ToolCard, { render: 'status_list' }>;
}) {
    return (
        <HumiCardFrame title={card.title} note={card.note} link={card.link}>
            <ul className="flex flex-col gap-3">
                {card.rows.map((row) => (
                    <li key={row.key} className="flex flex-col gap-0.5">
                        <div className="flex items-center justify-between gap-3">
                            {row.link === null ? (
                                <span className="font-medium">{row.label}</span>
                            ) : (
                                <Link
                                    href={row.link}
                                    className="font-medium hover:underline"
                                >
                                    {row.label}
                                </Link>
                            )}
                            <Badge variant={VARIANT[row.state]}>
                                {row.stateLabel}
                            </Badge>
                        </div>
                        <span className="text-sm text-muted-foreground">
                            {row.summary}
                        </span>
                    </li>
                ))}
            </ul>
        </HumiCardFrame>
    );
}
