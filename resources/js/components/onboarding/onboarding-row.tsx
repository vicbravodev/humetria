import { Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import Initials from '@/components/humetria/initials';
import ProgressBar from '@/components/humetria/progress-bar';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import {
    FILE_STATUS,
    nextText,
    progressText,
} from '@/lib/hiring/onboarding-files';
import { show } from '@/routes/tenant/onboarding/files';
import type { OnboardingFileRow } from '@/types';

/** One file of «Ingresos»: who, when they start, how far their documents are, what comes next and its state. */
export default function OnboardingRow({ file }: { file: OnboardingFileRow }) {
    const tenantSlug = useTenantSlug();
    const href = show.url({ tenant: tenantSlug, file: file.id });
    const status = FILE_STATUS[file.status];
    const job = [file.person.jobTitle, file.person.center]
        .filter((part) => part !== null && part !== '')
        .join(' · ');

    return (
        <TableRow>
            <TableCell className="max-md:w-full">
                <span className="flex min-w-0 items-center gap-2.5 md:min-w-64">
                    <Initials name={file.person.name} />
                    <span className="flex min-w-0 flex-col">
                        <Link
                            href={href}
                            className="relative font-medium text-foreground underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-2.5 after:content-[''] hover:underline"
                        >
                            {file.person.name}
                        </Link>
                        {job !== '' && (
                            <span className="text-sm whitespace-normal text-muted-foreground">
                                {job}
                            </span>
                        )}
                    </span>
                </span>
            </TableCell>
            <TableCell className="tabular-nums">
                {file.startsOn === null ? '—' : shortDate(file.startsOn)}
            </TableCell>
            <TableCell>
                <span className="flex min-w-40 flex-col gap-1.5">
                    <span className="text-sm tabular-nums">
                        {progressText(file.progress.done, file.progress.total)}
                    </span>
                    <ProgressBar
                        value={file.progress.done}
                        max={file.progress.total}
                        label={`Documentos de ${file.person.name}`}
                    />
                </span>
            </TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">
                {nextText(file.next)}
            </TableCell>
            <TableCell>
                <Badge variant={status.variant}>{status.label}</Badge>
            </TableCell>
            <TableCell className="text-right">
                <RowMenu
                    label={`Acciones del ingreso de ${file.person.name}`}
                    items={[
                        { label: 'Abrir expediente', icon: FileText, href },
                    ]}
                />
            </TableCell>
        </TableRow>
    );
}
