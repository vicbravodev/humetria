/** A question of yes or no: two fixed answers. */
export default function YesNoBody() {
    return (
        <div aria-hidden className="flex gap-2">
            <span className="flex h-10 items-center rounded-lg border px-5 text-muted-foreground">
                Sí
            </span>
            <span className="flex h-10 items-center rounded-lg border px-5 text-muted-foreground">
                No
            </span>
        </div>
    );
}
