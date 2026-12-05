import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, CircleDashed } from 'lucide-react';
import PrintButton from '@/components/humetria/print-button';
import StatementSheet from '@/components/leave/statement-sheet';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { leaveTrail } from '@/lib/leave/trail';
import { show } from '@/routes/tenant/vacations/employees';
import type { StatementActa, StatementSheetData } from '@/types';

/**
 * The annual statement of a person as RH prints it, with whether the person confirmed they received it: how (the level and
 * folio of its acta, or «Confirmación sin firma») and, signed, the link to print the acta.
 */
export default function LeaveStatement({
    employeeId,
    sheet,
    printUrl,
    acta,
    ackLabel,
}: {
    employeeId: string;
    sheet: StatementSheetData;
    printUrl: string;
    acta: StatementActa | null;
    /** How the person confirmed; null while they have not. */
    ackLabel: string | null;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: leaveTrail(sheet.name, 'Constancia'),
    });

    return (
        <>
            <Head title={`Constancia de vacaciones · ${sheet.name}`} />
            <div className="flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-3 print:hidden">
                    <Button variant="outline" asChild>
                        <Link
                            href={show.url({
                                tenant: tenantSlug,
                                employee: employeeId,
                            })}
                        >
                            <ArrowLeft aria-hidden />
                            Volver al expediente
                        </Link>
                    </Button>
                    <PrintButton href={printUrl} />
                </div>
                <StatementSheet sheet={sheet} signedLine={acta?.line ?? null}>
                    <p className="flex items-center gap-2 font-medium text-primary">
                        {sheet.acknowledgedOn === null ? (
                            <>
                                <CircleDashed aria-hidden className="size-5" />
                                Sin acuse
                            </>
                        ) : (
                            <>
                                <CircleCheck aria-hidden className="size-5" />
                                Recibida por la persona el{' '}
                                {sheet.acknowledgedOn}
                            </>
                        )}
                    </p>
                    {ackLabel !== null && (
                        <p className="text-meta text-muted-foreground">
                            {ackLabel}
                            {acta !== null && (
                                <>
                                    {' · '}
                                    <a
                                        href={acta.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="touch-hit rounded-sm text-primary underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        Ver el acta
                                    </a>
                                </>
                            )}
                        </p>
                    )}
                </StatementSheet>
            </div>
        </>
    );
}
