import MyRecord from '@/components/attendance/my-record';
import WeekDays from '@/components/attendance/week-days';
import WeekHeading from '@/components/attendance/week-heading';
import WeekNav from '@/components/attendance/week-nav';
import WeekRequests from '@/components/attendance/week-requests';
import WeekPortalTotal from '@/components/attendance/week-portal-total';
import WeekUncoveredDays from '@/components/attendance/week-uncovered-days';
import type { RecordOffer } from '@/lib/attendance/my-record';
import type { WeekView } from '@/lib/attendance/week';
import { statusText } from '@/lib/attendance/week-text';

/**
 * The week the signature opened (board 5): where it stands beside the title, the bar of the week, the total, the days they
 * still have to cover, the days folded (a confirmed week says when under them), and what the person asked RH. Deciding goes
 * at the foot.
 */
export default function WeekRead({
    week,
    record,
    onAsk,
}: {
    week: WeekView;
    /** «Mi registro»: where the person downloads their record. */
    record: RecordOffer;
    /** Opens the correction of a day. */
    onAsk: (date: string) => void;
}) {
    return (
        <>
            <WeekHeading week={week} />
            <WeekNav
                start={week.week.start}
                end={week.week.end}
                previousUrl={week.previousUrl}
                nextUrl={week.nextUrl}
            />
            <MyRecord offer={record} />
            <WeekPortalTotal week={week} />
            <WeekUncoveredDays dates={week.uncoveredDays} onAsk={onAsk} />
            <WeekDays days={week.days} requests={week.requests} onAsk={onAsk} />
            {week.status === 'confirmed' && (
                <p role="status" className="text-muted-foreground">
                    {statusText(week).detail}
                </p>
            )}
            <WeekRequests requests={week.requests} />
        </>
    );
}
