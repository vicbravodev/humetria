import Switch from '@/components/humetria/switch';
import { PERSON_TOPIC_ABOUT } from '@/lib/notice-topics';
import type { NoticePreference } from '@/types';

/** A topic the person may turn off on WhatsApp in «Mis avisos»: what it brings and its switch, on while they receive it. */
export default function NoticeTopicSwitch({
    topic,
    on,
    onToggle,
}: {
    topic: NoticePreference;
    on: boolean;
    onToggle: () => void;
}) {
    return (
        <div className="flex flex-col gap-1 border-t px-5 py-4 first:border-t-0">
            <span className="text-base font-semibold">{topic.label}</span>
            <span className="text-base text-muted-foreground">
                {PERSON_TOPIC_ABOUT[topic.topic]}
            </span>
            <div className="mt-1 flex min-h-11 items-center justify-between gap-3">
                <span className="text-base">Recibir por WhatsApp</span>
                <Switch
                    checked={on}
                    onClick={onToggle}
                    aria-label={`Recibir por WhatsApp: ${topic.label}`}
                />
            </div>
        </div>
    );
}
