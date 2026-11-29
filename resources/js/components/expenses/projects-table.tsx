import { FolderKanban, Plus } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import ProjectRow from '@/components/expenses/project-row';
import ProjectSheet from '@/components/expenses/project-sheet';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ExpenseProjectRow, Paginated } from '@/types';

/** The projects or clients a request may name, in use first; archived ones stay so the requests that named them keep them. */
export default function ProjectsTable({
    projects,
}: {
    projects: Paginated<ExpenseProjectRow>;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section aria-label="Proyectos y clientes" className="grid gap-4">
            <div className="flex justify-end">
                <Button
                    onClick={() => setAdding(true)}
                    className="max-sm:h-11 max-sm:w-full"
                >
                    <Plus />
                    Nuevo proyecto
                </Button>
                <ProjectSheet
                    open={adding}
                    onOpenChange={setAdding}
                    project={null}
                />
            </div>
            {projects.total === 0 ? (
                <EmptyState
                    icon={FolderKanban}
                    title="Aún no hay proyectos"
                    action={
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Nuevo proyecto
                        </Button>
                    }
                >
                    Agrega los proyectos o clientes a los que tu gente carga sus
                    gastos. Es opcional en cada solicitud.
                </EmptyState>
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Proyectos y clientes
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Proyecto o cliente</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {projects.data.map((project) => (
                                <ProjectRow
                                    key={project.id}
                                    project={project}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={projects}
                        label="Páginas de proyectos"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
