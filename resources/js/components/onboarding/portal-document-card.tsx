import { useForm } from '@inertiajs/react';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { Badge } from '@/components/ui/badge';
import { store } from '@/routes/portal/onboarding/documents';
import type { MyOnboardingDocument } from '@/types';

const BADGES = {
    pending: { variant: 'secondary', label: 'Falta' },
    rejected: { variant: 'destructive', label: 'Hay que cambiarlo' },
    uploaded: { variant: 'default', label: 'En revisión' },
} as const;

/**
 * A document the person still owes or may change: its state, RH's reason when it was sent back, and the zone to take a
 * photo or choose the file, which sends it as soon as it is chosen.
 */
export default function PortalDocumentCard({
    slug,
    document,
}: {
    slug: string;
    document: MyOnboardingDocument & {
        status: 'pending' | 'rejected' | 'uploaded';
    };
}) {
    const form = useForm<{ file: File | null }>({ file: null });
    const badge = BADGES[document.status];
    const errorId = `document-${document.id}-error`;

    const send = (files: File[]) => {
        const file = files[0];

        if (file === undefined) {
            return;
        }

        form.transform(() => ({ file }));
        form.post(store.url([slug, document.id]), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    return (
        <article className="flex flex-col gap-2.5 card p-4">
            <div className="flex items-center justify-between gap-3">
                <span className="font-semibold">{document.name}</span>
                <Badge variant={badge.variant}>{badge.label}</Badge>
            </div>
            {document.rejection !== null && (
                <p className="text-muted-foreground">
                    Recursos Humanos dice: {document.rejection.reason}
                    {document.rejection.note === null
                        ? '.'
                        : `. ${document.rejection.note}`}
                </p>
            )}
            <FileDropZone
                id={`document-${document.id}`}
                accept="application/pdf,image/jpeg,image/png"
                title={
                    form.processing
                        ? 'Enviando…'
                        : document.status === 'uploaded'
                          ? 'Cambiar el archivo'
                          : 'Tome una foto o suba el archivo'
                }
                hint="Un PDF o una foto JPG o PNG, de hasta 10 MB."
                invalid={form.errors.file !== undefined}
                describedBy={errorId}
                testId={`document-${document.id}`}
                onFiles={send}
            />
            <InputError id={errorId} message={form.errors.file} />
        </article>
    );
}
