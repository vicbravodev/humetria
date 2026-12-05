/** The link to print the acta of a signature (spec «Firma por documento» §9); nothing without one. */
export default function ActaLink({ url }: { url: string | null }) {
    if (url === null) {
        return null;
    }

    return (
        <a
            className="touch-hit rounded-sm whitespace-nowrap text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            href={url}
            target="_blank"
            rel="noreferrer"
        >
            Ver el acta
        </a>
    );
}
