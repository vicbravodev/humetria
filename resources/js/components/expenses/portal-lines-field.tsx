import { Plus } from 'lucide-react';
import { useState } from 'react';
import PortalLineField from '@/components/expenses/portal-line-field';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import type { ExpenseOption } from '@/types';

/** The most lines a request takes (PortalExpenseRequest::MOST_LINES). */
const MOST_LINES = 20;

/** What the advance is estimated in: one line per category, as many as the person adds, never fewer than one. */
export default function PortalLinesField({
    categories,
    errors,
}: {
    categories: ExpenseOption[];
    errors: Record<string, string | undefined>;
}) {
    // Each line keeps a key of its own, so taking one out never moves what was typed in the others.
    const [keys, setKeys] = useState([0]);

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 text-base font-medium">Conceptos</legend>
            {keys.map((key, index) => (
                <PortalLineField
                    key={key}
                    index={index}
                    categories={categories}
                    errors={errors}
                    {...(keys.length > 1
                        ? {
                              onRemove: () =>
                                  setKeys((current) =>
                                      current.filter((other) => other !== key),
                                  ),
                          }
                        : {})}
                />
            ))}
            <InputError message={errors['lines']} />
            {keys.length < MOST_LINES && (
                <Button
                    type="button"
                    variant="outline"
                    className="w-fit"
                    onClick={() =>
                        setKeys((current) => [
                            ...current,
                            Math.max(...current) + 1,
                        ])
                    }
                >
                    <Plus aria-hidden />
                    Agregar concepto
                </Button>
            )}
        </fieldset>
    );
}
