import KioskCountdown from '@/components/attendance/kiosk-countdown';
import KioskNoPhone from '@/components/attendance/kiosk-no-phone';
import type { KioskCode } from '@/lib/attendance/kiosk';
import StepNumber from '@/components/humetria/step-number';

const STEPS = [
    'Apunte la cámara de su teléfono al código.',
    'Abra el enlace que aparece.',
    'Confirme con su huella, su rostro o su PIN.',
];

/**
 * The code to scan, large, with the three steps to mark and when it turns; before the first one, it says it is preparing it.
 * The code brings its own white ground and quiet zone, whatever the theme; it is as large as the screen's height allows, from
 * a 1366 × 768 laptop to a projector, without scrolling. On a screen that takes marks with a badge and a PIN, the way in for
 * whoever has no phone goes under the steps.
 */
export default function KioskCodePanel({
    code,
    left,
    qrSeconds,
    onNoPhone,
}: {
    code: KioskCode | null;
    left: number;
    qrSeconds: number;
    /** Only where RH allowed the screen to take marks with a badge and a PIN. */
    onNoPhone: (() => void) | null;
}) {
    return (
        <div className="grid w-full flex-1 items-center gap-10 lg:grid-cols-[minmax(0,1fr)_auto]">
            <div className="flex max-w-xl flex-col gap-8">
                <h1 className="text-report-title text-balance">
                    Escanee para marcar
                </h1>
                <ol className="flex flex-col gap-4">
                    {STEPS.map((step, index) => (
                        <li
                            key={step}
                            className="flex items-center gap-4 text-xl sm:text-2xl"
                        >
                            <StepNumber number={index + 1} size="lg" />
                            {step}
                        </li>
                    ))}
                </ol>
                {code !== null && (
                    <KioskCountdown left={left} window={qrSeconds} />
                )}
                {onNoPhone !== null && <KioskNoPhone onStart={onNoPhone} />}
            </div>
            <div
                data-kiosk-qr
                className="mx-auto aspect-square w-[min(100%,40rem,calc(100dvh-15rem))] overflow-hidden rounded-xl"
            >
                {code === null ? (
                    <p className="flex size-full items-center justify-center card text-lg text-muted-foreground">
                        Preparando el código…
                    </p>
                ) : (
                    <img
                        src={code.qr}
                        alt="Código para registrar su entrada o su salida"
                        className="block size-full"
                    />
                )}
            </div>
        </div>
    );
}
