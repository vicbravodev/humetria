/** One fact of a request: what it is, then its value. */
export default function RequestFact({
    label,
    value,
}: {
    label: string;
    value: string;
}) {
    return (
        <div className="grid gap-1">
            <dt className="text-meta text-muted-foreground">{label}</dt>
            <dd className="text-base">{value}</dd>
        </div>
    );
}
