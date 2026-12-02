import { Form, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import StackedTable from '@/components/humetria/stacked-table';
import NoticeTopicRow from '@/components/tenancy/notice-topic-row';
import NoticeTopicsFootnote from '@/components/tenancy/notice-topics-footnote';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { noticesPayload } from '@/lib/notice-topics';
import { update } from '@/routes/tenant/channels/notices';
import type { CompanyChannelsPage, NoticeTopicRow as Row } from '@/types';

/**
 * «Avisos»: per topic, whether it goes by WhatsApp too (the mail always goes) and whether the person may mute it, with what
 * it cost in the last 30 days and how many people muted it (a count, never who). The save is the owner's alone.
 */
export default function NoticeTopicsTable({
    page,
}: {
    page: CompanyChannelsPage;
}) {
    const tenantSlug = useTenantSlug();
    const { impersonator } = usePage().props;
    const [rows, setRows] = useState<Row[]>(page.noticeTopics);
    const change = (topic: Row['topic'], part: Partial<Row>) =>
        setRows(
            rows.map((row) =>
                row.topic === topic ? { ...row, ...part } : row,
            ),
        );

    return (
        <Form
            {...update.form(tenantSlug)}
            transform={() => noticesPayload(rows)}
            options={{ preserveScroll: true }}
            aria-labelledby="notices-title"
            className="grid gap-6"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <div className="grid gap-1">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h2 id="notices-title" className="text-card-title">
                                Avisos
                            </h2>
                            {page.consentPaused && (
                                <Badge variant="warning">En pausa</Badge>
                            )}
                        </div>
                        <p className="max-w-[620px] text-muted-foreground">
                            Qué temas salen también por WhatsApp. El correo de
                            cada aviso llega siempre: apagar WhatsApp en un tema
                            solo quita ese canal.
                        </p>
                    </div>
                    {page.consentPaused && (
                        <Notice>
                            Mientras WhatsApp esté en pausa, todos los avisos
                            salen solo por correo.
                        </Notice>
                    )}
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Temas de avisos
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Tema</TableHead>
                                <TableHead>WhatsApp</TableHead>
                                <TableHead>La persona puede apagarlo</TableHead>
                                <TableHead className="text-right">
                                    Costo al mes
                                </TableHead>
                                <TableHead className="pr-6 text-right">
                                    Lo apagaron
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row) => (
                                <NoticeTopicRow
                                    key={row.topic}
                                    row={row}
                                    onChange={(part) => change(row.topic, part)}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <InputError message={errors['topics']} />
                    <NoticeTopicsFootnote page={page} />
                    {impersonator === null && (
                        <div className="flex justify-end border-t pt-4">
                            <Button
                                loading={processing}
                                done={recentlySuccessful}
                            >
                                Guardar avisos
                            </Button>
                        </div>
                    )}
                </>
            )}
        </Form>
    );
}
