import type { SurveyMode } from '@/lib/survey-definition';
import { privacyNote } from '@/lib/surveys/application-text';
import type { EntryChannel } from '@/lib/surveys/detail-text';

/** What the mode keeps of each answer, and the minimum per group the application froze. */
export default function PrivacyCard({
    mode,
    entry,
    minGroup,
}: {
    mode: SurveyMode;
    entry: EntryChannel;
    minGroup: number;
}) {
    const note = privacyNote(mode, entry, minGroup);

    return (
        <section
            className="flex flex-col gap-2 card p-5"
            aria-labelledby="privacidad"
        >
            <h2 id="privacidad" className="text-lg font-semibold">
                {note.title}
            </h2>
            <p className="text-sm text-muted-foreground">{note.text}</p>
        </section>
    );
}
