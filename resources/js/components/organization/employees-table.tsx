import EmployeeContact from '@/components/organization/employee-contact';
import EmployeePerson from '@/components/organization/employee-person';
import EmployeeRowActions from '@/components/organization/employee-row-actions';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { EmployeeChoices, EmployeeRow } from '@/types';

/**
 * The company's people, by name. Narrowed to those without a CURP, a column says so: only whether they have one, never
 * the CURP.
 */
export default function EmployeesTable({
    employees,
    choices,
    withoutCurp = false,
}: {
    employees: EmployeeRow[];
    choices: EmployeeChoices;
    withoutCurp?: boolean;
}) {
    return (
        <Table>
            <TableCaption className="sr-only">
                Empleados, por nombre
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Persona</TableHead>
                    <TableHead>Contacto</TableHead>
                    <TableHead>Centro de trabajo</TableHead>
                    <TableHead>Área</TableHead>
                    {withoutCurp && <TableHead>CURP</TableHead>}
                    <TableHead>
                        <span className="sr-only">Acciones</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {employees.map((employee) => (
                    <TableRow key={employee.id}>
                        <TableCell className="whitespace-normal">
                            <EmployeePerson employee={employee} />
                        </TableCell>
                        <TableCell className="max-w-72">
                            <EmployeeContact employee={employee} />
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            {employee.work_center}
                        </TableCell>
                        <TableCell className="whitespace-normal">
                            {employee.area}
                        </TableCell>
                        {withoutCurp && (
                            <TableCell>
                                {employee.curp_tail === null && (
                                    <Badge variant="warning">Sin CURP</Badge>
                                )}
                            </TableCell>
                        )}
                        <TableCell className="w-px text-right">
                            <EmployeeRowActions
                                employee={employee}
                                choices={choices}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}
