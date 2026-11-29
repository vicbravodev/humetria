import { Form } from '@inertiajs/react';
import { useState } from 'react';
import BottomSheet from '@/components/humetria/bottom-sheet';
import PortalNoticeFields from '@/components/telework/portal/portal-notice-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/portal/notices';
import type { NoticeKindValue } from '@/types';

/** The form of one written notice, as a sheet from the bottom; the person is whoever owns the link, so the name is shown and not typed. */
export default function PortalNoticeDialog({
    slug,
    kind,
    title,
    name,
    today,
    states,
}: {
    slug: string;
    kind: NoticeKindValue;
    title: string;
    name: string;
    today: string;
    states: Record<string, string>;
}) {
    const [open, setOpen] = useState(false);

    return (
        <BottomSheet
            title={title}
            description={`Aviso de ${name}. Queda constancia de la fecha, la hora y la dirección IP desde la que lo envía.`}
            open={open}
            onOpenChange={setOpen}
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline" className="h-12 text-base">
                        Escribir este aviso
                    </Button>
                </SheetTrigger>
            }
        >
            <Form
                {...store.form({ tenant: slug })}
                noValidate
                onSuccess={() => setOpen(false)}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="kind" value={kind} />
                        <PortalNoticeFields
                            kind={kind}
                            today={today}
                            states={states}
                            errors={errors}
                        />
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-12 w-full text-base"
                        >
                            {processing && <Spinner />}
                            Enviar aviso
                        </Button>
                    </>
                )}
            </Form>
        </BottomSheet>
    );
}
