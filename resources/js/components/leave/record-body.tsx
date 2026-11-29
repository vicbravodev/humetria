import RecordLeaveButton from '@/components/leave/record-leave-button';
import RecordRequests from '@/components/leave/record-requests';
import RecordStatements from '@/components/leave/record-statements';
import CountTabs from '@/components/humetria/count-tabs';
import LedgerTable from '@/components/leave/ledger-table';
import PeriodTimeline from '@/components/leave/period-timeline';
import { useHashTab } from '@/hooks/use-hash-tab';
import { tabCounts } from '@/lib/leave/record';
import type {
    LeaveLedgerEntry,
    LeaveRecordPeriod,
    LeaveRecordPerson,
    LeaveRecordRequest,
    LeaveRecordStatement,
    LeaveTypeOption,
    Paginated,
} from '@/types';

type RecordTab = 'movements' | 'requests' | 'statements' | 'periods';

const KEYS: readonly RecordTab[] = [
    'movements',
    'requests',
    'statements',
    'periods',
];

const LABELS: Record<RecordTab, string> = {
    movements: 'Movimientos',
    requests: 'Solicitudes',
    statements: 'Constancias',
    periods: 'Periodos',
};

/** What sits under the period of the record: a tab each for the movements, the requests, the statements and the periods. */
export default function RecordBody({
    canManage,
    periods,
    entries,
    requests,
    statements,
    onAdjust,
    person,
    types,
    balance,
}: {
    canManage: boolean;
    periods: LeaveRecordPeriod[];
    entries: Paginated<LeaveLedgerEntry>;
    requests: Paginated<LeaveRecordRequest>;
    statements: LeaveRecordStatement[];
    onAdjust: (period: LeaveRecordPeriod) => void;
    /** Whose record it is, for «Registrar ausencia»: the next step of the requests while there is none, to whoever manages. */
    person: LeaveRecordPerson;
    types: LeaveTypeOption[];
    balance: { available: number; waiting: number };
}) {
    const [tab, setTab] = useHashTab<RecordTab>('movements', KEYS, '');
    const counts = tabCounts({
        movements: entries.total,
        requests: requests.total,
        statements,
        periods: periods.length,
    });

    return (
        <section className="flex flex-col gap-4">
            <CountTabs
                label="Expediente de vacaciones"
                id="record"
                views={KEYS.map((key) => ({
                    key,
                    label: LABELS[key],
                    count: counts[key],
                }))}
                selected={tab}
                onSelect={setTab}
            >
                {tab === 'movements' && <LedgerTable entries={entries} />}
                {tab === 'requests' && (
                    <RecordRequests
                        requests={requests}
                        {...(canManage
                            ? {
                                  record: (
                                      <RecordLeaveButton
                                          person={person}
                                          types={types}
                                          balance={balance}
                                      />
                                  ),
                              }
                            : {})}
                    />
                )}
                {tab === 'statements' && (
                    <RecordStatements statements={statements} />
                )}
                {tab === 'periods' && (
                    <PeriodTimeline
                        periods={periods}
                        onAdjust={canManage ? onAdjust : undefined}
                    />
                )}
            </CountTabs>
        </section>
    );
}
