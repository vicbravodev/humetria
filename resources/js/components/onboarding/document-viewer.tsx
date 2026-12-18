import { Form } from '@inertiajs/react';
import DocumentCurpReading from '@/components/onboarding/document-curp-reading';
import DocumentViewerBody from '@/components/onboarding/document-viewer-body';
import DocumentViewerVerdict from '@/components/onboarding/document-viewer-verdict';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { uploadedText } from '@/lib/hiring/onboarding-files';
import {
    accept,
    file as documentFile,
} from '@/routes/tenant/onboarding/documents';
import type { CurpReading, OnboardingDocumentRow } from '@/types';

/**
 * «Ver»: what was handed in, over the file of the person, with its download and, while it waits, its review. Nothing is
 * loaded until it opens, so only what somebody asked to see reaches the audit trail.
 */
export default function DocumentViewer({
    document,
    person,
    reading,
    open,
    onOpenChange,
    onReject,
}: {
    document: OnboardingDocumentRow;
    person: string;
    /** What its PDF says of the CURP, when it is the «CURP» document. */
    reading: CurpReading | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onReject: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const target = { tenant: tenantSlug, document: document.id };
    const url = documentFile.url(target);
    const handed = [
        person,
        document.fileName,
        document.uploadedAt === null
            ? null
            : `subido ${uploadedText(document.uploadedAt)}`,
    ]
        .filter((part) => part !== null)
        .join(' · ');

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[min(48rem,calc(100%-2rem))]">
                <DialogHeader>
                    <DialogTitle>{document.name}</DialogTitle>
                    <DialogDescription>{handed}</DialogDescription>
                    {document.status !== 'uploaded' && (
                        <DocumentViewerVerdict document={document} />
                    )}
                </DialogHeader>
                <DocumentViewerBody
                    name={document.name}
                    preview={document.preview}
                    url={url}
                />
                {reading !== null && (
                    <DocumentCurpReading reading={reading} person={person} />
                )}
                <DialogFooter className="sm:justify-between">
                    <Button variant="ghost" asChild>
                        <a href={url} download={document.fileName ?? true}>
                            Descargar
                        </a>
                    </Button>
                    {document.status === 'uploaded' && (
                        <span className="flex justify-end gap-2">
                            <Button
                                variant="outline"
                                data-reject
                                onClick={onReject}
                            >
                                Rechazar
                            </Button>
                            <Form
                                {...accept.form(target)}
                                options={{ preserveScroll: true }}
                                onSuccess={() => onOpenChange(false)}
                            >
                                {({ processing }) => (
                                    <Button type="submit" loading={processing}>
                                        Aceptar
                                    </Button>
                                )}
                            </Form>
                        </span>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
