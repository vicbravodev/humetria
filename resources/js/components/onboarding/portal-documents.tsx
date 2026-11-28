import PortalDocumentCard from '@/components/onboarding/portal-document-card';
import { Badge } from '@/components/ui/badge';
import type { MyOnboardingDocument } from '@/types';

/** «1. Sus documentos»: first what is still owed or sent back, each with its zone to send it; then the accepted ones. */
export default function PortalDocuments({
    slug,
    documents,
}: {
    slug: string;
    documents: MyOnboardingDocument[];
}) {
    const accepted = documents.filter(
        (document) => document.status === 'accepted',
    );

    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-xl font-semibold">1. Sus documentos</h2>
            {documents.map((document) =>
                document.status === 'accepted' ? null : (
                    <PortalDocumentCard
                        key={document.id}
                        slug={slug}
                        document={{ ...document, status: document.status }}
                    />
                ),
            )}
            {accepted.length > 0 && (
                <ul className="flex flex-col card px-4 py-2">
                    {accepted.map((document) => (
                        <li
                            key={document.id}
                            className="flex min-h-11 items-center justify-between gap-3 border-b last:border-b-0"
                        >
                            <span>{document.name}</span>
                            <Badge variant="success">Aceptado</Badge>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-sm text-muted-foreground">
                Nunca le pediremos un certificado de no embarazo ni una prueba
                de VIH: la ley lo prohíbe.
            </p>
        </section>
    );
}
