import FolioText from '@/components/humetria/folio-text';
import ActaLink from '@/components/telework/acta-link';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';

/**
 * A confirmation given, as the follow-up of the policy shows it: a short badge, and under it how (an acta's level and folio,
 * or the channel) and the day, which wrap on a phone instead of squeezing the name; with an acta, the link to print it.
 */
export default function AckConfirmed({
    label,
    on,
    actaUrl,
}: {
    label: string | null;
    on: string | null;
    actaUrl: string | null;
}) {
    const day = describeDate(on ?? '') ?? on;

    return (
        <div className="flex max-w-[60%] shrink-0 flex-col items-end gap-0.5 text-right">
            <Badge variant="success">Confirmó</Badge>
            <span className="text-caption text-muted-foreground">
                <FolioText
                    text={[label, day]
                        .filter((part) => part !== null)
                        .join(' · ')}
                />
                {actaUrl !== null && (
                    <>
                        {' · '}
                        <ActaLink url={actaUrl} />
                    </>
                )}
            </span>
        </div>
    );
}
