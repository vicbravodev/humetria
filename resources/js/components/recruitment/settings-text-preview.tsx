/** A long text of the settings, read in place: the privacy notice for whoever only reads, the fixed statement for all. */
export default function SettingsTextPreview({
    id,
    text,
}: {
    id: string;
    text: string;
}) {
    return (
        <div
            id={id}
            className="max-w-[720px] rounded-xl bg-muted px-5 py-4 text-sm leading-6 whitespace-pre-line"
        >
            {text}
        </div>
    );
}
