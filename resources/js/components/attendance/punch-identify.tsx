import { UserRound } from 'lucide-react';
import LinkDeviceNote from '@/components/attendance/link-device-note';
import PunchFeedback from '@/components/attendance/punch-feedback';
import ToneTile from '@/components/humetria/tone-tile';
import WorkerFrame from '@/components/worker-frame';
import { Button } from '@/components/ui/button';
import { useIdentify } from '@/hooks/use-identify';
import { entryMessage } from '@/lib/worker-access/entry';

/**
 * Marcar on a phone that does not know the person (new, or after «Salir» or «No soy Ana»), spec 4 and board 4: one button,
 * «Identificarme», with how it is done under it, and only how to get a key. Until the phone knows who it is, nothing else: no
 * steps, no week, no position, no bar.
 */
export default function PunchIdentify({
    company,
    identify: urls,
    enterUrl,
}: {
    company: string;
    identify: { optionsUrl: string; enterUrl: string };
    /** The entrance: where a person without a key here asks for a link. */
    enterUrl: string;
}) {
    const { working, failure, identify } = useIdentify(urls);

    return (
        <WorkerFrame
            company={company}
            centered
            actions={
                <>
                    <Button
                        className="h-14 w-full text-lead font-semibold"
                        loading={working}
                        onClick={() => void identify()}
                    >
                        Identificarme
                    </Button>
                    <p className="text-center text-base text-muted-foreground">
                        Con su huella, su rostro o su PIN.
                    </p>
                </>
            }
        >
            <ToneTile icon={UserRound} size="portal" />
            <h1 className="text-title-portal text-balance">
                Marcar su jornada
            </h1>
            <p className="text-muted-foreground">
                Identifíquese para ver su siguiente paso. La próxima vez, este
                teléfono ya sabrá quién es.
            </p>
            <PunchFeedback
                feedback={
                    failure === null
                        ? null
                        : { kind: 'error', text: entryMessage(failure) }
                }
            />
            <LinkDeviceNote enterUrl={enterUrl} />
        </WorkerFrame>
    );
}
