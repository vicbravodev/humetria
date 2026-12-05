import TabletBadgeStep from '@/components/signatures/tablet-badge-step';
import TabletDocument from '@/components/signatures/tablet-document';
import TabletDone from '@/components/signatures/tablet-done';
import TabletList from '@/components/signatures/tablet-list';
import TabletPinStep from '@/components/signatures/tablet-pin-step';
import TabletProblem from '@/components/signatures/tablet-problem';
import type { SigningTablet } from '@/hooks/use-signing-tablet';

/** The step the tablet stands at, with what it does: the person is in memory only, in `tablet`. */
export default function TabletStep({
    tablet,
    idleSeconds,
    idle,
    onLeave,
}: {
    tablet: SigningTablet;
    idleSeconds: number;
    idle: string | null;
    onLeave: () => void;
}) {
    const { view, busy } = tablet;

    switch (view.step) {
        case 'badge':
            return (
                <TabletBadgeStep
                    notice={view.notice}
                    idle={idle}
                    onBadge={tablet.badge}
                    onLeave={onLeave}
                />
            );
        case 'pin':
            return (
                <TabletPinStep
                    title="Escriba su PIN"
                    lead="Sus seis números. La tableta todavía no muestra su nombre."
                    notice={view.notice}
                    busy={busy}
                    idle={idle}
                    onPin={tablet.identify}
                    onCancel={tablet.rest}
                />
            );
        case 'list':
            return (
                <TabletList
                    listed={view.listed}
                    notice={view.notice}
                    idleSeconds={idleSeconds}
                    idle={idle}
                    busy={busy}
                    onOpen={tablet.open}
                    onLeave={onLeave}
                />
            );
        case 'document':
            return (
                <TabletDocument
                    document={view.document}
                    idle={idle}
                    onTraced={tablet.traced}
                    onBack={tablet.list}
                />
            );
        case 'confirm':
            return (
                <TabletPinStep
                    title="Firme con su PIN"
                    lead={`Escriba su PIN otra vez para firmar «${view.document.title}».`}
                    notice={view.notice}
                    busy={busy}
                    idle={idle}
                    onPin={tablet.sign}
                    onCancel={tablet.list}
                />
            );
        case 'done':
            return (
                <TabletDone
                    signed={view.signed}
                    more={view.listed.documents.length > 0}
                    idle={idle}
                    onList={tablet.list}
                    onLeave={onLeave}
                />
            );
        default:
            return (
                <TabletProblem
                    title={view.title}
                    text={view.text}
                    idle={idle}
                    onRestart={tablet.rest}
                />
            );
    }
}
