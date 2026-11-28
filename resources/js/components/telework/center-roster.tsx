import { Users } from 'lucide-react';
import Pagination from '@/components/humetria/pagination';
import EmptyState from '@/components/humetria/empty-state';
import CenterPersonRow from '@/components/telework/roster-person-row';
import type { Paginated, CenterPerson } from '@/types';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/** The padrón of a center (numeral 5.1): who teleworks and where each place stands. Paged by the server. */
export default function CenterRoster({
    people,
    registerHref,
}: {
    people: Paginated<CenterPerson>;
    /** The way to register the first person, for whoever manages NOM-037. */
    registerHref: string | null;
}) {
    return (
        <section
            id="padron"
            className="grid gap-3"
            aria-labelledby="roster-title"
        >
            <h2 id="roster-title" className="text-xl font-semibold">
                Padrón de personas teletrabajadoras
            </h2>
            {people.total === 0 ? (
                <EmptyState
                    icon={Users}
                    title="Aún no hay personas"
                    {...(registerHref === null
                        ? {}
                        : {
                              action: (
                                  <Button asChild>
                                      <Link href={registerHref}>
                                          Registrar persona
                                      </Link>
                                  </Button>
                              ),
                          })}
                >
                    Registra a la primera persona aspirante: su lugar de trabajo
                    se valida antes de pasar al padrón.
                </EmptyState>
            ) : (
                <ul
                    aria-label="Personas del padrón"
                    className="overflow-hidden card"
                >
                    {people.data.map((person) => (
                        <CenterPersonRow key={person.id} person={person} />
                    ))}
                </ul>
            )}
            <Pagination
                page={people}
                label="Páginas del padrón"
                pinned={false}
            />
        </section>
    );
}
