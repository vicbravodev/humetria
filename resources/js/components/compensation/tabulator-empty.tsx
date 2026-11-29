import { Layers } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';

/** When the search leaves no category, or the company has none yet. */
export default function TabulatorEmpty({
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
                icon={Layers}
                title="Ninguna categoría coincide"
                action={
                    <Button variant="outline" onClick={onClear}>
                        Quitar filtros
                    </Button>
                }
            >
                Cambia la búsqueda para ver más categorías y niveles.
            </EmptyState>
        );
    }

    return (
        <EmptyState
            icon={Layers}
            title="Todavía no hay tabulador"
            action={create}
        >
            Captura el salario de una categoría y nivel con «Nuevo salario», o
            carga el padrón con categoría y nivel: aparecerán aquí para ponerles
            su salario.
        </EmptyState>
    );
}
