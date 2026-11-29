import OpenNowCard from '@/components/surveys/list/open-now-card';
import type { OpenNowCard as Card } from '@/types';

/** «Abiertas ahora»: the applications taking answers, the next to close first. Nothing when none is open. */
export default function OpenNow({ cards }: { cards: Card[] }) {
    if (cards.length === 0) {
        return null;
    }

    return (
        <section className="flex flex-col gap-4" aria-labelledby="abiertas">
            <h2 id="abiertas" className="text-lg font-semibold">
                Abiertas ahora
            </h2>
            <div className="grid gap-4 lg:grid-cols-2">
                {cards.map((card) => (
                    <OpenNowCard key={card.id} card={card} />
                ))}
            </div>
        </section>
    );
}
