import ReviewLineRow from '@/components/expenses/review-line-row';
import type { ReviewExpenseLine } from '@/types';

/** The receipts of what was spent, each a row to open in the detail beside it (lienzo Revisión). */
export default function ReviewLines({
    lines,
    selectedId,
    onSelect,
}: {
    lines: ReviewExpenseLine[];
    selectedId: string | null;
    onSelect: (id: string) => void;
}) {
    return (
        <section
            aria-labelledby="review-lines"
            className="@container flex flex-col gap-2.5"
        >
            <h2 id="review-lines" className="text-lg font-semibold">
                Comprobantes{' '}
                <span className="font-normal text-muted-foreground">
                    · {lines.length}
                </span>
            </h2>
            <ul className="flex flex-col gap-2.5">
                {lines.map((line) => (
                    <li key={line.id}>
                        <ReviewLineRow
                            line={line}
                            selected={line.id === selectedId}
                            onSelect={() => onSelect(line.id)}
                        />
                    </li>
                ))}
            </ul>
        </section>
    );
}
