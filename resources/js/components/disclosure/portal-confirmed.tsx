import { CircleCheck } from 'lucide-react';
import Notice from '@/components/humetria/notice';

/** What stays once the person confirmed: the day they did and, signed, their acta (criterio C-53). */
export default function PortalConfirmed({
    on,
    actaUrl,
}: {
    on: string | null;
    actaUrl: string | null;
}) {
    return (
        <Notice tone="info" size="portal" icon={CircleCheck}>
            {actaUrl === null ? (
                <>Usted confirmó el {on} que leyó esta política.</>
            ) : (
                <>
                    Usted firmó esta política el {on}.{' '}
                    <a
                        href={actaUrl}
                        className="font-medium text-primary underline"
                    >
                        Ver mi acta
                    </a>
                </>
            )}
        </Notice>
    );
}
