import { Form } from '@inertiajs/react';
import { useState } from 'react';
import DocumentRejectDialog from '@/components/onboarding/document-reject-dialog';
import DocumentViewer from '@/components/onboarding/document-viewer';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { accept } from '@/routes/tenant/onboarding/documents';
import type { CurpReading, OnboardingDocumentRow } from '@/types';

/** What is open over the file; a rejection asked for in the window goes back to it when it is given up. */
type Panel = 'closed' | 'viewer' | 'reject' | 'reject-from-viewer';

/** What whoever reviews the documents can do with one: Ver once handed in, with Rechazar and Aceptar while it waits. */
export default function DocumentRowActions({
    document,
    person,
    reading,
}: {
    document: OnboardingDocumentRow;
    person: string;
    reading: CurpReading | null;
}) {
    const tenantSlug = useTenantSlug();
    const [panel, setPanel] = useState<Panel>('closed');
    const opens = document.fileName !== null;
    const waiting = document.status === 'uploaded';

    return (
        <>
            {opens && (
                <Button
                    variant="ghost"
                    size="sm"
                    aria-label={`Ver ${document.name}`}
                    onClick={() => setPanel('viewer')}
                >
                    Ver
                </Button>
            )}
            {waiting && (
                <>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setPanel('reject')}
                    >
                        Rechazar
                    </Button>
                    <Form
                        {...accept.form({
                            tenant: tenantSlug,
                            document: document.id,
                        })}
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
                        open={panel.startsWith('reject')}
                        onAccepted={() => setPanel('closed')}
                        onOpenChange={() =>
                            setPanel((was) =>
                                was === 'reject-from-viewer'
                                    ? 'viewer'
                                    : 'closed',
                            )
                        }
                    />
                </>
            )}
            {opens && (
                <DocumentViewer
                    document={document}
                    person={person}
                    reading={reading}
                    open={panel === 'viewer'}
                    onOpenChange={(open) =>
                        setPanel(open ? 'viewer' : 'closed')
                    }
                    onReject={() => setPanel('reject-from-viewer')}
                />
            )}
        </>
    );
}
