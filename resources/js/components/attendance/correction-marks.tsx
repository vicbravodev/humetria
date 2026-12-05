import CorrectionMarkRow from '@/components/attendance/correction-mark-row';
import type { Approvals } from '@/lib/attendance/correction-day';
import type { CorrectionDetail } from '@/types';

/** Each mark the day asks, what it has, what is asked and its decision; without one for whoever only views. */
export default function CorrectionMarks({
    detail,
    approvals,
    misfit,
    onChange,
}: {
    detail: CorrectionDetail;
    approvals: Approvals;
    /** The request whose mark does not fit with the rest; null with none. */
    misfit: string | null;
    onChange: ((approvals: Approvals) => void) | null;
}) {
    return (
        <section
            aria-labelledby="marcas-pedidas"
            className="overflow-hidden card"
        >
            <h3 id="marcas-pedidas" className="sr-only">
                Marcas pedidas
            </h3>
            <div
                aria-hidden
                className="hidden min-h-11 grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_14rem] items-center gap-4 bg-muted px-5 text-caption text-muted-foreground @2xl:grid"
            >
                <span>Marca</span>
                <span>Está</span>
                <span>Pide</span>
                <span>{onChange === null ? '' : 'Decisión'}</span>
            </div>
            <ul className="divide-y @2xl:border-t">
                {detail.items.map((item) => (
                    <CorrectionMarkRow
                        key={item.id}
                        item={item}
                        misfit={item.id === misfit}
                        approved={approvals[item.id] === true}
                        onChange={
                            onChange === null
                                ? null
                                : (approved) =>
                                      onChange({
                                          ...approvals,
                                          [item.id]: approved,
                                      })
                        }
                    />
                ))}
            </ul>
        </section>
    );
}
