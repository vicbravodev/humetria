import OnboardingRow from '@/components/onboarding/onboarding-row';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { OnboardingFileRow } from '@/types';

/** The files of «Ingresos», one row each; on the phone each row is a card. */
export default function OnboardingTable({
    files,
}: {
    files: OnboardingFileRow[];
}) {
    return (
        <StackedTable>
            <TableCaption className="sr-only">Ingresos</TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Persona</TableHead>
                    <TableHead>Ingresa</TableHead>
                    <TableHead>Avance</TableHead>
                    <TableHead>Lo que sigue</TableHead>
                    <TableHead>Estado</TableHead>
                    <TableHead className="w-0">
                        <span className="sr-only">Acciones</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {files.map((file) => (
                    <OnboardingRow key={file.id} file={file} />
                ))}
            </TableBody>
        </StackedTable>
    );
}
