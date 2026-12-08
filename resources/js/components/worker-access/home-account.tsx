import { Bell, KeyRound } from 'lucide-react';
import Initials from '@/components/humetria/initials';
import AccountLink from '@/components/worker-access/account-link';
import DeviceKeyCard from '@/components/worker-access/device-key-card';
import LeaveButton from '@/components/worker-access/leave-button';
import PersonHeading from '@/components/humetria/person-heading';
import PortalTabBar from '@/components/humetria/portal-tab-bar';
import WorkerFrame from '@/components/worker-frame';
import { usePassRenewal } from '@/hooks/use-pass-renewal';
import { show as notices } from '@/routes/portal/notice-preferences';
import type { PortalFrame, ProofStep } from '@/types';

const CAPTION = 'text-base font-medium text-muted-foreground';

/** Each page of the bar fades in as it opens. */
const PAGE =
    'flex w-full animate-in flex-col gap-6 duration-base ease-out fade-in';

/**
 * «Cuenta»: who entered, which notices also come by WhatsApp («Mis avisos»), a key for this device when they may add one,
 * the phone's own key to mark without a connection (plan B) and «Salir». Their weeks are the tab Mi semana, not a link here.
 */
export default function HomeAccount({
    company,
    name,
    slug,
    keyUrl,
    hasKey,
    deviceKey,
    frame,
    leaveUrl,
}: {
    company: string;
    name: string;
    slug: string;
    keyUrl: string | null;
    hasKey: boolean;
    deviceKey: {
        optionsUrl: string;
        storeUrl: string;
        proof: ProofStep;
    } | null;
    frame: PortalFrame;
    leaveUrl: string;
}) {
    usePassRenewal(slug);

    return (
        <WorkerFrame
            company={company}
            bar={<PortalTabBar current="account" frame={frame} />}
        >
            <div className={PAGE}>
                <PersonHeading title="Su cuenta" />
                <div className="flex items-center gap-3.5 card p-6">
                    <Initials name={name} className="size-12 text-base" />
                    <span className="flex min-w-0 flex-col">
                        <span className="text-base font-semibold">{name}</span>
                        <span className="text-base text-muted-foreground">
                            {company}
                        </span>
                    </span>
                </div>
                <section className="flex flex-col gap-2">
                    <h2 className={CAPTION}>Sus avisos</h2>
                    <AccountLink
                        href={notices.url(slug)}
                        icon={Bell}
                        title="Mis avisos"
                        detail="Elija cuáles le llegan también por WhatsApp"
                    />
                </section>
                {keyUrl !== null && (
                    <section className="flex flex-col gap-2">
                        <h2 className={CAPTION}>Entrar más rápido</h2>
                        <AccountLink
                            href={keyUrl}
                            icon={KeyRound}
                            title={
                                hasKey
                                    ? 'Agregar una llave aquí'
                                    : 'Crear una llave aquí'
                            }
                            detail="Entre con su huella, su rostro o su PIN, sin esperar un correo"
                        />
                    </section>
                )}
                {deviceKey !== null && (
                    <section className="flex flex-col gap-2">
                        <h2 className={CAPTION}>Marcar sin internet</h2>
                        <DeviceKeyCard slug={slug} {...deviceKey} />
                    </section>
                )}
                <section className="flex flex-col gap-2">
                    <h2 className={CAPTION}>Al terminar</h2>
                    <LeaveButton url={leaveUrl} slug={slug} />
                    <p className="text-base text-muted-foreground">
                        Sobre todo si usa un dispositivo compartido.
                    </p>
                </section>
            </div>
        </WorkerFrame>
    );
}
