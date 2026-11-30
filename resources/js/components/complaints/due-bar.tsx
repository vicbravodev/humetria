import ProgressBar from '@/components/humetria/progress-bar';

/**
 * How much of a deadline the company set went by (boards V4-Quejas-Bandeja and V4-Quejas-Caso): terracotta when it is due
 * today or tomorrow or already passed. The text beside it says the same, so the bar is not read aloud.
 */
export default function DueBar({
    share,
    urgent,
    className,
}: {
    share: number;
    urgent: boolean;
    className?: string;
}) {
    return (
        <ProgressBar
            value={Math.round(share * 100)}
            max={100}
            urgent={urgent}
            {...(className === undefined ? {} : { className })}
        />
    );
}
