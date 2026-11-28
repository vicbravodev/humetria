import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    CircleX,
    Clock,
    Eye,
    LogOut,
    Mail,
    TriangleAlert,
    UserCheck,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import ChooseBox from '@/components/humetria/choose-box';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import ApplicationScore from '@/components/recruitment/application-score';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { ageText } from '@/lib/recruitment/pipeline';
import { cn } from '@/lib/utils';
import { show } from '@/routes/tenant/recruitment/candidates';
import type {
    PipelineCard,
    PipelineNextIcon,
    RecruitmentStageType,
} from '@/types';

const ICONS: Record<PipelineNextIcon, LucideIcon> = {
    review: Eye,
    calendar: CalendarDays,
    check: Check,
    clock: Clock,
    alert: TriangleAlert,
    mail: Mail,
    hired: UserCheck,
    rejected: CircleX,
    withdrawn: LogOut,
};

/** What a person can do with the card, and whether it is chosen: none of it for whoever only sees the board. */
export type CardActions = {
    menu: RowMenuItem[];
    chosen: boolean;
    onChoose: ((chosen: boolean) => void) | null;
};

/**
 * One application in its lane: the name, which opens the candidate's page, and where it came from, its next step, the bar of what the AI says it meets or of
 * the scorecards in, the warning when it failed a knockout question, and a foot with the tick to choose it, its days in the
 * stage (highlighted once late) and «Mover a…».
 */
export default function ApplicationCard({
    card,
    laneType,
    actions,
}: {
    card: PipelineCard;
    laneType: RecruitmentStageType;
    actions: CardActions;
}) {
    const tenantSlug = useTenantSlug();
    const NextIcon = ICONS[card.next.icon];

    return (
        <article
            aria-label={card.name}
            className={cn(
                'flex flex-col gap-3.5 rounded-xl border bg-card px-4 pt-4 pb-3.5 shadow-xs',
                actions.chosen && 'border-primary ring-1 ring-primary',
            )}
        >
            <div className="min-w-0">
                <Link
                    href={show.url(
                        { tenant: tenantSlug, candidate: card.candidateId },
                        { query: { application: card.id } },
                    )}
                    className="relative text-[15px] leading-5 font-semibold [overflow-wrap:anywhere] underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-3.5 after:content-[''] hover:underline"
                >
                    {card.name}
                </Link>
                <p className="mt-0.5 text-[13px] leading-[18px] text-muted-foreground">
                    {card.source}
                </p>
            </div>
            <p className="flex items-start gap-2 text-sm leading-5">
                <NextIcon
                    aria-hidden
                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                />
                <span>{card.next.text}</span>
            </p>
            {card.score !== null && <ApplicationScore score={card.score} />}
            {card.knockout && (
                <div className="min-w-0">
                    <Badge
                        variant="warning"
                        className="h-auto max-w-full text-left whitespace-normal"
                    >
                        No cumple un indispensable
                    </Badge>
                </div>
            )}
            <div className="-mx-4 -mb-3.5 flex items-center gap-1.5 border-t py-1 pr-2 pl-1">
                {actions.onChoose === null ? (
                    <span className="size-11" aria-hidden />
                ) : (
                    <ChooseBox
                        checked={actions.chosen}
                        onChange={actions.onChoose}
                        name={`Elegir a ${card.name}`}
                    />
                )}
                <span
                    className={cn(
                        'flex-1 text-[13px] text-muted-foreground tabular-nums',
                        card.late && 'font-semibold text-warning-foreground',
                    )}
                >
                    {ageText(card, laneType)}
                </span>
                {actions.menu.length > 0 && (
                    <RowMenu
                        label={`Acciones de ${card.name}`}
                        items={actions.menu}
                    />
                )}
            </div>
        </article>
    );
}
