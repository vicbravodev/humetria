import SwitchField from '@/components/humetria/switch-field';

/**
 * Whether a QR screen also takes marks with a badge and a PIN (criterio 4.2): off unless RH turns it on. It sends `1` or `0`, so
 * turning it off is said too.
 */
export default function ScreenPunchField({
    defaultChecked = false,
}: {
    defaultChecked?: boolean;
}) {
    return (
        <SwitchField
            id="screen-may-punch"
            name="may_punch"
            label="Permitir marcar aquí con gafete y PIN"
            hint="Quien no usa teléfono marca en esta tableta con el gafete que le das y un PIN que elige. Apagado, la pantalla solo muestra el código."
            defaultChecked={defaultChecked}
        />
    );
}
