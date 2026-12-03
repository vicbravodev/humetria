import CompanyMark from '@/components/company-mark';
import { badgeCodeGroups } from '@/lib/attendance/person-badge';

/**
 * The badge of a person without a phone, as it is printed (criterio 5.5): the company's mark and accent (white label), the
 * person and their center, the QR of the plain code that the tablet's camera reads, and the code in groups of four to type
 * where there is no camera. The code is masked for the recording, and the whole card is never recorded (`ph-no-capture`).
 */
export default function BadgeCard({
    code,
    qr,
    name,
    center,
}: {
    code: string;
    /** The QR of the code, an image the server drew. */
    qr: string;
    name: string;
    center: string;
}) {
    return (
        <div className="ph-no-capture mx-auto flex w-full max-w-80 flex-col overflow-hidden rounded-xl border bg-card text-card-foreground">
            <div aria-hidden className="h-2 bg-primary" />
            <div className="flex flex-col items-center gap-4 px-6 pt-5 pb-6 text-center">
                <CompanyMark className="h-8" />
                <div className="flex flex-col gap-0.5">
                    <p className="ph-mask text-xl font-semibold text-balance">
                        {name}
                    </p>
                    <p className="ph-mask text-sm text-muted-foreground">
                        {center}
                    </p>
                </div>
                <img
                    src={qr}
                    alt="Código QR del gafete"
                    className="size-44 rounded-md border"
                />
                <p
                    data-slot="badge-code"
                    className="ph-mask font-mono text-xl font-semibold tracking-wider"
                >
                    {badgeCodeGroups(code)}
                </p>
                <p className="text-caption text-pretty text-muted-foreground">
                    Acerque el código a la cámara de la tableta del centro y
                    escriba su PIN. No preste su gafete ni diga su PIN.
                </p>
            </div>
        </div>
    );
}
