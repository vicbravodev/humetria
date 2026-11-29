import CenterPicker from '@/components/disclosure/center-picker';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { INCISOS } from '@/lib/disclosure';
import type { Option } from '@/lib/option-search';
import { publish } from '@/routes/tenant/disclosure/policy';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

/**
 * Publishes the draft as the next version (criteria C-50 and C-51): the centers, the incisos of 5.1 it contemplates and the
 * review that every commitment is true in them. Responsibles and resources are asked of the draft: if one is missing the
 * server says which, here.
 */
export default function PublishDialog({
    open,
    onOpenChange,
    documentId,
    centersInUse,
    center = null,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    documentId: string;
    centersInUse: number;
    /** The center whose route it was written from, to go back to it once published. */
    center?: Option | null;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Publicar la política"
            description="Se guarda como la siguiente versión y ya no se puede cambiar: es la evidencia de lo que el centro prometió. Las personas la recibirán por correo para confirmar que la leyeron."
            form={publish.form(
                { tenant: tenantSlug, document: documentId },
                center === null ? {} : { query: { center: center.value } },
            )}
            submit="Publicar"
        >
            {(errors) => (
                <>
                    <CenterPicker
                        inUse={centersInUse}
                        only={center}
                        error={
                            errors['work_center_ids'] ??
                            errors['work_center_ids.0']
                        }
                    />
                    <OptionCardGroup
                        type="checkbox"
                        name="covers[]"
                        legend="La política contempla (numeral 5.1)"
                        options={INCISOS.map(({ value, label }) => ({
                            value,
                            label: (
                                <span>
                                    <span className="mr-1 font-medium">
                                        {value})
                                    </span>
                                    {label}
                                </span>
                            ),
                        }))}
                        defaultValue={INCISOS.map(({ value }) => value)}
                        error={
                            errors['covers'] ??
                            errors['covers.0'] ??
                            errors['covers.1'] ??
                            errors['covers.2']
                        }
                    />
                    <div className="grid gap-2">
                        <div className="flex min-h-11 items-start gap-3 py-3">
                            <Checkbox
                                id="publish-reviewed"
                                name="reviewed"
                                value="1"
                                className="mt-0.5"
                                aria-describedby="publish-reviewed-error"
                            />
                            <Label
                                htmlFor="publish-reviewed"
                                className="text-base font-normal"
                            >
                                Revisé que cada compromiso y principio es cierto
                                en mis centros.
                            </Label>
                        </div>
                        <InputError
                            id="publish-reviewed-error"
                            message={errors['reviewed']}
                        />
                    </div>
                    <InputError message={errors['responsibles']} />
                    <InputError message={errors['resources']} />
                </>
            )}
        </FormDialog>
    );
}
