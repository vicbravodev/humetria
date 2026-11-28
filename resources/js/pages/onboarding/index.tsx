import { Head, setLayoutProps } from '@inertiajs/react';
import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import OnboardingEmpty from '@/components/onboarding/onboarding-empty';
import OnboardingOpenDialog from '@/components/onboarding/onboarding-open-dialog';
import OnboardingTable from '@/components/onboarding/onboarding-table';
import OnboardingToolbar from '@/components/onboarding/onboarding-toolbar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { onboardingTrail } from '@/lib/hiring/onboarding-trail';
import type { OnboardingFileRow, OnboardingTab, Paginated } from '@/types';

/** «Ingresos»: the file of each new person, by tab, the newest first, paged and searched on the server. */
export default function OnboardingIndex({
    tab,
    counts,
    filters,
    files,
    toReview,
    canReview,
}: {
    tab: OnboardingTab;
    counts: Record<OnboardingTab, number>;
    filters: { q: string };
    files: Paginated<OnboardingFileRow>;
    toReview: number;
    canReview: boolean;
}) {
    const [opening, setOpening] = useState(false);

    setLayoutProps({ breadcrumbs: onboardingTrail('Ingresos') });

    return (
        <>
            <Head title="Ingresos" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Ingresos"
                    status={
                        toReview > 0 ? (
                            <Badge variant="warning">
                                {toReview === 1
                                    ? '1 documento por revisar'
                                    : `${toReview} documentos por revisar`}
                            </Badge>
                        ) : undefined
                    }
                    description="El expediente de cada persona nueva: los documentos que entrega desde su portal y tu revisión."
                >
                    {canReview && (
                        <Button
                            variant="outline"
                            onClick={() => setOpening(true)}
                        >
                            Abrir expediente a mano
                        </Button>
                    )}
                </PageHeader>
                <OnboardingToolbar
                    filters={{ ...filters, tab }}
                    counts={counts}
                />
                {files.data.length === 0 ? (
                    <OnboardingEmpty tab={tab} searching={filters.q !== ''} />
                ) : (
                    <OnboardingTable files={files.data} />
                )}
                <Pagination page={files} label="Páginas de ingresos" />
            </div>
            {canReview && (
                <OnboardingOpenDialog
                    open={opening}
                    onOpenChange={setOpening}
                />
            )}
        </>
    );
}
