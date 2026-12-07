import { folioParts } from '@/lib/signatures/folio-parts';

/** A line that names a folio, with the folio kept on one line: a phone wraps the words around it, never inside it. */
export default function FolioText({ text }: { text: string }) {
    return folioParts(text).map((part, index) =>
        part.folio ? (
            <span key={index} className="whitespace-nowrap">
                {part.text}
            </span>
        ) : (
            part.text
        ),
    );
}
