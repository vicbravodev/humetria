import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ExpenseOption } from '@/types';

const ALL = 'all';

/** Narrows the dashboard to one category or project of the company (a short catalog), or to all. */
export default function DashboardCatalogSelect({
    field,
    value,
    onChange,
}: {
    field: { id: string; label: string; all: string; options: ExpenseOption[] };
    value: string | null;
    onChange: (value: string | null) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={field.id}>{field.label}</Label>
            <Select
                value={value ?? ALL}
                onValueChange={(chosen) =>
                    onChange(chosen === ALL ? null : chosen)
                }
            >
                <SelectTrigger id={field.id} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>{field.all}</SelectItem>
                    {field.options.map((option) => (
                        <SelectItem key={option.id} value={option.id}>
                            {option.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
