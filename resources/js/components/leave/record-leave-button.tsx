import { useState } from 'react';
import RecordLeaveForm from '@/components/leave/record-leave-form';
import { Button } from '@/components/ui/button';
import { balanceHint } from '@/lib/leave/balances';
import type { LeaveRecordPerson, LeaveTypeOption } from '@/types';

/**
 * «Registrar ausencia» for one person, with the panel it opens: the primary of their record and the next step of their
 * requests while they have none.
 */
export default function RecordLeaveButton({
    person,
    types,
    balance,
    className,
}: {
    person: LeaveRecordPerson;
    types: LeaveTypeOption[];
    balance: { available: number; waiting: number };
    className?: string;
}) {
    const [recording, setRecording] = useState(false);

    return (
        <>
            <Button
                type="button"
                onClick={() => setRecording(true)}
                className={className}
            >
                Registrar ausencia
            </Button>
            <RecordLeaveForm
                open={recording}
                onOpenChange={setRecording}
                types={types}
                person={{
                    value: person.id,
                    label: person.name,
                    hint: balanceHint(balance.available, balance.waiting),
                }}
            />
        </>
    );
}
