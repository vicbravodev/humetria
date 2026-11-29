import StageBar from '@/components/humetria/stage-bar';
import { evidenceDots } from '@/lib/attendance/report';

/** The evidence of a day (board A7): three segments, as many filled as its weakest mark allows, and its name. */
export default function ReportEvidence({ level }: { level: string }) {
    const filled = evidenceDots(level);

    return (
        <span className="inline-flex items-center gap-2">
            <StageBar
                states={[1, 2, 3].map((step) =>
                    step <= filled ? 'done' : 'pending',
                )}
            />
            {level}
        </span>
    );
}
