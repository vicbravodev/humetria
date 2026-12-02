import { Lock } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import { PERSON_TOPIC_ABOUT } from '@/lib/notice-topics';
import type { NoticePreference } from '@/types';

/** A topic of «Mis avisos» the person always receives: its lock, its name and what it brings, with no switch. */
export default function NoticeTopicLocked({
    topic,
}: {
    topic: NoticePreference;
}) {
    return (
        <div className="flex items-start gap-3.5 border-t px-5 py-4 first:border-t-0">
            <IconTile icon={Lock} tone="muted" />
            <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                <span className="text-base font-semibold">{topic.label}</span>
                <span className="text-base text-muted-foreground">
                    {PERSON_TOPIC_ABOUT[topic.topic]}
                </span>
            </span>
        </div>
    );
}
