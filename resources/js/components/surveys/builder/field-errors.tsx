/** The errors of a save on one part of the survey, announced as they appear. */
export default function FieldErrors({
    id,
    messages,
}: {
    id: string;
    messages: string[] | undefined;
}) {
    if (messages === undefined || messages.length === 0) {
        return null;
    }

    return (
        <ul id={id} role="alert" className="flex flex-col gap-1">
            {/* The same message for two parts of a question is said once. */}
            {[...new Set(messages)].map((message) => (
                <li key={message} className="text-sm text-destructive">
                    {message}
                </li>
            ))}
        </ul>
    );
}
