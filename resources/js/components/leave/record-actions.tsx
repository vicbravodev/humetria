import { FilePen } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import RecordLeaveButton from '@/components/leave/record-leave-button';
import type {
    LeaveRecordPeriod,
    LeaveRecordPerson,
    LeaveTypeOption,
} from '@/types';

/** What RH does from a record: «Registrar ausencia» (the primary) and, in the menu, adjust the days of the current period. */
export default function RecordActions({
    person,
    types,
    current,
    balance,
    onAdjust,
}: {
    person: LeaveRecordPerson;
    types: LeaveTypeOption[];
    current: LeaveRecordPeriod | undefined;
    balance: { available: number; waiting: number };
    onAdjust: (period: LeaveRecordPeriod) => void;
}) {
    return (
        <>
            {current !== undefined && (
                <RowMenu
                    label="Más acciones del expediente"
                    items={[
                        {
                            label: 'Ajustar días',
                            icon: FilePen,
                            onSelect: () => onAdjust(current),
                        },
                    ]}
                />
            )}
            <RecordLeaveButton
                person={person}
                types={types}
                balance={balance}
                className="max-sm:h-11 max-sm:flex-1"
            />
        </>
    );
}
