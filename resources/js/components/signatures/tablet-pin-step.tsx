import TabletFrame from '@/components/signatures/tablet-frame';
import Notice from '@/components/humetria/notice';
import PinPad from '@/components/humetria/pin-pad';

/**
 * The PIN of the badge typed, on the screen's own keypad: to name the person (their name only after it), or again, to sign the
 * document read. At the sixth number it goes on by itself.
 */
export default function TabletPinStep({
    title,
    lead,
    notice,
    busy,
    idle,
    onPin,
    onCancel,
}: {
    title: string;
    lead: string;
    notice: string | null;
    busy: boolean;
    idle: string | null;
    onPin: (pin: string) => void;
    onCancel: () => void;
}) {
    return (
        <TabletFrame title={title} lead={lead} idle={idle}>
            {notice !== null && (
                <Notice tone="warning" size="portal" className="text-left">
                    {notice}
                </Notice>
            )}
            <PinPad
                label="Su PIN"
                busy={busy}
                onComplete={onPin}
                onCancel={onCancel}
            />
        </TabletFrame>
    );
}
