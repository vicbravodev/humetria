import { Filter } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';

/** A sum with nothing to read yet: no value chosen, or none of its applications with results. */
export default function PoolEmpty({ value }: { value: string | null }) {
    return value === null ? (
        <EmptyState icon={Filter} title="Elige un campo y un valor">
            Por ejemplo, Instructor y uno de sus nombres: se suman las
            aplicaciones con ese valor.
        </EmptyState>
    ) : (
        <EmptyState icon={Filter} title="Ninguna aplicación con resultados">
            Ninguna aplicación con «{value}» tiene resultados todavía.
        </EmptyState>
    );
}
