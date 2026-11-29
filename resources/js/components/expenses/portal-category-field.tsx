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

/** The category of a line of a new request; with an invoice it may stay empty, for the server to take the one it says. */
export default function PortalCategoryField({
    index,
    categories,
    value,
    onChange,
    fromInvoice,
    error,
}: {
    index: number;
    categories: ExpenseOption[];
    value: string;
    onChange: (categoryId: string) => void;
    fromInvoice: boolean;
    error: string | undefined;
}) {
    const id = `expense-line-${index}`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={`${id}-category`}>Categoría</Label>
            <input
                type="hidden"
                name={`lines[${index}][category_id]`}
                value={value}
            />
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={`${id}-category`} className="h-12 w-full">
                    <SelectValue
                        placeholder={
                            fromInvoice
                                ? 'La que diga la factura'
                                : 'Elija una categoría'
                        }
                    />
                </SelectTrigger>
                <SelectContent>
                    {categories.map((category) => (
                        <SelectItem key={category.id} value={category.id}>
                            {category.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {fromInvoice && (
                <p className="text-sm text-muted-foreground">
                    Si no la elige, la tomamos de la factura.
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}
