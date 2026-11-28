import ConfirmDialog from '@/components/humetria/confirm-dialog';

/**
 * Asks before a form with changes closes (FormSheet, FormDialog): «Seguir editando» keeps what was written and has the
 * focus, so Enter or Escape never lose it by accident; «Descartar» closes the form.
 */
export default function DiscardChangesDialog({
    open,
    onOpenChange,
    onDiscard,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDiscard: () => void;
}) {
    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title="¿Descartar los cambios?"
            description="Lo que escribiste en este formulario se pierde si lo cierras ahora."
            confirmLabel="Descartar"
            dismissLabel="Seguir editando"
            onConfirm={onDiscard}
        />
    );
}
