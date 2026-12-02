import { Head } from '@inertiajs/react';
import { CircleCheck } from 'lucide-react';
import PrintButton from '@/components/humetria/print-button';
import StatementSheet from '@/components/leave/statement-sheet';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-frame';
import { acknowledge } from '@/routes/portal/vacations/statements';
import { show } from '@/routes/portal/vacations';
import type { StatementSheetData } from '@/types';
import { Form } from '@inertiajs/react';

/** The annual statement of one period in the person's portal, in usted: to read, to print and to confirm they received it. */
export default function LeavePortalStatement({
    slug,
    company,
    statement,
    sheet,
    printUrl,
}: {
    slug: string;
    company: string;
    statement: { id: string };
    sheet: StatementSheetData;
    printUrl: string;
}) {
    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title="Constancia de vacaciones" />
            <div className="flex w-full flex-col gap-6">
                <div className="flex justify-end print:hidden">
                    <PrintButton variant="outline" href={printUrl} />
                </div>
                <StatementSheet sheet={sheet} />
                <div className="flex flex-col gap-2 print:hidden">
                    {sheet.acknowledgedOn === null ? (
                        <Form
                            {...acknowledge.form({
                                tenant: slug,
                                statement: statement.id,
                            })}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    size="lg"
                                    className="w-full sm:w-auto"
                                    disabled={processing}
                                >
                                    Confirmo que recibí esta constancia
                                </Button>
                            )}
                        </Form>
                    ) : (
                        <p className="flex items-center gap-2 text-base font-medium text-primary">
                            <CircleCheck aria-hidden className="size-5" />
                            Recibida el {sheet.acknowledgedOn}
                        </p>
                    )}
                </div>
            </div>
        </WorkerFrame>
    );
}
