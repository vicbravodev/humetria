import { CircleCheck } from 'lucide-react';
import Notice from '@/components/humetria/notice';

/** What stays once the person confirmed: the day they did (criterio C-53). */
export default function PortalConfirmed({ on }: { on: string | null }) {
    return (
        <Notice tone="info" size="portal" icon={CircleCheck}>
            Usted confirmó el {on} que leyó esta política.
        </Notice>
    );
}
