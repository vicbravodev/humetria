import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';
import { accidentBadge, shortDay } from '@/lib/telework/accident';
import type { AccidentNotice } from '@/types';

/** The top of an accident (board V3-Aviso): how long it waits, what it is, and what the person wrote, in their words. */
export default function AccidentHeader({ notice }: { notice: AccidentNotice }) {
    const badge = accidentBadge(notice);

    return (
        <>
            <PageHeader
                caption="Accidente o riesgo de trabajo · numeral 6.9"
                title={`${notice.person} avisó un accidente de trabajo`}
                status={<Badge variant={badge.tone}>{badge.text}</Badge>}
            />
            <blockquote className="flex flex-col gap-1.5 rounded-xl bg-muted px-5 py-4">
                <p className="text-lg whitespace-pre-line">
                    «{notice.description}»
                </p>
                <p className="text-sm text-muted-foreground">
                    Escrito por {notice.person} el{' '}
                    {describeDate(notice.writtenOn) ?? notice.writtenOn} ·
                    ocurrió el {shortDay(notice.occurredOn)}
                </p>
            </blockquote>
        </>
    );
}
