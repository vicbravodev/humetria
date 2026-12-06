import { Head, setLayoutProps } from '@inertiajs/react';
import OvertimeQueue from '@/components/attendance/overtime-queue';
import PageHeader from '@/components/humetria/page-header';
import ReadOnlyNotice from '@/components/humetria/read-only-notice';
import { attendanceTrail } from '@/lib/attendance/trail';
import type { OvertimeProps } from '@/types';

/** «Horas extra» (criterio 2.10, board HorasExtra): the days with overtime that wait for RH's decision, and the decided ones. */
export default function Overtime(props: OvertimeProps) {
    setLayoutProps({ breadcrumbs: attendanceTrail('Horas extra') });

    return (
        <>
            <Head title="Horas extra" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Horas extra"
                    description="Días con tiempo extra que esperan tu decisión. Las horas se registran igual, las autorices o no."
                />
                {!props.canDecide && <ReadOnlyNotice />}
                <OvertimeQueue queue={props} />
            </div>
        </>
    );
}
