import SegmentedControl from '@/components/humetria/segmented-control';
import type { PortalExpenseRequest } from '@/types';

type Kind = PortalExpenseRequest['kind'];

/** What the person asks for (lienzo PortalNueva): an advance, money before spending, or a reimbursement of what they paid. */
export default function PortalKindField({
    value,
    onChange,
}: {
    value: Kind;
    onChange: (kind: Kind) => void;
}) {
    return (
        <SegmentedControl
            name="kind"
            label="¿Qué necesita?"
            options={[
                { value: 'advance', label: 'Anticipo', hint: 'Dinero antes' },
                {
                    value: 'reimbursement',
                    label: 'Reembolso',
                    hint: 'Ya lo pagó',
                },
            ]}
            value={value}
            onChange={onChange}
        />
    );
}
