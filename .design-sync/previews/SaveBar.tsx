import { SaveBar } from 'humetria';

// Floats at the bottom while a settings form scrolls: what changed, «Descartar» and the submit.
export const WithChanges = () => (
    <div className="w-[560px]">
        <SaveBar status="2 cambios sin guardar: tope de comidas y aprobación de anticipos." label="Guardar cambios" processing={false} onDiscard={() => undefined} />
    </div>
);

export const NothingToDiscard = () => (
    <div className="w-[560px]">
        <SaveBar status="Sin cambios." label="Guardar cambios" processing={false} />
    </div>
);

export const Saving = () => (
    <div className="w-[560px]">
        <SaveBar status="Guardando los permisos de Laura Garza." label="Guardar permisos" processing />
    </div>
);
