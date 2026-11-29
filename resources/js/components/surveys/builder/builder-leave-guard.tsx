import DiscardChangesDialog from '@/components/humetria/discard-changes-dialog';
import { useLeaveGuard } from '@/hooks/use-leave-guard';

/** Leaving the builder with changes not saved asks first: «Seguir editando» stays, «Descartar» goes on to the page asked for. */
export default function BuilderLeaveGuard({ changed }: { changed: boolean }) {
    const guard = useLeaveGuard(changed);

    return (
        <DiscardChangesDialog
            open={guard.leaving}
            onOpenChange={(open) => !open && guard.stay()}
            onDiscard={guard.leave}
            description="Lo que cambiaste en la encuesta se pierde si sales sin guardar."
        />
    );
}
