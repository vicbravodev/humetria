import DocumentRow from '@/components/onboarding/document-row';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { OnboardingDocumentRow } from '@/types';

/** The documents of a file, in the order of the catalog. */
export default function DocumentTable({
    documents,
    person,
    canReview,
}: {
    documents: OnboardingDocumentRow[];
    person: string;
    canReview: boolean;
}) {
    return (
        <StackedTable>
            <TableCaption className="sr-only">Documentos</TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Documento</TableHead>
                    <TableHead>Estado</TableHead>
                    <TableHead className="w-0">
                        <span className="sr-only">Revisión</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {documents.map((document) => (
                    <DocumentRow
                        key={document.id}
                        document={document}
                        person={person}
                        canReview={canReview}
                    />
                ))}
            </TableBody>
        </StackedTable>
    );
}
