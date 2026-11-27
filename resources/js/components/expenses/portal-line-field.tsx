import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PesosField from '@/components/pesos-field';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ExpenseOption } from '@/types';

/** One line of the advance: its category and the amount estimated, and the way to take it out when there are more. */
export default function PortalLineField({
    index,
    categories,
    errors,
    onRemove,
}: {
    index: number;
    categories: ExpenseOption[];
    errors: Record<string, string | undefined>;
    onRemove?: () => void;
}) {
    const [categoryId, setCategoryId] = useState('');
    const id = `expense-line-${index}`;

    return (
        <div className="grid gap-3 card p-4">
            <div className="grid gap-2">
                <Label htmlFor={`${id}-category`}>Categoría</Label>
                <input
                    type="hidden"
                    name={`lines[${index}][category_id]`}
                    value={categoryId}
                />
                <Select value={categoryId} onValueChange={setCategoryId}>
                    <SelectTrigger id={`${id}-category`} className="w-full">
                        <SelectValue placeholder="Elija una categoría" />
                    </SelectTrigger>
                    <SelectContent>
                        {categories.map((category) => (
                            <SelectItem key={category.id} value={category.id}>
                                {category.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <InputError message={errors[`lines.${index}.category_id`]} />
            </div>
            <PesosField
                name={`lines[${index}][amount]`}
                label="Monto estimado"
                idPrefix={id}
                error={errors[`lines.${index}.amount`]}
            />
            {onRemove !== undefined && (
                <Button
                    type="button"
                    variant="ghost"
                    className="w-fit"
                    onClick={onRemove}
                >
                    <Trash2 aria-hidden />
                    Quitar concepto
                </Button>
            )}
        </div>
    );
}
