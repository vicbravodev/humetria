/** A value the requisition fixed: shown where its field would be, not chosen. */
export default function VacancyFixedValue({
    id,
    label,
    value,
}: {
    id: string;
    label: string;
    value: string;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-2">
            <span id={`${id}-label`} className="text-sm font-medium">
                {label}
            </span>
            <p
                id={id}
                aria-labelledby={`${id}-label ${id}`}
                className="flex h-11 items-center rounded-md border bg-muted px-4 text-muted-foreground"
            >
                {value}
            </p>
            <span className="text-sm text-muted-foreground">
                Fijo: viene de la requisición.
            </span>
        </div>
    );
}
