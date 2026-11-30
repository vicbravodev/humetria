import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { WordedRequestKind } from '@/hooks/use-candidate-data-request';
import { useCandidateDataRequest } from '@/hooks/use-candidate-data-request';

const MAX = 500;

const WORDING: Record<
    WordedRequestKind,
    { title: string; description: string; label: string }
> = {
    rectification: {
        title: 'Corregir mis datos',
        description:
            'Díganos qué dato está mal y cuál es el correcto. La empresa lo corrige y le responde por correo.',
        label: 'Qué hay que corregir',
    },
    opposition: {
        title: 'Oponerme al uso de mis datos',
        description:
            'Díganos para qué no quiere que usemos sus datos. La empresa le responde por correo.',
        label: 'A qué uso se opone',
    },
};

/** «Corregir mis datos» and «Oponerme al uso de mis datos»: what the person asks, in their words, up to 500 characters. */
export default function CandidateRequestDialog({
    kind,
    url,
    days,
    onClose,
}: {
    kind: WordedRequestKind;
    url: string;
    days: number;
    onClose: () => void;
}) {
    const request = useCandidateDataRequest(url, kind, onClose);
    const wording = WORDING[kind];

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{wording.title}</DialogTitle>
                    <DialogDescription>
                        {wording.description} Responde en {days} días.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="flex flex-col gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        request.send();
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="request-details">{wording.label}</Label>
                        <Textarea
                            id="request-details"
                            rows={5}
                            maxLength={MAX}
                            value={request.details}
                            onChange={(event) =>
                                request.setDetails(event.target.value)
                            }
                            aria-invalid={request.error !== undefined}
                            aria-describedby="request-details-hint"
                        />
                        <div
                            id="request-details-hint"
                            className="flex items-start justify-between gap-3 text-sm text-muted-foreground"
                        >
                            {request.error === undefined ? (
                                <span>
                                    No escriba datos de salud ni otros
                                    sensibles.
                                </span>
                            ) : (
                                <InputError message={request.error} />
                            )}
                            <span className="tabular-nums">
                                {request.details.length} de {MAX}
                            </span>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-12 text-base"
                            onClick={onClose}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            className="h-12 text-base"
                            disabled={request.processing}
                        >
                            Enviar solicitud
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
