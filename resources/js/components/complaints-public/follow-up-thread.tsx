import Pagination from '@/components/humetria/pagination';
import { describeDate } from '@/lib/calendar-date';
import { senderLabel } from '@/lib/complaints/follow-up';
import { cn } from '@/lib/utils';
import type { FollowUp } from '@/types';

/** The messages between the person and the handlers, the newest first, and a page at a time. */
export default function FollowUpThread({
    entries,
    processing,
    onPage,
}: {
    entries: FollowUp['entries'];
    processing: boolean;
    onPage: (page: number) => void;
}) {
    if (entries.total === 0) {
        return (
            <p className="text-muted-foreground">Todavía no hay mensajes.</p>
        );
    }

    return (
        <section aria-labelledby="messages" className="flex flex-col gap-3">
            <h2 id="messages" className="text-card-title">
                Mensajes
            </h2>
            <ol className="flex flex-col gap-3">
                {entries.data.map((entry, index) => (
                    <li
                        key={`${entries.current_page}-${index}`}
                        className={cn(
                            'rounded-xl border px-4 py-3',
                            entry.from === 'reporter' ? 'bg-accent' : 'bg-card',
                        )}
                    >
                        <p className="text-caption text-muted-foreground">
                            {senderLabel(entry.from)}
                            {entry.day === null
                                ? ''
                                : ` · ${describeDate(entry.day) ?? entry.day}`}
                        </p>
                        <p className="whitespace-pre-line">{entry.text}</p>
                    </li>
                ))}
            </ol>
            <Pagination
                label="Páginas de mensajes"
                page={entries}
                onPage={onPage}
                busy={processing}
                previous="Ver más recientes"
                next="Ver más antiguos"
                pinned={false}
                portal
            />
        </section>
    );
}
