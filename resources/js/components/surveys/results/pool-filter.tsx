import { Link, router } from '@inertiajs/react';
import Combobox from '@/components/humetria/combobox';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { results } from '@/routes/tenant/surveys';
import { values } from '@/routes/tenant/surveys/fields';
import type { SurveyField } from '@/types';

/** What a sum takes: one field of the survey and one value it took; each choice reads the sum again from the server. */
export default function PoolFilter({
    surveyId,
    fields,
    field,
    value,
    children,
}: {
    surveyId: string;
    fields: SurveyField[];
    field: SurveyField | null;
    value: string | null;
    children: string;
}) {
    const tenantSlug = useTenantSlug();
    const visit = (query: Record<string, string>) =>
        router.get(
            results.url([tenantSlug, surveyId], { query }),
            {},
            { preserveScroll: true },
        );

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-label="Qué se suma"
        >
            {fields.length > 0 && (
                <div className="flex flex-wrap items-end gap-3">
                    <div className="flex w-full flex-col gap-2 sm:w-56">
                        <Label htmlFor="pool-field">Comparar por</Label>
                        <Select
                            value={field?.key ?? ''}
                            onValueChange={(key) => visit({ field: key })}
                        >
                            <SelectTrigger id="pool-field">
                                <SelectValue placeholder="Elige un campo" />
                            </SelectTrigger>
                            <SelectContent>
                                {fields.map((option) => (
                                    <SelectItem
                                        key={option.key}
                                        value={option.key}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    {field !== null && (
                        <div className="flex w-full flex-col gap-2 sm:w-72">
                            <Label htmlFor="pool-value">Valor</Label>
                            <Combobox
                                key={field.key}
                                id="pool-value"
                                name="value"
                                placeholder={`Elige un valor de ${field.label}`}
                                source={serverSource(
                                    values.url([
                                        tenantSlug,
                                        surveyId,
                                        field.key,
                                    ]),
                                )}
                                defaultValue={
                                    value === null
                                        ? undefined
                                        : { value, label: value }
                                }
                                onChange={(option) =>
                                    visit({
                                        field: field.key,
                                        value: option.value,
                                    })
                                }
                            />
                        </div>
                    )}
                    {field !== null && (
                        <Button variant="ghost" asChild>
                            <Link href={results.url([tenantSlug, surveyId])}>
                                Quitar filtro
                            </Link>
                        </Button>
                    )}
                </div>
            )}
            <p className="text-sm text-muted-foreground">{children}</p>
        </section>
    );
}
