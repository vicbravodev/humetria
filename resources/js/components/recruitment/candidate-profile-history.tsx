import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import type { ProfileMoment } from '@/types';

/** What happened to the application in focus, the newest first: each move and who made it, and each reading of the AI. */
export default function CandidateProfileHistory({
    history,
}: {
    history: ProfileMoment[];
}) {
    if (history.length === 0) {
        return null;
    }

    return (
        <CandidateProfileSection id="history" title="Historial">
            <ol className="flex flex-col">
                {history.map((moment) => (
                    <li
                        key={`${moment.when}-${moment.what}`}
                        className="grid gap-1 border-t py-3 sm:grid-cols-[120px_minmax(0,1fr)] sm:gap-4"
                    >
                        <span className="text-sm text-muted-foreground tabular-nums">
                            {moment.when}
                        </span>
                        <span className="flex flex-col">
                            <span className="font-medium">{moment.what}</span>
                            <span className="text-sm text-muted-foreground">
                                {moment.who}
                            </span>
                        </span>
                    </li>
                ))}
            </ol>
        </CandidateProfileSection>
    );
}
