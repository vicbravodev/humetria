import { useState } from 'react';
import type { ReactNode } from 'react';
import DayCorrectionSheet from '@/components/attendance/day-correction-sheet';
import WorkerFrame from '@/components/worker-frame';
import PunchFeedback from '@/components/attendance/punch-feedback';
import WeekActions from '@/components/attendance/week-actions';
import WeekDisputeSheet from '@/components/attendance/week-dispute-sheet';
import WeekGate from '@/components/attendance/week-gate';
import WeekQueue from '@/components/attendance/week-queue';
import WeekRead from '@/components/attendance/week-read';
import type { useWeek } from '@/hooks/use-week';
import { weekAsk } from '@/lib/attendance/day-ask';
import type { DayAsk } from '@/lib/attendance/day-ask';
import { weekActions, weekFeedback } from '@/lib/attendance/week-text';

import type { RecordOffer } from '@/lib/attendance/my-record';
/**
 * «Mi semana» (hallazgos 17, 21 y 22). Before the device verifies the person, a state screen centered with the way to open
 * it; after, the week, with «Confirmar mi semana» and «No estoy de acuerdo» in a short foot; a confirmed week keeps only «No estoy
 * de acuerdo». With the portal's
 * bar it is its tab Mi semana; without it, «Atrás» goes back to Marcar. A
 * correction and a dispute are asked in a sheet from the bottom, one at a time.
 */
export default function WeekScreen({
    company,
    punchUrl,
    record,
    state,
    bar,
}: {
    company: string;
    punchUrl: string;
    record: RecordOffer;
    state: ReturnType<typeof useWeek>;
    /** The portal's bar, for a person this phone knows. */
    bar?: ReactNode;
}) {
    const [asking, setAsking] = useState<DayAsk | null>(null);
    const [disputing, setDisputing] = useState(false);
    const { week, working } = state;
    const disputeUrl = week?.disputeUrl ?? null;
    const actions = weekActions(week, false);
    // A confirmed week keeps «No estoy de acuerdo» (board 5: it stays as before); only «Confirmar» goes.
    const foot = actions.length > 0;

    return (
        <WorkerFrame
            company={company}
            {...(bar === undefined ? { back: punchUrl } : { bar })}
            centered={week === null}
            actions={
                foot ? (
                    <WeekActions
                        week={week}
                        working={working}
                        queued={state.queue.pending}
                        onRead={() => void state.read()}
                        onConfirm={(url) => void state.confirm(url)}
                        onDispute={() => setDisputing(true)}
                    />
                ) : undefined
            }
        >
            <div className="flex w-full max-w-md flex-col items-center gap-4">
                <WeekQueue
                    pending={state.queue.pending}
                    notices={state.queue.notices}
                />
                {week === null ? (
                    <WeekGate />
                ) : (
                    <div className="flex w-full flex-col gap-4">
                        <WeekRead
                            week={week}
                            record={record}
                            onAsk={(date) => setAsking(weekAsk(week, date))}
                        />
                        {actions.some((action) => action !== 'read') && (
                            <p className="text-base text-muted-foreground">
                                Su respuesta queda en un acta con su semana tal
                                como la lee.
                            </p>
                        )}
                    </div>
                )}
                <div className="w-full empty:hidden">
                    <PunchFeedback
                        feedback={weekFeedback(state.error, state.notice)}
                    />
                </div>
            </div>
            <DayCorrectionSheet
                ask={asking}
                working={working !== null}
                onSend={(draft) =>
                    void state.correct(draft).then((sent) => {
                        if (sent) {
                            setAsking(null);
                        }
                    })
                }
                onClose={() => setAsking(null)}
            />
            <WeekDisputeSheet
                open={disputing && disputeUrl !== null}
                working={working !== null}
                onSend={(reason) =>
                    disputeUrl !== null &&
                    void state.dispute(disputeUrl, reason).then((done) => {
                        if (done) {
                            setDisputing(false);
                        }
                    })
                }
                onClose={() => setDisputing(false)}
            />
        </WorkerFrame>
    );
}
