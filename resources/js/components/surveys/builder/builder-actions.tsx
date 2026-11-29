import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store as startVersion } from '@/routes/tenant/surveys/versions';

export type BuilderEditing = {
    editable: boolean;
    canStartVersion: boolean;
    changed: boolean;
    saving: boolean;
    onSave: () => void;
    onDiscard: () => void;
};

/** «Descartar cambios» and «Guardar» while the version is edited; «Crear versión nueva» once the latest is frozen. */
export default function BuilderActions({
    surveyId,
    editing,
}: {
    surveyId: string;
    editing: BuilderEditing;
}) {
    const tenantSlug = useTenantSlug();

    if (editing.canStartVersion) {
        return (
            <Button
                onClick={() =>
                    router.post(startVersion.url([tenantSlug, surveyId]))
                }
            >
                Crear versión nueva
            </Button>
        );
    }

    return editing.editable ? (
        <>
            <Button
                variant="outline"
                disabled={!editing.changed || editing.saving}
                onClick={editing.onDiscard}
            >
                Descartar cambios
            </Button>
            <Button disabled={editing.saving} onClick={editing.onSave}>
                {editing.saving && <Spinner />}
                Guardar
            </Button>
        </>
    ) : null;
}
