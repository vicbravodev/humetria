import { Plus } from 'lucide-react';
import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import SettingsEntryDialog from '@/components/recruitment/settings-entry-dialog';
import SettingsEntryRow from '@/components/recruitment/settings-entry-row';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type {
    Paginated,
    RecruitmentCatalog,
    RecruitmentCatalogEntry,
} from '@/types';

/** One catalog of the company, in use first and archived last, with the button to add to it. */
export default function SettingsCatalogTable({
    catalog,
    entries,
    canManage,
}: {
    catalog: {
        key: RecruitmentCatalog;
        title: string;
        add: string;
        description: string;
    };
    entries: Paginated<RecruitmentCatalogEntry>;
    canManage: boolean;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section
            aria-labelledby={`${catalog.key}-title`}
            className="grid gap-4"
        >
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="grid gap-1">
                    <h2
                        id={`${catalog.key}-title`}
                        className="text-lg leading-[26px] font-semibold"
                    >
                        {catalog.title}
                    </h2>
                    <p className="max-w-[620px] text-sm text-muted-foreground">
                        {catalog.description}
                    </p>
                </div>
                {canManage && (
                    <Button onClick={() => setAdding(true)}>
                        <Plus />
                        {catalog.add}
                    </Button>
                )}
            </div>
            <SettingsEntryDialog
                open={adding}
                onOpenChange={setAdding}
                catalog={catalog}
                entry={null}
            />
            <StackedTable>
                <TableCaption className="sr-only">{catalog.title}</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Nombre</TableHead>
                        <TableHead className="w-32">Estado</TableHead>
                        <TableHead className="w-0">
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {entries.data.map((entry) => (
                        <SettingsEntryRow
                            key={entry.id}
                            catalog={catalog}
                            entry={entry}
                            canManage={canManage}
                        />
                    ))}
                </TableBody>
            </StackedTable>
            <Pagination
                page={entries}
                label={`Páginas de ${catalog.title.toLowerCase()}`}
                pinned={false}
            />
        </section>
    );
}
