import PortalAttentionCard from '@/components/expenses/portal-attention-card';
import GroupHeading from '@/components/humetria/group-heading';
import type { PortalExpenseAttention } from '@/types';

/** «Necesita su atención»: what waits on the person, the most urgent first; nothing when nothing does. */
export default function PortalAttention({
    slug,
    today,
    items,
}: {
    slug: string;
    today: string;
    items: PortalExpenseAttention[];
}) {
    if (items.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="expense-attention" className="grid gap-3">
            <GroupHeading id="expense-attention">
                Necesita su atención
            </GroupHeading>
            <ul className="grid gap-3">
                {items.map((item) => (
                    <PortalAttentionCard
                        key={item.id}
                        slug={slug}
                        today={today}
                        item={item}
                    />
                ))}
            </ul>
        </section>
    );
}
