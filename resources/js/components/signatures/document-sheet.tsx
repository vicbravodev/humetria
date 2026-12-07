import type { SignableDocument } from '@/types';

/**
 * The document to sign, in full and as it will be frozen in the acta: its title and its text; a PDF also says that it is
 * signed by its hash.
 */
export default function DocumentSheet({
    document,
}: {
    document: SignableDocument;
}) {
    return (
        <article className="flex flex-col gap-3 card p-4 md:p-6">
            <h2 className="text-h3">{document.title}</h2>
            {document.fileSha256 !== null && (
                <p className="text-muted-foreground">
                    El archivo se firma por su huella:{' '}
                    <span className="font-mono text-sm break-all">
                        {document.fileSha256}
                    </span>
                </p>
            )}
            <p className="leading-relaxed whitespace-pre-line">
                {document.text}
            </p>
        </article>
    );
}
