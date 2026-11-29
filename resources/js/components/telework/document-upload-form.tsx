import { Upload } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import DocumentCenterField from '@/components/telework/document-center-field';
import DocumentFileField from '@/components/telework/document-file-field';
import DocumentItemsField from '@/components/telework/document-items-field';
import DocumentKindField from '@/components/telework/document-kind-field';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/telework/documents';
import type { DocumentKindOption } from '@/types';

/**
 * Publishes a document from the side panel, in steps: kind, PDF, work centers, items covered (pantallas: Empleados-CSV).
 * When «Ya lo tengo» brought a kind, the panel opens by itself with that kind chosen.
 */
export default function DocumentUploadForm({
    kinds,
    chosenKind,
}: {
    kinds: DocumentKindOption[];
    /** The kind «Ya lo tengo» came for (board V2-N037-Docs), already chosen. */
    chosenKind: string | null;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(chosenKind !== null);
    const [kind, setKind] = useState(chosenKind ?? '');
    const chosen = kinds.find((option) => option.value === kind);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Publicar un documento"
            description="Cada archivo nuevo es una versión nueva: nada se borra."
            form={store.form(tenantSlug)}
            submit="Publicar documento"
            onSuccess={() => setKind('')}
            trigger={
                <SheetTrigger asChild>
                    <Button>
                        <Upload aria-hidden />
                        Subir documento
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <DocumentKindField
                        kinds={kinds}
                        chosen={kind}
                        onChoose={setKind}
                        error={errors['kind']}
                    />
                    <DocumentFileField error={errors['document']} />
                    <DocumentCenterField error={errors['work_center_ids']} />
                    <DocumentItemsField
                        key={kind}
                        kind={chosen}
                        error={errors['covered_items']}
                    />
                </>
            )}
        </FormSheet>
    );
}
