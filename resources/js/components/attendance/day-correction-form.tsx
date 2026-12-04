import DayCorrectionRows from '@/components/attendance/day-correction-rows';
import DayCorrectionVerdict from '@/components/attendance/day-correction-verdict';
import CorrectionReasonField from '@/components/attendance/correction-reason-field';
import { Button } from '@/components/ui/button';
import { SheetClose } from '@/components/ui/sheet';
import { useDayRows } from '@/hooks/use-day-rows';
import type { DayDraft } from '@/lib/attendance/correction';
import { dayChanges } from '@/lib/attendance/day-correction';
import {
    dayMisfit,
    misfitHelp,
    previewText,
    sendBlocked,
} from '@/lib/attendance/day-verdict';
import type { DayAsk } from '@/lib/attendance/day-ask';

/**
 * The marks of the day to change or add, why, and how the day would read. Hours that do not fit are said here and cannot
 * be sent; sending asks for the fingerprint, face or PIN once.
 */
export default function DayCorrectionForm({
    ask,
    working,
    onSend,
}: {
    ask: DayAsk;
    working: boolean;
    onSend: (draft: DayDraft) => void;
}) {
    const day = useDayRows(ask);
    const read = ask.read;
    const blocked = sendBlocked(day.rows, read);
    // Only a day that was read is judged here: unread, the server says.
    const misfit = read ? dayMisfit(day.rows) : null;

    return (
        <form
            aria-label="Corregir el día"
            className="flex flex-col gap-4"
            onSubmit={(event) => {
                event.preventDefault();

                if (!blocked) {
                    onSend({
                        date: ask.day.date,
                        changes: dayChanges(day.rows),
                        reason: day.reason,
                    });
                }
            }}
        >
            <DayCorrectionRows day={day} misfit={misfit?.key ?? null} />
            <CorrectionReasonField
                value={day.reason}
                onChange={day.setReason}
            />
            {read && (
                <DayCorrectionVerdict
                    problem={misfit?.why ?? null}
                    help={misfit === null ? null : misfitHelp(day.rows)}
                    preview={previewText(day.rows)}
                />
            )}
            <div className="flex flex-col gap-2.5">
                <Button
                    type="submit"
                    className="h-14 w-full text-lead font-semibold aria-disabled:opacity-50"
                    aria-disabled={blocked}
                    disabled={working}
                >
                    Enviar la corrección del día
                </Button>
                {/* Closes through its sheet (BottomSheet): with something written it asks first. */}
                <SheetClose asChild>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-14 w-full text-lead"
                        disabled={working}
                    >
                        Cancelar
                    </Button>
                </SheetClose>
            </div>
        </form>
    );
}
