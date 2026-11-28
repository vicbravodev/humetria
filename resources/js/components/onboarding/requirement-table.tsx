import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import RequirementRow from '@/components/onboarding/requirement-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { DocumentRequirementRow, Paginated } from '@/types';

/** The catalog of documents, the ones still asked for first. */
export default function RequirementTable({
    requirements,
    canManage,
}: {
    requirements: Paginated<DocumentRequirementRow>;
    canManage: boolean;
}) {
    return (
        <div className="grid gap-4">
            <StackedTable>
                <TableCaption className="sr-only">
                    Documentos que se piden
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Documento</TableHead>
                        <TableHead className="w-32">Tipo</TableHead>
                        <TableHead className="w-32">Estado</TableHead>
                        <TableHead className="w-0">
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requirements.data.map((requirement) => (
                        <RequirementRow
                            key={requirement.id}
                            requirement={requirement}
                            canManage={canManage}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination
                page={requirements}
                label="Páginas de documentos"
                pinned={false}
            />
        </div>
    );
}
