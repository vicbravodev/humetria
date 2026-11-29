import type { ExternalAlternative } from '@/types';
import Notice from '@/components/humetria/notice';

/** The channel is paused (board V4-Quejas-Seguimiento): no new complaints for now, the ones in course still open, and the other way. */
export default function FollowUpPaused({
    alternative,
}: {
    alternative: ExternalAlternative;
}) {
    return (
        <Notice size="portal" aria-labelledby="paused">
            <h2 id="paused" className="font-semibold">
                El canal está en pausa
            </h2>
            <p>
                La empresa pausó por un momento la recepción de quejas nuevas.
                Si ya presentó una, puede seguir viéndola con su referencia.
            </p>
            <p>
                Puede acudir también a la {alternative.name}. {alternative.note}{' '}
                {alternative.email} · {alternative.phone}
            </p>
        </Notice>
    );
}
