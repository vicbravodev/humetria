import { useState } from 'react';
import BottomSheet from '@/components/humetria/bottom-sheet';
import Notice from '@/components/humetria/notice';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { Button } from '@/components/ui/button';
import { downloadRecord, recordAddress } from '@/lib/attendance/my-record';
import type { RecordOffer } from '@/lib/attendance/my-record';

/**
 * The sheet of «Mi registro» (board 5): which period, last month by default; «Descargar PDF» prepares it and the phone
 * downloads it; when it could not, it says so and tries again from the same sheet.
 */
export default function MyRecordSheet({
    offer,
    open,
    onClose,
}: {
    offer: RecordOffer;
    open: boolean;
    onClose: () => void;
}) {
    const [period, setPeriod] = useState('last_month');
    const [state, setState] = useState<'idle' | 'preparing' | 'failed'>('idle');

    const close = () => {
        setState('idle');
        onClose();
    };
    const download = () => {
        setState('preparing');
        void downloadRecord(recordAddress(offer.url, period)).then((done) =>
            done ? close() : setState('failed'),
        );
    };

    return (
        <BottomSheet
            open={open}
            onOpenChange={(open) => {
                if (!open) {
                    close();
                }
            }}
            title="Descargar mi registro"
            description="Se descarga en este teléfono, como cualquier archivo."
        >
            <div className="flex flex-col gap-4">
                <OptionCardGroup
                    name="period"
                    legend="¿Qué periodo?"
                    options={offer.periods}
                    value={period}
                    onChange={setPeriod}
                />
                {state === 'failed' && (
                    <Notice size="portal">
                        No se pudo preparar su PDF. Revise su conexión e
                        inténtelo de nuevo.
                    </Notice>
                )}
                <Button
                    size="lg"
                    loading={state === 'preparing'}
                    onClick={download}
                >
                    {state === 'failed' ? 'Intentar de nuevo' : 'Descargar PDF'}
                </Button>
                {state === 'preparing' && (
                    <p
                        role="status"
                        className="text-base text-muted-foreground"
                    >
                        Preparando su PDF…
                    </p>
                )}
            </div>
        </BottomSheet>
    );
}
