import { SwitchField } from 'humetria';

// A setting inside a form: its name and what it does at the left, the switch at the right.
export const On = () => (
    <div className="w-[480px]">
        <SwitchField
            id="policy-accept-up-to-cap"
            name="accept_up_to_cap"
            label="Al pasar el tope, permitir aceptar hasta el tope"
            hint="Contabilidad puede aceptar un comprobante que se pasa del tope: la diferencia la cubre la persona."
            defaultChecked
        />
    </div>
);

export const Off = () => (
    <div className="w-[480px]">
        <SwitchField
            id="policy-require-invoice"
            name="require_invoice"
            label="Pedir factura en todos los gastos"
            hint="Apagado, los gastos menores al monto sin factura se comprueban con ticket."
            defaultChecked={false}
        />
    </div>
);
