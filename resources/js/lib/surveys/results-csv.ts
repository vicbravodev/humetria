import { exportMethod as poolCsv } from '@/routes/tenant/surveys';
import { exportMethod as applicationCsv } from '@/routes/tenant/surveys/applications';
import type { SurveyResultsPage } from '@/types';

/**
 * The address of the CSV of what the results show: of an application with the cut on screen, of a sum with its field and
 * value. None while there is nothing to read, or before a sum has its field and value.
 */
export function resultsCsvUrl(
    tenantSlug: string,
    page: Pick<SurveyResultsPage, 'available' | 'survey' | 'scope' | 'cut'>,
): string | null {
    const { scope } = page;
    if (!page.available) {
        return null;
    }
    if (scope.kind === 'application') {
        return applicationCsv.url(
            [tenantSlug, page.survey.id, scope.application.id],
            page.cut === null ? undefined : { query: { cut: page.cut } },
        );
    }

    return scope.field === null || scope.value === null
        ? null
        : poolCsv.url([tenantSlug, page.survey.id], {
              query: { field: scope.field.key, value: scope.value },
          });
}
