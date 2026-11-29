import { Link } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import ExtendDialog from '@/components/surveys/applications/extend-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    close,
    destroy,
    edit,
    launch,
    remind,
} from '@/routes/tenant/surveys/applications';
import type { ApplicationCan, ApplicationDetail } from '@/types';

/** What whoever manages an application may do now: change, delete or launch a draft, extend or close one running, remind a roster. */
export default function ApplicationActions({
    surveyId,
    application,
    can,
}: {
    surveyId: string;
    application: ApplicationDetail;
    can: ApplicationCan;
}) {
    const tenantSlug = useTenantSlug();
    const [extending, setExtending] = useState(false);
    const args: [string, string, string] = [
        tenantSlug,
        surveyId,
        application.id,
    ];
    const roster = application.entry === 'roster';

    return (
        <>
            {can.extend && (
                <>
                    <Button
                        variant="outline"
                        onClick={() => setExtending(true)}
                    >
                        Extender cierre
                    </Button>
                    <ExtendDialog
                        surveyId={surveyId}
                        applicationId={application.id}
                        closesOn={application.closesOn}
                        open={extending}
                        onOpenChange={setExtending}
                    />
                </>
            )}
            {can.close && (
                <ConfirmDialog
                    trigger={<Button variant="outline">Cerrar ahora</Button>}
                    title={`¿Cerrar «${application.name}»?`}
                    description="Deja de tomar respuestas en este momento y no se vuelve a abrir. Los enlaces que nadie usó dejan de servir."
                    confirmLabel="Cerrar aplicación"
                    form={close.form(args)}
                    preserveScroll
                />
            )}
            {can.remind && (
                <ConfirmDialog
                    trigger={<Button>Enviar recordatorio</Button>}
                    title="¿Enviar recordatorio?"
                    description="Sale por correo, con el mismo enlace, solo a quien no ha contestado. Se puede recordar una vez al día."
                    confirmLabel="Enviar recordatorio"
                    destructive={false}
                    form={remind.form(args)}
                    preserveScroll
                />
            )}
            {can.launch && (
                <>
                    <ConfirmDialog
                        trigger={
                            <Button variant="outline">Eliminar borrador</Button>
                        }
                        title={`¿Eliminar «${application.name}»?`}
                        description="Se borra el borrador; nada salió y nadie lo contestó. No se puede deshacer."
                        confirmLabel="Eliminar borrador"
                        form={destroy.form(args)}
                    />
                    <Button variant="outline" asChild>
                        <Link href={edit.url(args)}>Editar</Link>
                    </Button>
                </>
            )}
            {can.launch && (
                <ConfirmDialog
                    trigger={<Button>Lanzar aplicación</Button>}
                    title={`¿Lanzar «${application.name}»?`}
                    description={
                        roster
                            ? 'Se congela la versión y cada persona recibe su enlace personal el día que abre. Cómo llega ya no cambia.'
                            : 'Se congela la versión y se crean el enlace y su QR. Cómo llega ya no cambia.'
                    }
                    confirmLabel="Lanzar"
                    destructive={false}
                    form={launch.form(args)}
                    preserveScroll
                />
            )}
        </>
    );
}
