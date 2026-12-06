import { useState } from 'react';
import OvertimeChooseAll from '@/components/attendance/overtime-choose-all';
import OvertimeDialog, {
    type OvertimeChoice,
} from '@/components/attendance/overtime-dialog';
import OvertimeEmpty from '@/components/attendance/overtime-empty';
import OvertimeTable from '@/components/attendance/overtime-table';
import OvertimeToolbar from '@/components/attendance/overtime-toolbar';
import BulkBar from '@/components/humetria/bulk-bar';
import Pagination from '@/components/humetria/pagination';
import { Button } from '@/components/ui/button';
import { useOfflineSelection } from '@/hooks/use-offline-selection';
import { overtimeKey, overtimeTotal } from '@/lib/attendance/overtime';
import type { OvertimeProps } from '@/types';

/**
 * The days with overtime of a tab, a page at a time (board HorasExtra). Whoever decides chooses days of Pendientes and
 * authorizes them, or not, together; any row opens the reason of its own verdict. The choice stays on its page.
 */
export default function OvertimeQueue({ queue }: { queue: OvertimeProps }) {
    const { tab, search, counts, required, canDecide, days } = queue;
    const selection = useOfflineSelection(days.data.map(overtimeKey));
    const [choice, setChoice] = useState<OvertimeChoice | null>(null);
    const chosen = days.data.filter((day) =>
        selection.ids.includes(overtimeKey(day)),
    );
    const choosing = canDecide && tab === 'pending';
    const choose = (verdict: OvertimeChoice['verdict']) =>
        setChoice({ verdict, days: chosen });

    return (
        <div className="flex flex-col gap-4">
            {required && (
                <OvertimeToolbar tab={tab} search={search} counts={counts} />
            )}
            {days.total === 0 ? (
                <OvertimeEmpty required={required} tab={tab} search={search} />
            ) : (
                <>
                    {choosing && (
                        <OvertimeChooseAll
                            all={selection.all}
                            onToggleAll={selection.toggleAll}
                        />
                    )}
                    <div className="overflow-hidden card">
                        <OvertimeTable
                            days={days.data}
                            selection={choosing ? selection : null}
                            onDecide={canDecide ? setChoice : null}
                        />
                        <BulkBar
                            count={chosen.length}
                            one="día elegido"
                            many="días elegidos"
                            detail={
                                <span className="ph-mask">
                                    {overtimeTotal(chosen)}
                                </span>
                            }
                            onClear={selection.clear}
                        >
                            <Button onClick={() => choose('authorized')}>
                                Autorizar días
                            </Button>
                            <Button
                                variant="outline"
                                onClick={() => choose('not_authorized')}
                            >
                                No autorizar
                            </Button>
                        </BulkBar>
                    </div>
                    <Pagination
                        page={days}
                        label="Páginas de días con horas extra"
                        pinned={false}
                    />
                </>
            )}
            {choice !== null && (
                <OvertimeDialog
                    choice={choice}
                    onOpenChange={(open) => !open && setChoice(null)}
                    onAccepted={selection.clear}
                />
            )}
        </div>
    );
}
