import Switch from '@/components/humetria/switch';
import { TOPIC_COPY } from '@/lib/notice-topics';
import type { NoticeTopicRow as Row } from '@/types';

/** Whether the person may mute the topic: a switch, a locked «No» with its reason, or the candidate's own box. */
export default function NoticeTopicMute({
    row,
    onChange,
}: {
    row: Row;
    onChange: (personCanMute: boolean) => void;
}) {
    const reason = TOPIC_COPY[row.topic].lockedReason;
    const reasonId = `notice-topic-${row.topic}-locked`;

    if (row.topic === 'recruitment') {
        return (
            <span className="text-caption text-muted-foreground">
                <span className="md:hidden">La persona puede apagarlo: </span>
                Lo decide cada candidato con su casilla
            </span>
        );
    }

    return (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span className="text-muted-foreground md:hidden">
                La persona puede apagarlo:
            </span>
            <Switch
                checked={row.personMayMute && row.personCanMute}
                disabled={!row.personMayMute}
                onClick={() => onChange(!row.personCanMute)}
                aria-label={`La persona puede apagarlo: ${row.label}`}
                aria-describedby={reason === null ? undefined : reasonId}
            />
            <span
                className={
                    row.personMayMute && row.personCanMute
                        ? 'font-medium text-primary'
                        : 'text-muted-foreground'
                }
            >
                {row.personMayMute && row.personCanMute ? 'Sí' : 'No'}
            </span>
            {reason !== null && (
                <span
                    id={reasonId}
                    className="basis-full text-caption text-muted-foreground"
                >
                    {reason}
                </span>
            )}
        </div>
    );
}
