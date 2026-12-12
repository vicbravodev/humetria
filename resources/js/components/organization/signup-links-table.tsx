import SignupLinkActions from '@/components/organization/signup-link-actions';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { expiresOn, requestsLine } from '@/lib/organization/signup-links';
import type { SignupLinkRow } from '@/types';

const BADGE = {
    open: 'success',
    paused: 'warning',
    expired: 'secondary',
} as const;

/** The address without its scheme, cut after a few letters of its code: enough to tell two links apart. */
function shortAddress(url: string): string {
    const bare = url.replace(/^https?:\/\//, '');

    return `${bare.slice(0, bare.lastIndexOf('/') + 5)}…`;
}

/** The live links of the company, what runs out first first (pantalla Enlaces). */
export default function SignupLinksTable({
    links,
    days,
}: {
    links: SignupLinkRow[];
    days: number;
}) {
    return (
        <Table>
            <TableCaption className="sr-only">
                Enlaces de alta, por fecha de vencimiento
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Centro de trabajo</TableHead>
                    <TableHead>Área</TableHead>
                    <TableHead>Estado</TableHead>
                    <TableHead>Vence</TableHead>
                    <TableHead>Solicitudes</TableHead>
                    <TableHead>
                        <span className="sr-only">Acciones</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {links.map((link) => {
                    const requests = requestsLine(link);

                    return (
                        <TableRow key={link.id} data-test="signup-link-row">
                            <TableCell className="whitespace-normal">
                                <div className="flex flex-col">
                                    <span className="font-medium">
                                        {link.work_center}
                                    </span>
                                    <span className="text-meta text-muted-foreground">
                                        {shortAddress(link.url)}
                                    </span>
                                    {link.keyword !== null && (
                                        <span className="text-meta text-muted-foreground">
                                            Palabra clave:{' '}
                                            <span className="font-medium text-foreground">
                                                {link.keyword}
                                            </span>
                                        </span>
                                    )}
                                </div>
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                {link.area ?? 'Todas'}
                            </TableCell>
                            <TableCell>
                                <Badge variant={BADGE[link.status]}>
                                    {link.status_label}
                                </Badge>
                            </TableCell>
                            <TableCell>
                                <span className="tabular-nums">
                                    {expiresOn(link.expires_on)}
                                </span>
                            </TableCell>
                            <TableCell>
                                <div className="flex flex-col">
                                    <span
                                        className={
                                            link.pending === 0
                                                ? 'text-muted-foreground tabular-nums'
                                                : 'font-medium text-primary tabular-nums'
                                        }
                                    >
                                        {requests.pending}
                                    </span>
                                    <span className="text-meta text-muted-foreground tabular-nums">
                                        {requests.approved}
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell className="w-px text-right">
                                <SignupLinkActions link={link} days={days} />
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}
