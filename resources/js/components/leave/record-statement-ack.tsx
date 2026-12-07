import FolioText from '@/components/humetria/folio-text';
import { Badge } from '@/components/ui/badge';
import { dateSpan } from '@/lib/leave/format';

/**
 * Whether the person received a statement, as their record shows it: a short badge, and under it when and how (the level
 * and folio of its acta, or «Confirmación sin firma») and, with an acta, the link to print it. The long label wraps on a phone instead
 * of living in the badge.
 */
export default function RecordStatementAck({
    acknowledgedOn,
    ackLabel,
    actaUrl,
}: {
    acknowledgedOn: string | null;
    ackLabel: string | null;
    actaUrl: string | null;
}) {
    if (acknowledgedOn === null) {
        return <Badge variant="warning">Sin acuse</Badge>;
    }

    return (
        <div className="flex max-w-[60%] shrink-0 flex-col items-end gap-0.5 text-right">
            <Badge variant="success">Recibida</Badge>
            <span className="text-caption text-muted-foreground">
                <FolioText
                    text={[dateSpan(acknowledgedOn, acknowledgedOn), ackLabel]
                        .filter((part) => part !== null)
                        .join(' · ')}
                />
                {actaUrl !== null && (
                    <>
                        {' · '}
                        <a
                            className="touch-hit rounded-sm whitespace-nowrap text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            href={actaUrl}
                            target="_blank"
                            rel="noreferrer"
                        >
                            Ver el acta
                        </a>
                    </>
                )}
            </span>
        </div>
    );
}
