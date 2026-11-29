import Notice from '@/components/humetria/notice';

/** A line that tells how something went, read out by a screen reader when it appears; an alert when it went wrong. */
export default function StatusLine({
    text,
    problem = false,
}: {
    text: string;
    problem?: boolean;
}) {
    if (!problem) {
        return (
            <Notice tone="info" size="portal" role="status">
                {text}
            </Notice>
        );
    }

    return (
        <p
            role="alert"
            className="rounded-xl bg-risk-alto-bg px-4 py-3 text-base text-risk-alto-fg"
        >
            {text}
        </p>
    );
}
