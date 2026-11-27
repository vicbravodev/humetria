import { Plus } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import CategoriesEmpty from '@/components/expenses/categories-empty';
import CategoryRow from '@/components/expenses/category-row';
import CategorySheet from '@/components/expenses/category-sheet';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ExpenseCategoryRow, Paginated } from '@/types';

/** The categories of expense of the company, in use first; archived ones stay so the lines that used them keep them. */
export default function CategoriesTable({
    categories,
}: {
    categories: Paginated<ExpenseCategoryRow>;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section aria-label="Categorías" className="grid gap-4">
            <div className="flex justify-end">
                <Button
                    onClick={() => setAdding(true)}
                    className="max-sm:h-11 max-sm:w-full"
                >
                    <Plus />
                    Nueva categoría
                </Button>
                <CategorySheet
                    open={adding}
                    onOpenChange={setAdding}
                    category={null}
                />
            </div>
            {categories.total === 0 ? (
                <CategoriesEmpty />
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Categorías
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Categoría</TableHead>
                                <TableHead>Claves del SAT</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {categories.data.map((category) => (
                                <CategoryRow
                                    key={category.id}
                                    category={category}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={categories}
                        label="Páginas de categorías"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
