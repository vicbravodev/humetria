import { router } from '@inertiajs/react';
import { useState } from 'react';
import BuilderLeaveGuard from '@/components/surveys/builder/builder-leave-guard';
import { Button } from '@/components/ui/button';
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

/**
 * «Descartar cambios» and «Guardar» while the version is edited, with the question before leaving it unsaved; «Crear versión
 * nueva» once the latest is frozen.
 */
export default function BuilderActions({
    surveyId,
    editing,
}: {
    surveyId: string;
    editing: BuilderEditing;
}) {
    const tenantSlug = useTenantSlug();
    // Busy while it goes: a second click would be refused (the version is already new) and leave the person on this one.
    const [busy, setBusy] = useState(false);

    if (editing.canStartVersion) {
        return (
            <Button
                loading={busy}
                onClick={() =>
                    router.post(
                        startVersion.url([tenantSlug, surveyId]),
                        {},
                        {
                            onStart: () => setBusy(true),
                            onFinish: () => setBusy(false),
                        },
                    )
                }
            >
                Crear versión nueva
            </Button>
        );
    }

    return editing.editable ? (
        <>
            <BuilderLeaveGuard changed={editing.changed} />
            <Button
                variant="outline"
                disabled={!editing.changed || editing.saving}
                onClick={editing.onDiscard}
            >
                Descartar cambios
            </Button>
            <Button loading={editing.saving} onClick={editing.onSave}>
                Guardar
            </Button>
        </>
    ) : null;
}
