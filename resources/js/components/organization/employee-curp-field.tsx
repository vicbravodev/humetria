import { useState } from 'react';
import FormField from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { curpHint, maskedCurp } from '@/lib/employee-curp';
import type { CurpDue } from '@/types';

/**
 * A person's CURP, which the record for the authority names them by (Disposición Cuarta, fr. III). One on file shows only
 * its last four characters, with a button to write another; without one, the field says it is pending and since when the
 * record asks for it. An empty field leaves the one on file.
 */
export default function EmployeeCurpField({
    tail,
    due,
    error,
    pending,
}: {
    /** The last four characters of the CURP on file; null without one. */
    tail: string | null;
    due: CurpDue | null;
    error: string | undefined;
    /** A person already in the company without a CURP: the field says it is pending. */
    pending: boolean;
}) {
    const [changing, setChanging] = useState(false);

    if (tail !== null && !changing && error === undefined) {
        return (
            <div className="grid gap-2">
                <p className="text-sm leading-5 font-medium">CURP</p>
                <div className="flex flex-wrap items-center gap-3">
                    <span className="ph-mask font-mono text-sm tabular-nums">
                        {maskedCurp(tail)}
                    </span>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setChanging(true)}
                    >
                        Cambiar
                    </Button>
                </div>
                <p className="text-caption text-muted-foreground">
                    Se guarda cifrada; aquí solo se ven sus últimos cuatro
                    caracteres.
                </p>
            </div>
        );
    }

    return (
        <div className="relative">
            {pending && (
                <Badge variant="warning" className="absolute end-0 top-0">
                    Pendiente
                </Badge>
            )}
            <FormField
                name="curp"
                idPrefix="employee"
                label="CURP"
                optional={!pending}
                hint={curpHint(due)}
                error={error}
                maxLength={18}
                autoCapitalize="characters"
                autoComplete="off"
                spellCheck={false}
                className="font-mono uppercase"
            />
        </div>
    );
}
