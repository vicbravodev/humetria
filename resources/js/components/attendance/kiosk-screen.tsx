import KioskCodePanel from '@/components/attendance/kiosk-code-panel';
import KioskHeader from '@/components/attendance/kiosk-header';
import KioskOffline from '@/components/attendance/kiosk-offline';
import KioskStatus from '@/components/attendance/kiosk-status';
import KioskTablet from '@/components/attendance/kiosk-tablet';
import Logo from '@/components/humetria/logo';
import type { KioskBadge } from '@/hooks/use-kiosk-badge';
import type { KioskCode } from '@/lib/attendance/kiosk';
import { kioskView, secondsLeft } from '@/lib/attendance/kiosk';
import { clockNow } from '@/lib/attendance/correction';

/**
 * The QR screen of a work center, on a fixed tablet 1 or 2 m away (board P5): the center and the company's clock, a large
 * code with the seconds it has left, and whether it still reaches the server. Without connection it shows no code at all,
 * not the last one. Speaks «usted» to the people who scan it. Where RH allowed it, a person without a phone marks here with
 * their badge and PIN (`tablet`): its steps take the place of the code while they last.
 */
export default function KioskScreen({
    company,
    center,
    code,
    receivedAt,
    online,
    lastValidAt,
    qrSeconds,
    timezone,
    timezoneLabel,
    now,
    clock,
    onRetry,
    tablet,
    signUrl,
}: {
    company: string;
    center: string;
    code: KioskCode | null;
    receivedAt: number;
    online: boolean;
    lastValidAt: number | null;
    qrSeconds: number;
    timezone: string;
    timezoneLabel: string;
    /** This device's time, for the countdown. */
    now: number;
    /** The server's time, for the clock on the screen. */
    clock: number;
    onRetry: () => void;
    /** The steps with a badge and a PIN; null where the screen does not take marks. */
    tablet: KioskBadge | null;
    /** «Documentos por firmar» on this screen, offered with the badge. */
    signUrl: string;
}) {
    const view = kioskView(code, online);
    const left =
        code === null
            ? 0
            : secondsLeft(code.expiresIn * 1000, now - receivedAt);

    return (
        <main className="flex min-h-dvh flex-col gap-8 bg-background p-6 text-foreground sm:p-10">
            <KioskHeader
                company={company}
                center={center}
                online={online}
                now={clock}
                timezone={timezone}
                timezoneLabel={timezoneLabel}
            />
            <section className="flex flex-1 items-center">
                {tablet !== null && tablet.view.step !== 'rest' ? (
                    <KioskTablet
                        tablet={tablet}
                        hour={Number(
                            clockNow(new Date(clock), timezone).time.slice(
                                0,
                                2,
                            ),
                        )}
                    />
                ) : view === 'offline' ? (
                    <KioskOffline
                        lastValidAt={lastValidAt}
                        timezone={timezone}
                        onRetry={onRetry}
                    />
                ) : (
                    <KioskCodePanel
                        code={view === 'code' ? code : null}
                        left={left}
                        qrSeconds={qrSeconds}
                        onNoPhone={tablet === null ? null : tablet.start}
                        signUrl={signUrl}
                    />
                )}
            </section>
            <footer className="flex items-center justify-between gap-4">
                {online ? <KioskStatus online /> : <span />}
                <Logo kind="seal" className="h-4" />
            </footer>
        </main>
    );
}
