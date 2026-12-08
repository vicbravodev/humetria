import { RotateCw, WifiOff } from 'lucide-react';
import { useState } from 'react';
import DayStatusCard from '@/components/attendance/day-status-card';
import OfflineFrame from '@/components/attendance/offline-frame';
import PunchEveryStep from '@/components/attendance/punch-every-step';
import PunchOfflineNotes from '@/components/attendance/punch-offline-notes';
import PunchOfflineScreen from '@/components/attendance/punch-offline-screen';
import PunchScanFirst from '@/components/attendance/punch-scan-first';
import Notice from '@/components/humetria/notice';
import PersonHeading from '@/components/humetria/person-heading';
import { Button } from '@/components/ui/button';
import { useNow } from '@/hooks/use-now';
import { useOfflineFlow } from '@/hooks/use-offline-flow';
import type { MarkType } from '@/lib/attendance/next-step';
import { freshStep, offlineSteps } from '@/lib/attendance/punch-offline';
import { dayStatus, needsScanFirst } from '@/lib/attendance/punch-view';

/**
 * Marcar in the shell of the installed app, what the phone opens with no network (the icon opens it), board 4: that there is
 * no internet, where the day stood when the phone last knew it, the step that helps now and every other one a tap away (punch-every-step; a mark the policy asks the code of the screen for opens the reader
 * first, as Marcar does with a connection), the marks that wait and the way to try again with internet. No person is named: nothing of anyone is in the shell's page.
 */
export default function OfflinePunch({
    company,
    queue,
}: {
    company: string;
    queue: {
        slug: string;
        punchUrl: string;
        deliverUrl: string;
        ticketsUrl: string;
        homeUrl: string;
    };
}) {
    const flow = useOfflineFlow(queue);
    // What the phone knew grows old while the shell stays open: a minute is close enough to the 16 hours.
    const now = useNow(60_000);
    const [scanning, setScanning] = useState<MarkType | null>(null);
    // The marks that ask for the code are the policy's, kept in the phone with the tickets: none known, none asked.
    const qrTypes = flow.tickets.context?.qrTypes ?? [];
    // Where the day stood when the phone last knew it, only while that still says something of now (board 4).
    const known = freshStep(flow.tickets.lastStep, now);
    const start = (type: MarkType) =>
        needsScanFirst(qrTypes, type, false)
            ? setScanning(type)
            : flow.start(type, null);

    if (flow.view !== null) {
        return (
            <PunchOfflineScreen
                company={company}
                slug={queue.slug}
                flow={flow}
                prepareUrl={queue.homeUrl}
            />
        );
    }

    return (
        <OfflineFrame
            company={company}
            actions={
                <PunchEveryStep
                    steps={offlineSteps(flow.tickets.lastStep, now)}
                    onMark={start}
                />
            }
        >
            <div className="flex w-full max-w-md flex-col gap-4">
                <PersonHeading title="Marcar su jornada" />
                <Notice size="portal" icon={WifiOff}>
                    <b>Sin internet.</b> La marca se guarda en este teléfono y
                    se entrega al volver la conexión.
                </Notice>
                {known !== null && (
                    <DayStatusCard status={dayStatus(known.next, null)} />
                )}
                <PunchOfflineNotes flow={flow} correction={null} />
                <Button asChild variant="link" className="h-11 text-base">
                    <a href={queue.punchUrl}>
                        <RotateCw aria-hidden />
                        Reintentar con internet
                    </a>
                </Button>
            </div>
            {scanning !== null && (
                <PunchScanFirst
                    type={scanning}
                    slug={queue.slug}
                    onRead={(code, type) => {
                        setScanning(null);
                        flow.start(type, code);
                    }}
                    onClose={() => setScanning(null)}
                />
            )}
        </OfflineFrame>
    );
}
