/** A question answered with a day; only in an identified survey. */
export default function DateBody() {
    return (
        <>
            <div
                aria-hidden
                className="flex min-h-10 max-w-56 items-center rounded-md border px-3 text-muted-foreground"
            >
                dd/mm/aaaa
            </div>
            <p className="text-sm text-muted-foreground">
                La persona escribe el día o lo elige en el calendario. Solo en
                encuestas identificadas.
            </p>
        </>
    );
}
