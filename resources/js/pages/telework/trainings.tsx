import { Head, setLayoutProps } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import TrainingCoverage from '@/components/telework/training-coverage';
import TrainingDialog from '@/components/telework/training-dialog';
import TrainingList from '@/components/telework/training-list';
import TrainingPeople from '@/components/telework/training-people';
import TrainingToolbar from '@/components/telework/training-toolbar';
import type {
    Paginated,
    TrainingChoice,
    TrainingFilters,
    TrainingPerson,
    TrainingRow as Row,
    TrainingTab,
} from '@/types';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { teleworkCrumbs } from '@/lib/telework/crumbs';
import { index } from '@/routes/tenant/telework/trainings';

/**
 * The trainings of NOM-037 (numerals 5.9 and 8.1): it opens on the trainings registered, what the page is named for; the
 * people of the roster and when each is due are the other tab. The topics no training covered stay above both.
 */
export default function Trainings({
    tab,
    trainings,
    people,
    filters,
    uncovered,
    today,
    topics,
    modalities,
}: {
    tab: TrainingTab;
    trainings: Paginated<Row>;
    people: Paginated<TrainingPerson>;
    filters: TrainingFilters;
    uncovered: TrainingChoice[] | null;
    today: string;
    topics: TrainingChoice[];
    modalities: TrainingChoice[];
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: teleworkCrumbs(tenantSlug, null, {
            title: 'Capacitación',
        }),
    });

    const link = (next: TrainingTab) =>
        index.url(tenantSlug, {
            query: {
                ...(filters.center === null
                    ? {}
                    : { center: filters.center.value }),
                ...(next === 'trainings' ? {} : { tab: next }),
            },
        });

    const register = (
        <TrainingDialog
            filters={filters}
            today={today}
            topics={topics}
            modalities={modalities}
        />
    );

    return (
        <>
            <Head title="Capacitación de NOM-037" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Capacitación de NOM-037"
                    description="Cada persona del padrón se capacita al menos una vez al año, con los temas del numeral 8.1. Aquí registras lo que se impartió; Humetría no imparte la capacitación."
                >
                    {register}
                </PageHeader>
                <TrainingToolbar filters={filters} tab={tab} />
                <TrainingCoverage uncovered={uncovered} />
                <div>
                    <CountTabs
                        label="Vistas de la capacitación"
                        tabs={[
                            {
                                label: 'Capacitaciones',
                                count: trainings.total,
                                href: link('trainings'),
                                active: tab === 'trainings',
                            },
                            {
                                label: 'Personas del padrón',
                                count: people.total,
                                href: link('people'),
                                active: tab === 'people',
                            },
                        ]}
                    />
                </div>
                {tab === 'trainings' ? (
                    <TrainingList trainings={trainings} register={register} />
                ) : (
                    <TrainingPeople people={people} />
                )}
            </div>
        </>
    );
}
