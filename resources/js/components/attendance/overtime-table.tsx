import OvertimeRow from '@/components/attendance/overtime-row';
import type { OvertimeChoice } from '@/components/attendance/overtime-dialog';
import ChooseBox from '@/components/humetria/choose-box';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { overtimeKey } from '@/lib/attendance/overtime';
import type { OvertimeDayRow } from '@/types';

/** The rows chosen on the page and how to change them; null where nothing is chosen (Decididas, or who only reads). */
export type OvertimeSelection = {
    ids: string[];
    all: boolean;
    toggle: (id: string, checked: boolean) => void;
    toggleAll: (checked: boolean) => void;
};

/** A page of days with overtime (board HorasExtra): a muted table on a wide desk, a card per day up to 1280 px (beside the menu its six columns would push the verdicts out of view). */
export default function OvertimeTable({
    days,
    selection,
    onDecide,
}: {
    days: OvertimeDayRow[];
    selection: OvertimeSelection | null;
    /** Opens the reason of a verdict on one day; null for whoever only reads. */
    onDecide: ((choice: OvertimeChoice) => void) | null;
}) {
    return (
        <StackedTable below="xl">
            <TableHeader className="bg-muted">
                <TableRow>
                    {selection !== null && (
                        <TableHead className="w-11 pl-4">
                            <ChooseBox
                                checked={selection.all}
                                onChange={selection.toggleAll}
                                name="Elegir todos los días de la página"
                            />
                        </TableHead>
                    )}
                    <TableHead>Persona</TableHead>
                    <TableHead>Día</TableHead>
                    <TableHead>Tiempo extra</TableHead>
                    <TableHead>Estado</TableHead>
                    {onDecide !== null && (
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {days.map((day) => (
                    <OvertimeRow
                        key={overtimeKey(day)}
                        day={day}
                        actions={
                            onDecide === null
                                ? null
                                : {
                                      chosen:
                                          selection === null
                                              ? null
                                              : selection.ids.includes(
                                                    overtimeKey(day),
                                                ),
                                      onChoose: (checked) =>
                                          selection?.toggle(
                                              overtimeKey(day),
                                              checked,
                                          ),
                                      onDecide: (verdict) =>
                                          onDecide({ verdict, days: [day] }),
                                  }
                        }
                    />
                ))}
            </TableBody>
        </StackedTable>
    );
}
