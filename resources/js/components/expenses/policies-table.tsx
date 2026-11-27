import { Plus } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import PoliciesEmpty from '@/components/expenses/policies-empty';
import PolicyRow from '@/components/expenses/policy-row';
import PolicySheet from '@/components/expenses/policy-sheet';
import { Button } from '@/components/ui/button';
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
    const [adding, setAdding] = useState(false);

    return (
        <section aria-label="Políticas" className="grid gap-4">
            <div className="flex justify-end">
                <Button
                    onClick={() => setAdding(true)}
                    className="max-sm:h-11 max-sm:w-full"
                >
                    <Plus />
                    Nueva política
                </Button>
                <PolicySheet
                    open={adding}
                    onOpenChange={setAdding}
                    policy={null}
                    categories={categories}
                />
            </div>
            {policies.total === 0 ? (
                <PoliciesEmpty />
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
                                <TableHead>Topes por partida</TableHead>
                                <TableHead>Sin factura</TableHead>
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
