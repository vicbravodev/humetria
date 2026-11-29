import Notice from '@/components/humetria/notice';

/**
 * What the person reads when their answers could not go out for lack of signal. The personal link sends by itself when it
 * is back (`resends`); an open link or a tablet waits for the person to send again, so nothing counts twice.
 */
export default function RespondOffline({ resends }: { resends: boolean }) {
    return (
        <Notice>
            <strong>Sin conexión:</strong>{' '}
            {resends
                ? 'se enviará sola cuando vuelva la señal. Sus respuestas siguen en este teléfono.'
                : 'sus respuestas no se enviaron y siguen en pantalla. Cuando vuelva la señal, toque «Enviar respuestas».'}
        </Notice>
    );
}
