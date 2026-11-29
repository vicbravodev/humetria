import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import PoliciesEmpty from '@/components/expenses/policies-empty';
import PolicyRow from '@/components/expenses/policy-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    ExpensePolicyCategory,
    ExpensePolicyRow,
    Paginated,
} from '@/types';

/** The policies of expenses of the company: the one of the whole company first, then those of a group or a grade. */
export default function PoliciesTable({
    policies,
    categories,
}: {
    policies: Paginated<ExpensePolicyRow>;
    categories: ExpensePolicyCategory[];
}) {
    return (
        <section aria-label="Políticas" className="grid gap-4">
            {policies.total === 0 ? (
                <PoliciesEmpty categories={categories} />
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Políticas
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Política</TableHead>
                                <TableHead>Aplica a</TableHead>
                                <TableHead>Topes por partida (MXN)</TableHead>
                                <TableHead className="pr-6 text-right">
                                    Sin factura (MXN)
                                </TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {policies.data.map((policy) => (
                                <PolicyRow
                                    key={policy.id}
                                    policy={policy}
                                    categories={categories}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={policies}
                        label="Páginas de políticas"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
