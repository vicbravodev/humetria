import { FileCheck } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import AckPaperFields from '@/components/telework/ack-paper-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/telework/documents/acknowledgements';
import type { AckAllMatching } from '@/types';

/**
 * Records, for the people ticked in the list, the confirmations they signed on paper: the day and a note about the sheet. It
 * opens in the side panel, with the list behind it; once recorded, the list clears what was ticked (`onDone`).
 */
export default function AckPaperDialog({
    documentId,
    chosen,
    all,
    days,
    onDone,
}: {
    documentId: string;
    chosen: string[];
    /** Everyone pending the search found: sent as a request, never as ids, so there is no cap. */
    all: AckAllMatching | null;
    /** The days the paper can carry: from publication to today, both in the display timezone. */
    days: { first: string; today: string };
    onDone: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const count = all?.count ?? chosen.length;

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Registrar acuses en papel"
            description={`Para ${count === 1 ? 'la persona elegida' : `las ${count} personas elegidas`}. Queda constancia del día que firmaron y de tu nota.`}
            form={store.form({ tenant: tenantSlug, document: documentId })}
            submit="Registrar"
            onSuccess={onDone}
            trigger={
                <SheetTrigger asChild>
                    <Button disabled={count === 0}>
                        <FileCheck aria-hidden />
                        Registrar acuses en papel ({count})
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    {all !== null && (
                        <>
                            <input
                                type="hidden"
                                name="all_matching"
                                value="1"
                            />
                            <input type="hidden" name="q" value={all.q} />
                        </>
                    )}
                    {(all === null ? chosen : []).map((id) => (
                        <input
                            key={id}
                            type="hidden"
                            name="employee_ids[]"
                            value={id}
                        />
                    ))}
                    <InputError message={errors['employee_ids']} />
                    <AckPaperFields days={days} errors={errors} />
                </>
            )}
        </FormSheet>
    );
}
