import Notice from '@/components/humetria/notice';
import type { SurveyMode } from '@/lib/survey-definition';
import { openLinkNotices } from '@/lib/surveys/application-text';
import type { EntryChannel } from '@/lib/surveys/detail-text';

/** The fixed notices of an open link, always there: they are what an open link cannot promise. */
export default function OpenLinkNotices({
    entry,
    mode,
}: {
    entry: EntryChannel;
    mode: SurveyMode;
}) {
    const notices = openLinkNotices(entry, mode);

    if (notices.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3">
            {notices.map((notice) => (
                <Notice key={notice}>{notice}</Notice>
            ))}
        </div>
    );
}
