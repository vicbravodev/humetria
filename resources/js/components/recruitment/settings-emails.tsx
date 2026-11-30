import StackedTable from '@/components/humetria/stacked-table';
import SettingsEmailRow from '@/components/recruitment/settings-email-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { RecruitmentEmailTemplate } from '@/types';

/** The seven emails the candidates receive, each with the text of the company. */
export default function SettingsEmails({
    emails,
    canManage,
}: {
    emails: RecruitmentEmailTemplate[];
    canManage: boolean;
}) {
    return (
        <section
            aria-label="Correos a candidatos"
            className="grid max-w-[960px] gap-4"
        >
            <p className="max-w-[620px] text-sm text-muted-foreground">
                Salen con el logo y el color de tu empresa. El enlace personal
                del candidato se agrega solo.
            </p>
            <StackedTable>
                <TableCaption className="sr-only">
                    Correos a candidatos
                </TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Correo</TableHead>
                        <TableHead>Asunto</TableHead>
                        <TableHead className="w-0">
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {emails.map((email) => (
                        <SettingsEmailRow
                            key={email.type}
                            email={email}
                            canManage={canManage}
                        />
                    ))}
                </TableBody>
            </StackedTable>
        </section>
    );
}
