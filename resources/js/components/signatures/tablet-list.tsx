import GroupedList from '@/components/humetria/grouped-list';
import ListRow from '@/components/humetria/list-row';
import Notice from '@/components/humetria/notice';
import TabletFrame from '@/components/signatures/tablet-frame';
import { Button } from '@/components/ui/button';
import type { TabletListed, TabletRow } from '@/lib/signatures/tablet';

/**
 * «Documentos por firmar» (board «Tableta»): the person's documents signed on the tablet, each one opened to read and sign; the
 * screen closes by itself and asks the PIN again to sign. «Terminar» forgets the person and goes back to the center's code.
 */
export default function TabletList({
    listed,
    notice,
    idleSeconds,
    idle,
    busy,
    onOpen,
    onLeave,
}: {
    listed: TabletListed;
    notice: string | null;
    idleSeconds: number;
    idle: string | null;
    busy: boolean;
    onOpen: (row: TabletRow) => void;
    onLeave: () => void;
}) {
    const empty = listed.documents.length === 0;

    return (
        <TabletFrame
            title="Documentos por firmar"
            lead={
                empty
                    ? `${listed.name}, no tiene documentos por firmar en la tableta.`
                    : `${listed.name}, abra un documento para leerlo y firmarlo.`
            }
            idle={idle}
        >
            {notice !== null && (
                <Notice
                    tone="warning"
                    size="portal"
                    className="w-full text-left"
                >
                    {notice}
                </Notice>
            )}
            {!empty && (
                <>
                    <Notice
                        tone="info"
                        size="portal"
                        className="w-full text-left"
                    >
                        Esta pantalla se cierra sola a los {idleSeconds} s sin
                        uso. Para firmar se le pedirá su PIN otra vez.
                    </Notice>
                    <div className="w-full text-left">
                        <GroupedList label="Documentos por firmar">
                            {listed.documents.map((row) => (
                                <ListRow
                                    key={`${row.kind}/${row.reference}`}
                                    title={row.title}
                                    meta={row.label}
                                    onSelect={() => !busy && onOpen(row)}
                                />
                            ))}
                        </GroupedList>
                    </div>
                </>
            )}
            <Button
                variant="outline"
                size="lg"
                className="h-14 w-full text-lg"
                onClick={onLeave}
            >
                Terminar
            </Button>
        </TabletFrame>
    );
}
