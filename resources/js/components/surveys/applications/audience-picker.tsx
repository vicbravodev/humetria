import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import ChosenList from '@/components/surveys/applications/chosen-list';
import OptionCard from '@/components/humetria/option-card';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { NewApplicationForm } from '@/hooks/use-new-application';
import { serverSource } from '@/lib/server-options';
import {
    addChoice,
    peopleLabel,
    removeChoice,
} from '@/lib/surveys/new-application';
import { options as areaOptions } from '@/routes/tenant/areas';
import { options as centerOptions } from '@/routes/tenant/work-centers';

/**
 * «A quién se invita»: the whole company, or the people of some work centers and areas, each searched on the server and
 * added one by one.
 */
export default function AudiencePicker({ form }: { form: NewApplicationForm }) {
    const tenantSlug = useTenantSlug();
    const { state, change, errors } = form;
    const error =
        errors['audience'] ??
        errors['audience.work_center_ids'] ??
        errors['audience.area_ids'];

    return (
        <fieldset className="flex flex-col gap-3 border-t pt-4">
            <legend className="float-left w-full">
                <h3 className="font-medium">A quién se invita</h3>
            </legend>
            <OptionCard
                name="audience"
                value="all"
                checked={state.everyone}
                hint={
                    form.people.everyone === null
                        ? 'Cada persona activa de Organización.'
                        : `${peopleLabel(form.people.everyone)} activas en Organización.`
                }
                onChange={() => change({ everyone: true })}
            >
                Toda la empresa
            </OptionCard>
            <OptionCard
                name="audience"
                value="some"
                checked={!state.everyone}
                hint={
                    form.people.some === null
                        ? 'Solo las personas de los centros y áreas que elijas.'
                        : peopleLabel(form.people.some)
                }
                onChange={() => change({ everyone: false })}
            >
                Por centro y área
            </OptionCard>
            {!state.everyone && (
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="audience-center">
                            Centros de trabajo
                        </Label>
                        <Combobox
                            id="audience-center"
                            name="center_search"
                            source={serverSource(centerOptions.url(tenantSlug))}
                            placeholder="Busca y agrega un centro"
                            onChange={(center) =>
                                change({
                                    centers: addChoice(state.centers, center),
                                })
                            }
                        />
                        <ChosenList
                            label="Centros elegidos"
                            chosen={state.centers}
                            onRemove={(value) =>
                                change({
                                    centers: removeChoice(state.centers, value),
                                })
                            }
                        />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="audience-area">Áreas</Label>
                        <Combobox
                            id="audience-area"
                            name="area_search"
                            source={serverSource(areaOptions.url(tenantSlug))}
                            placeholder="Busca y agrega un área"
                            onChange={(area) =>
                                change({ areas: addChoice(state.areas, area) })
                            }
                        />
                        <ChosenList
                            label="Áreas elegidas"
                            chosen={state.areas}
                            onRemove={(value) =>
                                change({
                                    areas: removeChoice(state.areas, value),
                                })
                            }
                        />
                    </div>
                </div>
            )}
            <InputError message={error} />
            <p className="text-sm text-muted-foreground">
                Cada persona recibe su enlace por el canal que tiene encendido.
                Los recordatorios salen por el mismo canal que su invitación,
                solo a quien no ha contestado.
            </p>
        </fieldset>
    );
}
