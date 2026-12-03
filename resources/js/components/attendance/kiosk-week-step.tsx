import KioskWeekAnswer from '@/components/attendance/kiosk-week-answer';
import KioskWeekDays from '@/components/attendance/kiosk-week-days';
import WeekTotal from '@/components/attendance/week-total';
import Notice from '@/components/humetria/notice';
import Quote from '@/components/humetria/quote';
import SegmentedControl from '@/components/humetria/segmented-control';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { KioskWeek, Which } from '@/lib/attendance/kiosk-badge';
import { weekDetail } from '@/lib/attendance/kiosk-flow';
import { statusText, weekTitle } from '@/lib/attendance/week-text';

const TONES: Record<string, 'warning' | 'success' | 'destructive'> = {
    pending: 'warning',
    confirmed: 'success',
    disputed: 'destructive',
};

const WEEKS: { value: Which; label: string }[] = [
    { value: 'previous', label: 'Semana pasada' },
    { value: 'current', label: 'Esta semana' },
];

/**
 * «Mi semana» at the tablet (criterios 5.2 and 8.1): the week under way or the last one over, where it stands, its total and
 * days, and the person's answer. Each change of week, confirmation or objection spends the ticket of this visit.
 */
export default function KioskWeekStep({
    week,
    refusal,
    reason,
    busy,
    idle,
    onWhich,
    onReason,
    onConfirm,
    onDispute,
    onLeave,
}: {
    week: KioskWeek;
    refusal: string | null;
    reason: string;
    busy: boolean;
    idle: string | null;
    onWhich: (which: Which) => void;
    onReason: (reason: string) => void;
    onConfirm: () => void;
    onDispute: () => void;
    onLeave: () => void;
}) {
    const { label } = statusText(week);

    return (
        <div className="mx-auto flex w-full max-w-2xl flex-col gap-5">
            <div className="flex flex-col gap-1.5">
                <p className="text-base font-medium text-primary">
                    {week.name}
                </p>
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-title-portal">Su semana</h1>
                    <Badge variant={TONES[week.status] ?? 'secondary'}>
                        {label}
                    </Badge>
                </div>
                <p className="text-lg text-muted-foreground">
                    {weekTitle(week.week.start, week.week.end)}
                </p>
                <p role="status" className="text-base text-muted-foreground">
                    {weekDetail(week)}
                </p>
            </div>
            <SegmentedControl
                label="Qué semana ver"
                options={WEEKS}
                value={week.which}
                onChange={(which) => !busy && onWhich(which)}
            />
            {week.disputeReason !== null && <Quote>{week.disputeReason}</Quote>}
            {week.resolution !== null && (
                <Notice tone="info" size="portal">
                    <span className="font-medium">Respuesta de RH: </span>
                    {week.resolution}
                </Notice>
            )}
            {refusal !== null && (
                <Notice tone="warning" size="portal">
                    {refusal}
                </Notice>
            )}
            <WeekTotal week={week} />
            <KioskWeekDays days={week.days} />
            {(week.status === 'pending' || week.canDispute) && (
                // Always on the screen, a line above it, while the days scroll under it (like the agreement's actions).
                <div
                    data-kiosk-week-answer
                    className="sticky bottom-0 z-10 border-t bg-background pt-4 pb-3"
                >
                    <KioskWeekAnswer
                        key={`${week.which}-${week.status}`}
                        week={week}
                        reason={reason}
                        busy={busy}
                        onReason={onReason}
                        onConfirm={onConfirm}
                        onDispute={onDispute}
                    />
                </div>
            )}
            <Button
                variant="ghost"
                size="lg"
                className="h-14 text-lead"
                onClick={onLeave}
            >
                Terminar
            </Button>
            {idle !== null && (
                <p className="text-center text-base text-muted-foreground tabular-nums">
                    {idle}
                </p>
            )}
        </div>
    );
}
