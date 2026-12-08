import { ChevronRight, WifiOff } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import DeviceKeyCard from '@/components/worker-access/device-key-card';
import type { ProofStep } from '@/types';

/**
 * «Marcar sin internet» in «Cuenta» (board 5): a row like «Mis avisos» that opens, in place, how to prepare this phone (plan B),
 * with everything it says.
 */
export default function AccountOfflineRow({
    slug,
    deviceKey,
}: {
    slug: string;
    deviceKey: { optionsUrl: string; storeUrl: string; proof: ProofStep };
}) {
    return (
        <details className="group flex flex-col gap-3">
            <summary className="flex min-h-16 cursor-pointer list-none items-center gap-3.5 card p-6 transition-colors duration-fast ease-out hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                <IconTile icon={WifiOff} />
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="text-base font-semibold">
                        Marcar sin internet
                    </span>
                    <span className="text-base text-muted-foreground">
                        Prepare este teléfono
                    </span>
                </span>
                <ChevronRight
                    aria-hidden="true"
                    className="size-5 shrink-0 text-muted-foreground transition-transform duration-base ease-out group-open:rotate-90 motion-reduce:transition-none"
                />
            </summary>
            <div className="pt-3">
                <DeviceKeyCard slug={slug} {...deviceKey} />
            </div>
        </details>
    );
}
