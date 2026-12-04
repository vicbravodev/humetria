import { PencilLine } from 'lucide-react';
import { useState } from 'react';
import ReportCorrectSheet from '@/components/attendance/report-correct-sheet';
import RowMenu from '@/components/humetria/row-menu';
import type { ReportMark } from '@/types';

/** «⋯» of a day of the report: correcting one of its marks is rare, so it waits in the menu (criterio 5.4). */
export default function ReportDayMenu({
    label,
    date,
    marks,
}: {
    /** «Acciones del lunes 23 de noviembre de Ana López». */
    label: string;
    date: string;
    marks: ReportMark[];
}) {
    const [open, setOpen] = useState(false);

    if (marks.length === 0) {
        return null;
    }

    return (
        <>
            <RowMenu
                label={label}
                items={[
                    {
                        label: 'Corregir una marca',
                        icon: PencilLine,
                        onSelect: () => setOpen(true),
                    },
                ]}
            />
            <ReportCorrectSheet
                date={date}
                marks={marks}
                open={open}
                onOpenChange={setOpen}
            />
        </>
    );
}
