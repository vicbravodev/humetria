import Switch from '@/components/humetria/switch';
import NoticeTopicMute from '@/components/tenancy/notice-topic-mute';
import { TableCell, TableRow } from '@/components/ui/table';
import { mutedLabel, TOPIC_COPY, topicCost } from '@/lib/notice-topics';
import type { NoticeTopicRow as Row } from '@/types';

const stateClass = (on: boolean) =>
    on ? 'font-medium text-primary' : 'text-muted-foreground';

/** A topic of «Avisos»: what it sends, its WhatsApp switch, whether the person may mute it, its cost a month and how many muted it. */
export default function NoticeTopicRow({
    row,
    onChange,
}: {
    row: Row;
    onChange: (part: Partial<Row>) => void;
}) {
    return (
        <TableRow>
            <TableCell className="min-w-60 whitespace-normal max-md:w-full">
                <div className="font-medium">{row.label}</div>
                <div className="text-sm text-muted-foreground">
                    {TOPIC_COPY[row.topic].about}
                </div>
            </TableCell>
            <TableCell className="whitespace-normal">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span className="text-muted-foreground md:hidden">
                        WhatsApp:
                    </span>
                    <Switch
                        checked={row.whatsAppEnabled}
                        onClick={() =>
                            onChange({ whatsAppEnabled: !row.whatsAppEnabled })
                        }
                        aria-label={`WhatsApp: ${row.label}`}
                    />
                    <span className={stateClass(row.whatsAppEnabled)}>
                        {row.whatsAppEnabled ? 'Activo' : 'Apagado'}
                    </span>
                </div>
            </TableCell>
            <TableCell className="whitespace-normal md:max-w-50">
                <NoticeTopicMute
                    row={row}
                    onChange={(personCanMute) => onChange({ personCanMute })}
                />
            </TableCell>
            <TableCell className="ph-mask text-right tabular-nums">
                <span className="text-muted-foreground md:hidden">
                    Costo al mes:{' '}
                </span>
                {topicCost(row.monthlyCostMicros)}
                {row.monthlyCostMicros !== null && (
                    <span className="text-caption text-muted-foreground md:block">
                        {' '}
                        MXN al mes
                    </span>
                )}
            </TableCell>
            <TableCell className="ph-mask pr-6 text-right text-muted-foreground tabular-nums">
                <span className="md:hidden">Lo apagaron: </span>
                {mutedLabel(row)}
            </TableCell>
        </TableRow>
    );
}
