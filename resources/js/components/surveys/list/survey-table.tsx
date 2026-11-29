import { Link } from '@inertiajs/react';
import StackedTable from '@/components/humetria/stacked-table';
import SurveyRowActions from '@/components/surveys/list/survey-row-actions';
import { Badge } from '@/components/ui/badge';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    applicationsNote,
    modeLabel,
    ownerLine,
    versionLabel,
} from '@/lib/surveys/list-text';
import { show } from '@/routes/tenant/surveys';
import type { SurveyRow } from '@/types';

/** The surveys of one tab as a table, on a wide screen (beside the menu, a narrower one takes the list). */
export default function SurveyTable({ surveys }: { surveys: SurveyRow[] }) {
    const tenantSlug = useTenantSlug();

    return (
        <div className="hidden overflow-hidden card xl:block [&_td:first-child]:pl-6 [&_td:last-child]:pr-6 [&_th:first-child]:pl-6 [&_th:last-child]:pr-6">
            <StackedTable>
                <TableHeader>
                    <TableRow>
                        <TableHead>Encuesta</TableHead>
                        <TableHead>Aplicaciones</TableHead>
                        <TableHead>Última actividad</TableHead>
                        <TableHead>Quién la creó</TableHead>
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {surveys.map((survey) => {
                        const owner = ownerLine(survey);

                        return (
                            <TableRow key={survey.id}>
                                <TableCell>
                                    <Link
                                        href={show.url([tenantSlug, survey.id])}
                                        className="font-medium text-foreground hover:underline"
                                    >
                                        {survey.name}
                                    </Link>
                                    <div className="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                        <Badge variant="outline">
                                            {modeLabel(survey.mode)}
                                        </Badge>
                                        <span>
                                            {versionLabel(
                                                survey.version,
                                                survey.draft,
                                            )}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <span className="tabular-nums">
                                        {survey.applications}
                                    </span>
                                    <div className="text-sm text-muted-foreground">
                                        {applicationsNote(survey)}
                                    </div>
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {survey.lastActivity ?? '—'}
                                </TableCell>
                                <TableCell>
                                    <span>{owner.owner}</span>
                                    <div className="text-sm text-muted-foreground">
                                        {owner.note}
                                    </div>
                                </TableCell>
                                <TableCell className="text-right">
                                    <SurveyRowActions survey={survey} />
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </StackedTable>
        </div>
    );
}
