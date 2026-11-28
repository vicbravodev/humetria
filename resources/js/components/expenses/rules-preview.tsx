import { ArrowRight } from 'lucide-react';
import { Fragment } from 'react';
import { approvalRoutes } from '@/lib/expenses/rules';
import type { ExpenseRulesDraft } from '@/lib/expenses/rules';

/**
 * «Así quedaría»: the way a request goes with the rules as they are in the form, before saving them; it changes with
 * each control. One request up to the threshold and one above, who approves in order and accounting last, and the terms.
 */
export default function RulesPreview({ rules }: { rules: ExpenseRulesDraft }) {
    const { routes, terms } = approvalRoutes(rules);

    return (
        <section
            aria-label="Así quedaría"
            className="flex flex-col gap-3.5 card p-6 lg:sticky lg:top-4"
        >
            <h2 className="text-caption text-muted-foreground uppercase">
                Así quedaría
            </h2>
            {routes.map((route) => (
                <div key={route.label} className="flex flex-col gap-1.5">
                    <span className="text-meta text-muted-foreground">
                        Solicitud: {route.label}
                    </span>
                    <ol className="flex flex-wrap items-center gap-1.5">
                        {route.chips.map((chip, index) => (
                            <Fragment key={chip}>
                                {index > 0 && (
                                    <ArrowRight
                                        aria-hidden
                                        className="size-3.5 text-muted-foreground"
                                    />
                                )}
                                <li className="rounded-full bg-accent px-2.5 py-1 text-sm font-medium text-primary">
                                    {chip}
                                </li>
                            </Fragment>
                        ))}
                    </ol>
                </div>
            ))}
            <p className="border-t pt-3 text-meta text-muted-foreground">
                {terms}
            </p>
        </section>
    );
}
