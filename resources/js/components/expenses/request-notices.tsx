import Notice from '@/components/humetria/notice';

/**
 * Why whoever approves as accounting does not decide this request: they asked for it, or no active person of the
 * company has their email, so the platform cannot tell them apart from whoever asked (money A4).
 */
export default function RequestNotices({
    ownRequest,
    unlinked,
}: {
    ownRequest: boolean;
    unlinked: boolean;
}) {
    if (ownRequest) {
        return (
            <Notice>
                Tú pediste esta solicitud: la decide otra persona de
                contabilidad o el dueño de la empresa.
            </Notice>
        );
    }

    if (unlinked) {
        return (
            <Notice>
                Para decidir en contabilidad, tu correo debe ser el de una
                persona activa de la plantilla: así la plataforma sabe que no
                decides lo que tú pediste. Pide a Recursos Humanos que lo
                registre en tu ficha.
            </Notice>
        );
    }

    return null;
}
