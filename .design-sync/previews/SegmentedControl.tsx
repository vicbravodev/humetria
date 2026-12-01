import { SegmentedControl } from 'humetria';
import { useState } from 'react';

// Portal, new expense: two choices with a line under each, the chosen one raised.
export const Kind = () => {
    const [kind, setKind] = useState<'advance' | 'reimbursement'>('advance');

    return (
        <div className="w-80">
            <SegmentedControl
                name="kind"
                label="Tipo de solicitud"
                options={[
                    { value: 'advance', label: 'Anticipo', hint: 'Aún no lo paga' },
                    { value: 'reimbursement', label: 'Reembolso', hint: 'Ya lo pagó' },
                ]}
                value={kind}
                onChange={setKind}
            />
        </div>
    );
};

export const ThreeChoices = () => {
    const [paid, setPaid] = useState<'card' | 'cash' | 'transfer'>('cash');

    return (
        <div className="w-80">
            <SegmentedControl
                label="Cómo lo pagó"
                options={[
                    { value: 'card', label: 'Tarjeta' },
                    { value: 'cash', label: 'Efectivo' },
                    { value: 'transfer', label: 'Transferencia' },
                ]}
                value={paid}
                onChange={setPaid}
            />
        </div>
    );
};
