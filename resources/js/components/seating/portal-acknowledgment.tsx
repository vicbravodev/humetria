import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { PORTAL_PRIVACY } from '@/lib/seating/portal-privacy';
import WorkerFrame from '@/components/worker-frame';
import PortalResult from '@/components/seating/portal-result';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { show } from '@/routes/portal/seating';
import { store } from '@/routes/portal/seating/acknowledgments';
import type { PortalAcknowledgment as Pending } from '@/types';
import Notice from '@/components/humetria/notice';
import PortalSignLink from '@/components/humetria/portal-sign-link';

/**
 * The result of the person's assessment (finding 34, board SillaAcuse): the level big, as the one thing that matters, the
 * measures, what confirming means (that they were informed, Quinta H; not that they agree), and the action stuck to the
 * bottom at full width: with a key, «Leer y firmar» (spec «Firma por documento» §7); without one, «Confirmo que me informaron»
 * as a confirmation without a signature, and the invitation to sign. The proof was given on the way in, so it sends with no
 * dialog.
 */
export default function PortalAcknowledgment({
    slug,
    company,
    pending,
    hasKey,
    signUrl,
}: {
    slug: string;
    company: string;
    pending: Pending;
    hasKey: boolean;
    signUrl: string;
}) {
    // With a key the form is never sent: the signature has its own page.
    return (
        <Form {...store.form(slug)}>
            {({ processing }) => (
                <WorkerFrame
                    company={company}
                    privacy={PORTAL_PRIVACY.identified}
                    back={show.url(slug)}
                    actions={
                        hasKey ? (
                            <PortalSignLink signUrl={signUrl} primary />
                        ) : (
                            <div className="flex flex-col gap-2.5">
                                <Button
                                    className="h-14 w-full text-lead font-semibold"
                                    disabled={processing}
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <ShieldCheck
                                            aria-hidden
                                            className="size-5"
                                        />
                                    )}
                                    Confirmo que me informaron
                                </Button>
                                <PortalSignLink
                                    signUrl={signUrl}
                                    primary={false}
                                />
                            </div>
                        )
                    }
                >
                    <PortalResult pending={pending} />
                    <Notice tone="info" size="portal">
                        Al {hasKey ? 'firmar' : 'confirmar'}, queda registrado
                        que le informaron de este resultado.
                    </Notice>
                </WorkerFrame>
            )}
        </Form>
    );
}
