import { Form } from '@inertiajs/react';
import { useState } from 'react';
import DocumentRejectDialog from '@/components/onboarding/document-reject-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { DOCUMENT_STATUS, uploadedText } from '@/lib/hiring/onboarding-files';
import {
    accept,
    file as documentFile,
} from '@/routes/tenant/onboarding/documents';
import type { OnboardingDocumentRow } from '@/types';

/** What is said under a document's name: the file handed in and when, RH's reason, or what is still owed. */
function detail(document: OnboardingDocumentRow): string {
    if (document.rejection !== null) {
        return [document.rejection.reason, document.rejection.note]
            .filter((part) => part !== null)
            .join(': ');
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

/** One document of the file: its state and, for whoever reviews them, Ver, Rechazar and Aceptar while it waits, or Descargar once reviewed. */
export default function DocumentRow({
    document,
    person,
    canReview,
}: {
    document: OnboardingDocumentRow;
    person: string;
    canReview: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [rejecting, setRejecting] = useState(false);
    const status = DOCUMENT_STATUS[document.status];
    const target = { tenant: tenantSlug, document: document.id };
    const opens = canReview && document.fileName !== null;
    const waiting = document.status === 'uploaded';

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
                    {opens && (
                        <Button variant="ghost" size="sm" asChild>
                            {waiting ? (
                                <a
                                    href={documentFile.url(target)}
                                    target="_blank"
                                    rel="noopener"
                                    aria-label={`Ver ${document.name}`}
                                >
                                    Ver
                                </a>
                            ) : (
                                <a
                                    href={documentFile.url(target)}
                                    download={document.fileName ?? true}
                                    aria-label={`Descargar ${document.name}`}
                                >
                                    Descargar
                                </a>
                            )}
                        </Button>
                    )}
                    {canReview && waiting && (
                        <>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setRejecting(true)}
                            >
                                Rechazar
                            </Button>
                            <Form
                                {...accept.form(target)}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={processing}
                                    >
                                        Aceptar
                                    </Button>
                                )}
                            </Form>
                            <DocumentRejectDialog
                                document={document}
                                person={person}
                                open={rejecting}
                                onOpenChange={setRejecting}
                            />
                        </>
                    )}
                </span>
            </TableCell>
        </TableRow>
    );
}
