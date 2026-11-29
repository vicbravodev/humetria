import ConfirmDialog from '@/components/humetria/confirm-dialog';

/**
 * Asks before a form with changes closes (FormSheet, FormDialog): «Seguir editando» keeps what was written and has the
 * focus, so Enter or Escape never lose it by accident; «Descartar» closes the form. The portal (BottomSheet) says it in
 * usted with `description`.
 */
export default function DiscardChangesDialog({
    open,
    onOpenChange,
    onDiscard,
    description = 'Lo que escribiste en este formulario se pierde si lo cierras ahora.',
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDiscard: () => void;
    description?: string;
}) {
    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            title="¿Descartar los cambios?"
            description={description}
            confirmLabel="Descartar"
            dismissLabel="Seguir editando"
            onConfirm={onDiscard}
        />
    );
}
