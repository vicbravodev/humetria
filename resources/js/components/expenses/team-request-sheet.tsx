import PortalRequestLine from '@/components/expenses/portal-request-line';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { dateSpan } from '@/lib/leave/format';
import { file } from '@/routes/portal/expenses/team';
import type { TeamExpenseRequest } from '@/types';

/** A request of the team opened from its card: for which days, why, for which project, and each line with its receipts. */
export default function TeamRequestSheet({
    slug,
    request,
    open,
    onOpenChange,
}: {
    slug: string;
    request: TeamExpenseRequest;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="bottom"
                className="max-h-[92dvh] gap-3 overflow-y-auto rounded-t-2xl bg-popover pb-[max(1rem,env(safe-area-inset-bottom))]"
            >
                <SheetHeader className="mx-auto w-full max-w-md pr-14">
                    <SheetTitle className="text-xl leading-7">
                        {request.name}
                    </SheetTitle>
                    <SheetDescription className="text-base tabular-nums">
                        {request.kindLabel} de {pesosWithCode(request.amount)}
                    </SheetDescription>
                </SheetHeader>
                <div className="mx-auto flex w-full max-w-md flex-col gap-4 px-4">
                    <dl className="grid gap-3 text-base">
                        <div className="grid gap-0.5">
                            <dt className="text-muted-foreground">Fechas</dt>
                            <dd>
                                {dateSpan(request.startsOn, request.endsOn)}
                            </dd>
                        </div>
                        <div className="grid gap-0.5">
                            <dt className="text-muted-foreground">
                                Para qué es
                            </dt>
                            <dd className="break-words whitespace-pre-line">
                                {request.reason}
                            </dd>
                        </div>
                        {request.project !== null && (
                            <div className="grid gap-0.5">
                                <dt className="text-muted-foreground">
                                    Proyecto
                                </dt>
                                <dd>{request.project}</dd>
                            </div>
                        )}
                    </dl>
                    <ul
                        aria-label="Conceptos"
                        className="divide-y rounded-[14px] border"
                    >
                        {request.lines.map((line) => (
                            <PortalRequestLine
                                key={line.id}
                                line={line}
                                href={(kind) =>
                                    file.url(
                                        {
                                            tenant: slug,
                                            request: request.id,
                                            line: line.id,
                                        },
                                        { query: { kind } },
                                    )
                                }
                            />
                        ))}
                    </ul>
                </div>
            </SheetContent>
        </Sheet>
    );
}
