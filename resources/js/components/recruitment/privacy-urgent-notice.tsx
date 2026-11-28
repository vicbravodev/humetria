import { router } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import {
    deliveryNote,
    urgentFollowUp,
    urgentNotice,
} from '@/lib/recruitment/privacy';
import type { DataRequestRow } from '@/types';

/**
 * The request due first, when 5 days or fewer remain: answer it, or, once answered and still owed (R28), send the answer
 * again or record how it reached the person. Nothing when it is not close.
 */
export default function PrivacyUrgentNotice({
    request,
    today,
    onAnswer,
    onDeliver,
}: {
    request: DataRequestRow | undefined;
    today: string;
    onAnswer: (request: DataRequestRow) => void;
    onDeliver: (request: DataRequestRow) => void;
}) {
    const notice = urgentNotice(request, today);

    if (request === undefined || notice === null) {
        return null;
    }

    if (urgentFollowUp(request) === 'answer') {
        return (
            <Notice
                action={
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onAnswer(request)}
                    >
                        Atender ahora
                    </Button>
                }
            >
                <strong>{notice}</strong> Exporta sus datos (CV, respuestas,
                notas, evaluaciones y la de la IA) y mándaselos desde su
                solicitud.
            </Notice>
        );
    }

    const resend = request.noEmail ? null : request.resendUrl;

    return (
        <Notice
            action={
                <span className="flex flex-wrap gap-2">
                    {resend !== null && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.post(
                                    resend,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Reenviar respuesta
                        </Button>
                    )}
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => onDeliver(request)}
                    >
                        Registrar entrega por otro medio
                    </Button>
                </span>
            }
        >
            <strong>{notice}</strong> {deliveryNote(request)}.
        </Notice>
    );
}
