import { Scale } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';

/** No policies yet: without one, no expense has a cap. */
export default function PoliciesEmpty() {
    return (
        <EmptyState icon={Scale} title="Aún no hay políticas">
            Sin una política, ningún gasto tiene tope. Empieza con una para toda
            la empresa y agrega otras para un grupo de personal o un nivel de
            puesto.
        </EmptyState>
    );
}
