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

/** The category of what the person spent, beside its day; with an invoice it may stay empty, for the server to take its own. */
export default function PortalSpentCategory({
    name,
    categories,
    choice,
    error,
}: {
    name: string;
    categories: ExpenseOption[];
    choice: {
        value: string;
        onChange: (categoryId: string) => void;
        invoiced: boolean;
    };
    error: string | undefined;
}) {
    return (
        <div className="grid min-w-0 content-start gap-2">
            <Label htmlFor="expense-line-0-category">Categoría</Label>
            <input type="hidden" name={name} value={choice.value} />
            <Select value={choice.value} onValueChange={choice.onChange}>
                <SelectTrigger
                    id="expense-line-0-category"
                    className="h-12 w-full"
                >
                    <SelectValue
                        placeholder={
                            choice.invoiced ? 'La de la factura' : 'Elija'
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
            <InputError message={error} />
        </div>
    );
}
