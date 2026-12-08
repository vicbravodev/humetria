import LinkDeviceNote from '@/components/attendance/link-device-note';
import PunchFeedback from '@/components/attendance/punch-feedback';
import WorkerFrame from '@/components/worker-frame';
import PersonHeading from '@/components/humetria/person-heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useIdentify } from '@/hooks/use-identify';
import { TIME_RECORD } from '@/lib/attendance/punch-view';
import { entryMessage } from '@/lib/worker-access/entry';

/**
 * Marcar on a phone that does not know the person (new, or after «Salir» or «¿No es usted?»), spec 4: one button,
 * «Identificarme», and under it only how to get a key. Until the phone knows who it is, nothing else: no steps, no week, no
 * position, no bar. «Atrás» goes back to the entrance.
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
            area={TIME_RECORD}
            back={enterUrl}
            actions={
                <Button
                    className="h-14 w-full text-lead font-semibold"
                    disabled={working}
                    onClick={() => void identify()}
                >
                    {working && <Spinner className="size-6" />}
                    Identificarme
                </Button>
            }
        >
            <div className="flex w-full max-w-md flex-col gap-4">
                <PersonHeading title="Marcar su jornada">
                    Primero identifíquese con su huella, su rostro o su PIN.
                    Después verá lo que le toca marcar.
                </PersonHeading>
                <PunchFeedback
                    feedback={
                        failure === null
                            ? null
                            : { kind: 'error', text: entryMessage(failure) }
                    }
                />
                <LinkDeviceNote enterUrl={enterUrl} />
            </div>
        </WorkerFrame>
    );
}
