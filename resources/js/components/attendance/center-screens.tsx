import { usePage } from '@inertiajs/react';
import { MonitorSmartphone } from 'lucide-react';
import IssueScreenDialog from '@/components/attendance/issue-screen-dialog';
import KioskHandoffDialog from '@/components/attendance/kiosk-handoff-dialog';
import KiosksTable from '@/components/attendance/kiosks-table';
import ScreenSteps from '@/components/attendance/screen-steps';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import type { KioskScreen, Paginated } from '@/types';

/**
 * A center's QR screens: a fixed tablet shows a code that changes; whoever marks scans it. Issued with a name, taken to the
 * tablet, renamed and revoked here; «Emitir pantalla» is outlined, since the page's one primary is «Agregar zona».
 */
export default function CenterScreens({
    kiosks,
    centerId,
    canManage,
    qrSeconds,
    active,
}: {
    kiosks: Paginated<KioskScreen>;
    centerId: string;
    canManage: boolean;
    qrSeconds: number;
    /** How many of the screens show the code. */
    active: number;
}) {
    const { kioskLink, kioskHandoff } = usePage().flash;
    const issue = canManage ? (
        <IssueScreenDialog centerId={centerId} />
    ) : undefined;
    const waiting = kiosks.data.some((screen) => screen.state === 'issued');

    return (
        <section
            aria-labelledby="pantallas"
            className="@container flex min-w-0 flex-col gap-4 card p-6"
        >
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="pantallas" className="text-card-title">
                        Pantallas del QR
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {`Una tableta fija muestra un código que cambia cada ${qrSeconds} s: quien marca lo escanea con su teléfono.`}
                    </p>
                </div>
                {kiosks.total > 0 && issue}
            </div>
            {kioskLink !== undefined && kioskHandoff !== undefined && (
                <KioskHandoffDialog
                    key={kioskLink}
                    link={kioskLink}
                    handoff={kioskHandoff}
                />
            )}
            {kiosks.total === 0 ? (
                <EmptyState
                    icon={MonitorSmartphone}
                    title="Sin pantallas del QR"
                    action={issue}
                >
                    Emite una y abre su enlace en la tableta de la entrada:
                    mostrará el código del centro sin cuenta ni contraseña.
                </EmptyState>
            ) : (
                // Wide, the steps to set a tablet sit beside the list of screens instead of above it; with none to set, the
                // list takes the whole card.
                <div
                    className={
                        waiting
                            ? 'grid items-start gap-4 @4xl:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] @4xl:gap-6'
                            : 'flex flex-col'
                    }
                >
                    {waiting && <ScreenSteps />}
                    <div className="flex min-w-0 flex-col gap-4 @4xl:col-start-2">
                        <KiosksTable
                            kiosks={kiosks.data}
                            canManage={canManage}
                            active={active}
                        />
                        <Pagination
                            page={kiosks}
                            label="Páginas de pantallas"
                            pinned={false}
                        />
                    </div>
                </div>
            )}
        </section>
    );
}
