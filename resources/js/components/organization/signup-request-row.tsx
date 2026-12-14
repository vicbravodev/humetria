import ChooseBox from '@/components/humetria/choose-box';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import {
    contactLine,
    noticeText,
    sentLabel,
} from '@/lib/organization/signup-requests';
import type { SignupRequestRow as Row } from '@/types';

/**
 * One request in the inbox. On «Por revisar» it can be ticked to approve or reject it with others only when it needs
 * nothing from RH (its link names an area, it gave a job and it repeats nothing); the rest are reviewed one by one.
 */
export default function SignupRequestRow({
    request,
    choose,
    actions,
    onReview,
}: {
    request: Row;
    /** Whether the row is ticked and how to tick it, on the tab that ticks; null elsewhere. */
    choose: {
        chosen: boolean;
        onChange: (checked: boolean) => void;
    } | null;
    actions: boolean;
    onReview: (request: Row) => void;
}) {
    const contact = contactLine(request);
    const notice = noticeText(request.notice);

    return (
        <TableRow data-test="signup-request-row">
            {choose !== null && (
                <TableCell className="w-11">
                    {request.batchable ? (
                        <ChooseBox
                            checked={choose.chosen}
                            onChange={choose.onChange}
                            name={`Elegir a ${request.name}`}
                        />
                    ) : (
                        <span className="sr-only">Se revisa una por una</span>
                    )}
                </TableCell>
            )}
            <TableCell className="whitespace-normal">
                <div className="flex flex-col">
                    <span className="ph-mask font-medium">{request.name}</span>
                    {contact !== null && (
                        <span className="ph-mask text-meta text-muted-foreground tabular-nums">
                            {contact}
                        </span>
                    )}
                </div>
            </TableCell>
            <TableCell className="whitespace-normal">
                {request.area === null
                    ? request.work_center
                    : `${request.work_center} · ${request.area}`}
            </TableCell>
            <TableCell>{request.gender_label}</TableCell>
            <TableCell className="tabular-nums">
                {sentLabel(request.sent_at)}
            </TableCell>
            <TableCell className="whitespace-normal">
                {notice === null ? (
                    <span className="text-muted-foreground">Sin avisos</span>
                ) : (
                    <Badge variant="warning" className="ph-mask">
                        {notice}
                    </Badge>
                )}
            </TableCell>
            {actions && (
                <TableCell className="text-right">
                    {request.status === 'pending' && (
                        <Button
                            variant="outline"
                            size="sm"
                            aria-label={`Revisar a ${request.name}`}
                            onClick={() => onReview(request)}
                        >
                            Revisar
                        </Button>
                    )}
                </TableCell>
            )}
        </TableRow>
    );
}
