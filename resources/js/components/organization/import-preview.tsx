import ImportChanges from '@/components/organization/import-changes';
import ImportInactive from '@/components/organization/import-inactive';
import ImportWarnings from '@/components/organization/import-warnings';
import type { EmployeeImportSummary } from '@/types';

/** What a ready file would do beyond the counts: who comes back dado de baja, the warnings and what changes in each person. */
export default function ImportPreview({
    summary,
}: {
    summary: EmployeeImportSummary;
}) {
    return (
        <>
            {summary.inactive !== undefined && (
                <ImportInactive people={summary.inactive} />
            )}
            {summary.warnings !== undefined && (
                <ImportWarnings warnings={summary.warnings} />
            )}
            {summary.changes !== undefined && (
                <ImportChanges changes={summary.changes} />
            )}
        </>
    );
}
