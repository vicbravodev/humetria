import { Badge } from '@/components/ui/badge';
import type { WeekView } from '@/lib/attendance/week';
import { headingDetail } from '@/lib/attendance/week-portal';
import { statusText } from '@/lib/attendance/week-text';
import Notice from '@/components/humetria/notice';
import Quote from '@/components/humetria/quote';

const TONES: Record<string, 'warning' | 'success' | 'destructive'> = {
    pending: 'warning',
    confirmed: 'success',
    disputed: 'destructive',
};

/**
 * What the week says first (board 5): the title with where it stands beside it, why it cannot be confirmed yet or when it was
 * disputed, the person's reason when they said what is not right and RH's answer to it.
 */
export default function WeekHeading({ week }: { week: WeekView }) {
    const { label } = statusText(week);
    const detail = headingDetail(week);

    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center justify-between gap-3">
                <h1 className="text-title-portal">Su semana</h1>
                <Badge variant={TONES[week.status] ?? 'secondary'}>
                    {label}
                </Badge>
            </div>
            {detail !== null && (
                <p role="status" className="text-muted-foreground">
                    {detail}
                </p>
            )}
            {week.disputeReason !== null && (
                <Quote className="mt-1">{week.disputeReason}</Quote>
            )}
            {week.resolution !== null && (
                <Notice tone="info" size="portal">
                    <span className="font-medium">Respuesta de RH: </span>
                    {week.resolution}
                </Notice>
            )}
        </div>
    );
}
