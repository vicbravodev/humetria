import DossierMissing from '@/components/telework/dossier-missing';
import DossierTable from '@/components/telework/dossier-table';
import { TableCell, TableRow } from '@/components/ui/table';
import { shortDate } from '@/lib/calendar-date';
import { maritalText } from '@/lib/telework/center';
import type { DossierPerson } from '@/types';
import { readablePhone } from '@/lib/phone';

/**
 * 5.1: the people who telework now, with their gender, job profile and activities. Estado civil, teléfono and domicilio
 * appear only when the server sent them.
 */
export default function DossierRoster({ people }: { people: DossierPerson[] }) {
    if (people.length === 0) {
        return (
            <DossierMissing>nadie está en el padrón vigente.</DossierMissing>
        );
    }

    const personal = people.some(
        (person) => person.maritalStatus !== undefined,
    );

    return (
        <DossierTable
            columns={[
                'Persona',
                'Género',
                'Puesto y perfil',
                'Actividades',
                '% en teletrabajo',
                'Desde',
                ...(personal ? ['Estado civil', 'Teléfono', 'Domicilio'] : []),
            ]}
        >
            {people.map((person, index) => (
                <TableRow key={`${person.name}-${index}`}>
                    <TableCell className="font-medium">{person.name}</TableCell>
                    <TableCell>{person.gender}</TableCell>
                    <TableCell className="whitespace-normal">
                        {person.jobTitle}
                        {person.jobProfile !== null && (
                            <span className="block text-muted-foreground">
                                {person.jobProfile}
                            </span>
                        )}
                    </TableCell>
                    <TableCell className="whitespace-normal">
                        {person.activities ?? '—'}
                    </TableCell>
                    <TableCell>{person.percentage}&nbsp;%</TableCell>
                    <TableCell>
                        {person.startedOn === null
                            ? '—'
                            : shortDate(person.startedOn)}
                    </TableCell>
                    {personal && (
                        <>
                            <TableCell>
                                {maritalText(person.maritalStatus)}
                            </TableCell>
                            <TableCell>
                                {person.contactPhone === null ||
                                person.contactPhone === undefined
                                    ? '—'
                                    : readablePhone(person.contactPhone)}
                            </TableCell>
                            <TableCell>{person.homeAddress ?? '—'}</TableCell>
                        </>
                    )}
                </TableRow>
            ))}
        </DossierTable>
    );
}
