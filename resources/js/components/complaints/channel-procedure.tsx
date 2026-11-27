import { Pencil } from 'lucide-react';
import { useState } from 'react';
import ChannelSettingsFields from '@/components/complaints/channel-settings-fields';
import ProcedureFacts from '@/components/complaints/procedure-facts';
import FormSheet from '@/components/humetria/form-sheet';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/complaints/channel';
import type { ChannelBounds, ChannelSettings } from '@/types';

/**
 * «Cómo se atiende» (board V4-Quejas-Canal): the procedure the people read before writing, and the deadlines the company set —
 * not the norm's — with the way to change them.
 */
export default function ChannelProcedure({
    settings,
    bounds,
}: {
    settings: ChannelSettings;
    bounds: ChannelBounds;
}) {
    const tenantSlug = useTenantSlug();
    const [editing, setEditing] = useState(false);

    return (
        <section
            aria-labelledby="procedure"
            className="flex flex-col gap-5 card p-6"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex max-w-[560px] flex-col gap-1">
                    <h2
                        id="procedure"
                        className="text-xl leading-7 font-semibold"
                    >
                        Cómo se atiende
                    </h2>
                    <p className="text-muted-foreground">
                        Las personas lo leen antes de escribir. Escríbelo en
                        lenguaje sencillo, en primera persona de la empresa.
                    </p>
                </div>
                <FormSheet
                    open={editing}
                    onOpenChange={setEditing}
                    title="Cómo se atiende"
                    description="El procedimiento y los plazos que leen las personas antes de presentar una queja."
                    form={update.form(tenantSlug)}
                    submit="Guardar ajustes"
                    trigger={
                        <SheetTrigger asChild>
                            <Button variant="outline">
                                <Pencil aria-hidden />
                                Editar
                            </Button>
                        </SheetTrigger>
                    }
                >
                    {(errors) => (
                        <ChannelSettingsFields
                            settings={settings}
                            bounds={bounds}
                            errors={errors}
                        />
                    )}
                </FormSheet>
            </div>
            <p className="whitespace-pre-line">{settings.procedure}</p>
            <ProcedureFacts
                acknowledgeWithinDays={settings.acknowledgeWithinDays}
                resolveWithinDays={settings.resolveWithinDays}
                retentionMonths={settings.retentionMonths}
            />
            <p className="text-caption text-muted-foreground">
                Estos plazos los fijas tú; la norma no los marca. Al vencer la
                conservación, se borra el contenido y queda solo un registro sin
                datos personales.
            </p>
        </section>
    );
}
