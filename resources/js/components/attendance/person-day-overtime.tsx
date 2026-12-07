import { useState } from 'react';
import OvertimeApprovalBadge from '@/components/attendance/overtime-approval-badge';
import OvertimeDialog from '@/components/attendance/overtime-dialog';
import type { OvertimeChoice } from '@/components/attendance/overtime-dialog';
import { Button } from '@/components/ui/button';
import type { PersonDay } from '@/types';

const VERDICTS: OvertimeChoice['verdict'][] = ['authorized', 'not_authorized'];

/**
 * Where the authorization of the day's overtime stands, RH's reason and, for whoever manages the registro, the verdict a
 * pending day can take or the other one of a decided day, with the dialog of «Horas extra». Nothing on a day without it.
 */
export default function PersonDayOvertime({
    day,
    person,
}: {
    day: PersonDay;
    person: { id: string; name: string; canManage: boolean };
}) {
    const [verdict, setVerdict] = useState<OvertimeChoice['verdict'] | null>(
        null,
    );
    const approval = day.overtimeApproval ?? null;

    if (approval === null) {
        return null;
    }

    const verdicts = VERDICTS.filter(
        (choice) => person.canManage && choice !== approval.status,
    );

    return (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
            <OvertimeApprovalBadge approval={approval} />
            {approval.reason !== null && (
                <span className="text-sm text-pretty">
                    Motivo: {approval.reason}
                </span>
            )}
            {verdicts.map((choice) => (
                <Button
                    key={choice}
                    size="sm"
                    variant={choice === 'authorized' ? 'outline' : 'ghost'}
                    onClick={() => setVerdict(choice)}
                >
                    {choice === 'authorized' ? 'Autorizar' : 'No autorizar'}
                </Button>
            ))}
            {verdict !== null && (
                <OvertimeDialog
                    choice={{
                        verdict,
                        days: [
                            {
                                employeeId: person.id,
                                name: person.name,
                                date: day.date,
                                minutes: day.overtimeMinutes,
                            },
                        ],
                    }}
                    onOpenChange={(open) => !open && setVerdict(null)}
                    onAccepted={() => setVerdict(null)}
                />
            )}
        </div>
    );
}
