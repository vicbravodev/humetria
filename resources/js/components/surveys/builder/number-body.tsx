/** A question answered with a whole number; only in an identified survey. */
export default function NumberBody() {
    return (
        <>
            <div
                aria-hidden
                className="flex min-h-10 max-w-56 items-center rounded-md border px-3 text-muted-foreground"
            >
                0
            </div>
            <p className="text-sm text-muted-foreground">
                Solo números enteros. Solo en encuestas identificadas.
            </p>
        </>
    );
}
