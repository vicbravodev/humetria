import { Send } from 'lucide-react';
import { useState } from 'react';
import { flushSync } from 'react-dom';
import LaunchFigures from '@/components/campaigns/launch-figures';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { launchSummary } from '@/lib/campaign-launch';
import { peopleText } from '@/lib/evaluation';
import { morphInto } from '@/lib/view-morph';
import { launch } from '@/routes/tenant/campaigns';
import type { CampaignDetail, DraftContact } from '@/types';

/**
 * «Lanzar e invitar» and the question that confirms it. The button grows into its dialog (decisión del dueño: the one
 * container transform of the panel, a prototype); where the browser cannot, the dialog enters from the button like any other.
 */
export default function LaunchConfirm({
    tenantSlug,
    campaign,
    contact,
    lastDay,
}: {
    tenantSlug: string;
    campaign: CampaignDetail;
    contact: DraftContact;
    lastDay: string;
}) {
    const [confirming, setConfirming] = useState(false);

    return (
        <>
            {/* The button becomes its dialog (View Transitions, lib/view-morph.ts): it holds the shared name until then. */}
            <Button
                type="button"
                className="w-full"
                data-tour="launch-evaluation"
                data-morph-target={confirming ? undefined : ''}
                onClick={() =>
                    morphInto(() => flushSync(() => setConfirming(true)), {
                        doc: document,
                        still: window.matchMedia(
                            '(prefers-reduced-motion: reduce)',
                        ).matches,
                    })
                }
            >
                <Send aria-hidden="true" />
                Lanzar e invitar a {peopleText(contact.reachable)}
            </Button>
            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="¿Lanzar la evaluación?"
                description={launchSummary(
                    {
                        emails: contact.reachable - contact.whatsapp,
                        whatsapp: contact.whatsapp,
                        withoutContact: contact.unreachable,
                    },
                    lastDay,
                )}
                confirmLabel="Lanzar e invitar"
                destructive={false}
                form={launch.form([tenantSlug, campaign.id])}
                transform={() => ({ closes_on: lastDay })}
            >
                <LaunchFigures
                    emails={contact.reachable - contact.whatsapp}
                    whatsapp={contact.whatsapp}
                    withoutContact={contact.unreachable}
                />
                <p className="text-sm text-muted-foreground">
                    Solo recibe la evaluación quien está en Empleados: revisa
                    que tu plantilla esté completa.
                </p>
            </ConfirmDialog>
        </>
    );
}
