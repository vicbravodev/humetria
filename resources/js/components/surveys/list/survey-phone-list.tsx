import { Link } from '@inertiajs/react';
import SurveyRowActions from '@/components/surveys/list/survey-row-actions';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    applicationsCount,
    applicationsNote,
    modeLabel,
    ownerLine,
    versionLabel,
} from '@/lib/surveys/list-text';
import { show } from '@/routes/tenant/surveys';
import type { SurveyRow } from '@/types';

/** The surveys of one tab on a phone: one line per survey, not a table squeezed into cards. */
export default function SurveyPhoneList({ surveys }: { surveys: SurveyRow[] }) {
    const tenantSlug = useTenantSlug();

    return (
        <ul
            aria-label="Encuestas"
            className="divide-y overflow-hidden card xl:hidden"
        >
            {surveys.map((survey) => (
                <li
                    key={survey.id}
                    className="flex items-start gap-3 px-4 py-4"
                >
                    <div className="flex min-w-0 flex-1 flex-col gap-2">
                        <Link
                            href={show.url([tenantSlug, survey.id])}
                            className="relative font-medium text-foreground before:absolute before:inset-x-0 before:-inset-y-2.5"
                        >
                            {survey.name}
                        </Link>
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <Badge variant="outline">
                                {modeLabel(survey.mode)}
                            </Badge>
                            <span>
                                {versionLabel(survey.version, survey.draft)}
                            </span>
                        </div>
                        <p className="text-sm">
                            <span className="tabular-nums">
                                {applicationsCount(survey.applications)}
                            </span>{' '}
                            <span className="text-muted-foreground">
                                · {applicationsNote(survey)}
                            </span>
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {[survey.lastActivity, ownerLine(survey).short]
                                .filter((part) => part !== null)
                                .join(' · ')}
                        </p>
                    </div>
                    <SurveyRowActions survey={survey} />
                </li>
            ))}
        </ul>
    );
}
