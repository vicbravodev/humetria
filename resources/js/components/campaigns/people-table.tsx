import { Link } from '@inertiajs/react';
import { Users } from 'lucide-react';
import type { ReactNode } from 'react';
import GuideStatusBadge from '@/components/campaigns/guide-status-badge';
import PersonChannel from '@/components/campaigns/person-channel';
import EmptyState from '@/components/humetria/empty-state';
import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import { peopleEmpty } from '@/lib/evaluation';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { CampaignPerson, PeopleFilters } from '@/types';

/**
 * Who was invited, how their link reaches them and whether each answered each guide: one page of them. What anyone
 * answered is never here.
 */
export default function PeopleTable({
    people,
    filters,
    action,
    clearFilters,
}: {
    people: CampaignPerson[];
    /** What narrowed the list: an empty one then says whether nobody matched or why the view has nobody (C7). */
    filters: PeopleFilters;
    /** What can be done for one person, like sending their link again. */
    action?: (person: CampaignPerson) => ReactNode;
    /** The same view without the search and the area: where «Quitar filtros» goes when they found nobody. */
    clearFilters: string;
}) {
    if (people.length === 0) {
        const empty = peopleEmpty(filters);
        const filtered = filters.q.trim() !== '' || filters.area !== null;

        return (
            <EmptyState
                icon={Users}
                title={empty.title}
                action={
                    filtered ? (
                        <Button asChild variant="outline">
                            <Link href={clearFilters}>Quitar filtros</Link>
                        </Button>
                    ) : undefined
                }
            >
                {empty.text}
            </EmptyState>
        );
    }

    return (
        <Table>
            <TableCaption className="sr-only">
                Personas invitadas, por nombre
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Persona</TableHead>
                    <TableHead>Área</TableHead>
                    <TableHead>Canal</TableHead>
                    <TableHead>Guías</TableHead>
                    {action !== undefined && (
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {people.map((person) => (
                    <TableRow key={person.id}>
                        <TableCell>
                            <span className="flex items-center gap-2.5 font-medium">
                                <Initials name={person.name} />
                                {person.name}
                            </span>
                        </TableCell>
                        <TableCell>{person.area}</TableCell>
                        <TableCell>
                            <PersonChannel channel={person.channel} />
                        </TableCell>
                        <TableCell>
                            <div className="flex flex-wrap gap-1.5">
                                {person.guides.map((guide) => (
                                    <GuideStatusBadge
                                        key={guide.key}
                                        guide={guide}
                                    />
                                ))}
                            </div>
                        </TableCell>
                        {action !== undefined && (
                            <TableCell className="w-px text-right">
                                {action(person)}
                            </TableCell>
                        )}
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
