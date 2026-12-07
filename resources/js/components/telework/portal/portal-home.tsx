import PortalNoticesLink from '@/components/telework/portal/portal-notices-link';
import PortalEquipmentSection from '@/components/telework/portal/portal-equipment-section';
import PortalDocuments from '@/components/telework/portal/portal-documents';
import PortalChecklistCard from '@/components/telework/portal/portal-checklist-card';
import PortalAsked from '@/components/telework/portal/portal-asked';
import type { PortalPending } from '@/types';

/** The telework section of the person: what they have to do and what they already sent, in plain words ("usted"). */
export default function PortalHome({
    slug,
    canNotify,
    hasKey,
    pending,
}: {
    slug: string;
    canNotify: boolean;
    hasKey: boolean;
    pending: PortalPending;
}) {
    return (
        <div className="flex w-full flex-col gap-6">
            <div className="flex flex-col gap-2">
                <h1 className="text-title-portal">Su teletrabajo</h1>
                <p className="text-muted-foreground">
                    Lo que su empresa y la Comisión de Seguridad e Higiene le
                    piden, y lo que ya envió.
                </p>
            </div>
            {canNotify && <PortalNoticesLink slug={slug} />}
            <PortalDocuments
                documents={pending.documents}
                slug={slug}
                hasKey={hasKey}
            />
            <PortalEquipmentSection
                equipment={pending.equipment}
                slug={slug}
                hasKey={hasKey}
            />
            <PortalAsked pending={pending} slug={slug} hasKey={hasKey} />
            {pending.checklists.length > 0 && (
                <section
                    aria-labelledby="portal-pending"
                    className="grid gap-3"
                >
                    <h2 id="portal-pending" className="text-h3">
                        Por contestar
                    </h2>
                    <ul className="grid gap-3">
                        {pending.checklists.map((checklist) => (
                            <PortalChecklistCard
                                key={checklist.id}
                                checklist={checklist}
                                slug={slug}
                                pending
                            />
                        ))}
                    </ul>
                </section>
            )}
            {pending.sent.length > 0 && (
                <section aria-labelledby="portal-sent" className="grid gap-3">
                    <h2 id="portal-sent" className="text-h3">
                        Ya enviado
                    </h2>
                    <ul className="grid gap-3">
                        {pending.sent.map((checklist) => (
                            <PortalChecklistCard
                                key={checklist.id}
                                checklist={checklist}
                                slug={slug}
                                pending={false}
                            />
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}
