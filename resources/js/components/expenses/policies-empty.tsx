import { Scale } from 'lucide-react';
import PolicyAdd from '@/components/expenses/policy-add';
import EmptyState from '@/components/humetria/empty-state';
import type { ExpensePolicyCategory } from '@/types';

/** No policies yet: without one, no expense has a cap. The next step is the same «Nueva política» of the header. */
export default function PoliciesEmpty({
    categories,
}: {
    categories: ExpensePolicyCategory[];
}) {
    return (
        <EmptyState
            icon={Scale}
            title="Aún no hay políticas"
            action={<PolicyAdd categories={categories} />}
        >
            Sin una política, ningún gasto tiene tope. Empieza con una para toda
            la empresa y agrega otras para un grupo de personal o un nivel de
            puesto.
        </EmptyState>
    );
}
