import KpiCard from '@/components/humetria/kpi-card';
import ProgressBar from '@/components/humetria/progress-bar';
import { todayKpis } from '@/lib/attendance/overview-today';
import type { OverviewToday as Today } from '@/types';

/**
 * «Hoy» (board Resumen): who has not arrived, who came late and yesterday's days left with no end, each center read in its
 * own zone. Counts only, never whom.
 */
export default function OverviewToday({ today }: { today: Today }) {
    const { notArrived, late, open } = todayKpis(today);

    return (
        <div className="grid grid-cols-1 gap-4 @xl:grid-cols-3">
            <KpiCard
                label="Sin llegar"
                value={<span className="ph-mask">{notArrived.value}</span>}
                meter={
                    notArrived.expected > 0 && (
                        <ProgressBar
                            value={notArrived.arrived}
                            max={notArrived.expected}
                            label="Ya llegaron"
                        />
                    )
                }
                note={<span className="ph-mask">{notArrived.note}</span>}
            />
            <KpiCard
                label="Con retardo"
                value={<span className="ph-mask">{late.value}</span>}
                note={late.note}
            />
            <KpiCard
                label="Jornadas abiertas de ayer"
                value={<span className="ph-mask">{open.value}</span>}
                note={open.note}
            />
        </div>
    );
}
