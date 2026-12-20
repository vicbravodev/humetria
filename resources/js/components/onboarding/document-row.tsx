import DocumentRowActions from '@/components/onboarding/document-row-actions';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import {
    DOCUMENT_STATUS,
    rejectionText,
    uploadedText,
} from '@/lib/hiring/onboarding-files';
import type { CurpReading, OnboardingDocumentRow } from '@/types';

/** What is said under a document's name: the file handed in and when, RH's reason, or what is still owed. */
function detail(document: OnboardingDocumentRow): string {
    if (document.rejection !== null) {
        return rejectionText(document.rejection);
    }

    if (document.fileName === null) {
        return document.required
            ? 'Aún no lo entrega'
            : 'Opcional: aún no lo entrega';
    }

    return document.uploadedAt === null
        ? document.fileName
        : `${document.fileName} · subido ${uploadedText(document.uploadedAt)}`;
}

/** One document of the file: its state and, for whoever reviews them, what can be done with it. */
export default function DocumentRow({
    document,
    person,
    canReview,
    reading,
}: {
    document: OnboardingDocumentRow;
    person: string;
    canReview: boolean;
    /** What its PDF says of the CURP, when it is the «CURP» document. */
    reading: CurpReading | null;
}) {
    const status = DOCUMENT_STATUS[document.status];

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex min-w-0 flex-col md:min-w-60">
                    <span className="font-medium">{document.name}</span>
                    <span className="text-sm text-muted-foreground">
                        {detail(document)}
                    </span>
                </span>
            </TableCell>
            <TableCell>
                <Badge variant={status.variant}>{status.label}</Badge>
            </TableCell>
            <TableCell className="text-right">
                <span className="inline-flex flex-wrap justify-end gap-2 md:flex-nowrap md:whitespace-nowrap">
                    {canReview && (
                        <DocumentRowActions
                            document={document}
                            person={person}
                            reading={reading}
                        />
                    )}
                </span>
            </TableCell>
        </TableRow>
    );
}
