import { useForm } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import PersonHeading from '@/components/humetria/person-heading';
import { Button } from '@/components/ui/button';
import NoticeTopicLocked from '@/components/worker-access/notice-topic-locked';
import NoticeTopicSwitch from '@/components/worker-access/notice-topic-switch';
import { initialMuted, noticePreferencesError } from '@/lib/notice-topics';
import { update } from '@/routes/portal/notice-preferences';
import type { PortalNoticeTopicKey, NoticePreference } from '@/types';

const CAPTION = 'text-base font-medium text-muted-foreground';

/**
 * «Mis avisos»: the topics the person may turn off on WhatsApp, each with its switch, and the ones their company always sends.
 * Mail always arrives; without a mobile the page says only that, with no switch. Saving takes a recent proof (the dialog of the
 * portal asks for it and sends it again).
 */
export default function NoticePreferences({
    slug,
    mobileEnding,
    topics,
}: {
    slug: string;
    mobileEnding: string | null;
    topics: NoticePreference[];
}) {
    const form = useForm<{ muted: PortalNoticeTopicKey[] }>({
        muted: initialMuted(topics),
    });
    const toggle = (topic: PortalNoticeTopicKey) =>
        form.setData(
            'muted',
            form.data.muted.includes(topic)
                ? form.data.muted.filter((t) => t !== topic)
                : [...form.data.muted, topic],
        );
    const open = topics.filter((t) => t.canMute);
    const locked = topics.filter((t) => !t.canMute);
    const error = noticePreferencesError(form.errors);

    return (
        <form
            className="flex w-full flex-col gap-6"
            onSubmit={(event) => {
                event.preventDefault();
                form.submit(update(slug), { preserveScroll: true });
            }}
        >
            <PersonHeading title="Mis avisos">
                {mobileEnding === null
                    ? 'Sus avisos le llegan por correo.'
                    : `Elija qué avisos quiere recibir también por WhatsApp, al celular que termina en ${mobileEnding}.`}
            </PersonHeading>
            {mobileEnding === null && (
                <Notice size="portal">
                    No tiene un celular registrado: sus avisos le llegan por
                    correo. Pida a RH que lo registre.
                </Notice>
            )}
            {mobileEnding !== null && (
                <Notice size="portal" tone="info" icon={Mail}>
                    El correo siempre llega: todos sus avisos le llegan por
                    correo. Aquí solo elige WhatsApp.
                </Notice>
            )}
            {open.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className={CAPTION}>Puede apagarlos</h2>
                    <div className="overflow-hidden card p-0">
                        {open.map((topic) => (
                            <NoticeTopicSwitch
                                key={topic.topic}
                                topic={topic}
                                on={!form.data.muted.includes(topic.topic)}
                                onToggle={() => toggle(topic.topic)}
                            />
                        ))}
                    </div>
                </section>
            )}
            {locked.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className={CAPTION}>Le llegan siempre</h2>
                    <div className="overflow-hidden card p-0">
                        {locked.map((topic) => (
                            <NoticeTopicLocked
                                key={topic.topic}
                                topic={topic}
                            />
                        ))}
                    </div>
                    <p className="text-base text-muted-foreground">
                        Su empresa se los manda siempre.
                    </p>
                </section>
            )}
            {error !== undefined && (
                <div role="alert">
                    <Notice size="portal">{error}</Notice>
                </div>
            )}
            {open.length > 0 && (
                <Button
                    type="submit"
                    size="lg"
                    className="w-full text-base"
                    disabled={form.processing}
                >
                    Guardar mis avisos
                </Button>
            )}
        </form>
    );
}
