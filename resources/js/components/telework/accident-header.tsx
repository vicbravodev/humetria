import PageHeader from '@/components/humetria/page-header';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';
import { accidentBadge, shortDay } from '@/lib/telework/accident';
import type { AccidentNotice } from '@/types';
import Quote from '@/components/humetria/quote';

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
            <Quote
                by={`Escrito por ${notice.person} el ${describeDate(notice.writtenOn) ?? notice.writtenOn} · ocurrió el ${shortDay(notice.occurredOn)}`}
            >
                «{notice.description}»
            </Quote>
        </>
    );
}
