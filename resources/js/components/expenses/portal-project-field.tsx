import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ExpenseOption } from '@/types';

/** The project or client of the request, when the company keeps a catalog of them; none is a valid answer. */
export default function PortalProjectField({
    projects,
    error,
}: {
    projects: ExpenseOption[];
    error: string | undefined;
}) {
    const [value, setValue] = useState('');

    if (projects.length === 0) {
        return null;
    }

    return (
        <div className="grid gap-2">
            <Label htmlFor="expense-project">
                Proyecto o cliente (opcional)
            </Label>
            <input type="hidden" name="project_id" value={value} />
            <Select
                value={value === '' ? 'none' : value}
                onValueChange={(next) => setValue(next === 'none' ? '' : next)}
            >
                <SelectTrigger id="expense-project" className="h-12 w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="none">Ninguno</SelectItem>
                    {projects.map((project) => (
                        <SelectItem key={project.id} value={project.id}>
                            {project.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
