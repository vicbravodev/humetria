/** Something a person wrote of a line, after its label («Por qué se pasó:», «Motivo:»); nothing without it. */
export default function LineNote({
    label,
    text,
}: {
    label: string;
    text: string | null;
}) {
    return text === null ? null : (
        <p className="text-sm break-words">
            <span className="font-medium">{label}</span> {text}
        </p>
    );
}
