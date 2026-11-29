import { UserRoundPen } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';

/** When the search leaves no person, or nobody has an individual salary yet. */
export default function OverridesEmpty({
    filtered,
    onClear,
    create,
}: {
    filtered: boolean;
    /** Takes the search away. */
    onClear: () => void;
    /** The button of the header that adds the first one. */
    create: ReactNode;
}) {
    if (filtered) {
        return (
            <EmptyState
                icon={UserRoundPen}
                title="Nadie coincide"
                action={
                    <Button variant="outline" onClick={onClear}>
                        Quitar filtros
                    </Button>
                }
            >
                Cambia la búsqueda para ver más personas.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={UserRoundPen}
            title="Nadie tiene sueldo individual"
            action={create}
        >
            Casi todos cobran el salario de su categoría y nivel. Si alguien
            gana otra cosa, captúralo aquí con su ID de la empresa y se
            calculará con ese sueldo.
        </EmptyState>
    );
}
