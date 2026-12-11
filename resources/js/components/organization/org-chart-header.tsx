import { Network, UserCheck, Users } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import OrgChartActions from '@/components/organization/org-chart-actions';
import OrgListActions from '@/components/organization/org-list-actions';
import { factTexts } from '@/lib/org-chart/canvas-labels';
import { Badge } from '@/components/ui/badge';

type Edit = { editing: boolean; onChange: (editing: boolean) => void };

/**
 * The top of the chart and of the list: «Organigrama» with its facts (people, levels, how many have a manager); the two
 * are the tabs under it (PageHeader). On the chart, the button that edits; on the list, the CSV in and out.
 */
export default function OrgChartHeader({
    counts,
    view,
    edit,
}: {
    counts: { people: number; levels: number; withManager: number };
    view: 'chart' | 'list';
    /** On the chart, whoever may edit gets the button; null for who only sees it. */
    edit: Edit | null;
}) {
    const [people, levels, withManager] = factTexts(counts);

    return (
        <PageHeader
            title="Organigrama"
            status={
                edit?.editing === true ? <Badge>Editando</Badge> : undefined
            }
            facts={[
                { icon: Users, text: people },
                { icon: Network, text: levels },
                { icon: UserCheck, text: withManager },
            ]}
        >
            {view === 'list' && <OrgListActions />}
            {view === 'chart' && edit !== null && (
                <OrgChartActions edit={edit} />
            )}
        </PageHeader>
    );
}
