import { Armchair, Factory } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { CHOICE_CLASS } from '@/lib/seating/choice-class';
import { update } from '@/routes/tenant/seating/profile';
import type { SectorOption, SeatingProfile } from '@/types';

/** The declaration of a center in the side panel: its sector, whether nobody works standing, and a note. */
export default function SectorForm({
    workCenterId,
    sectors,
    profile,
}: {
    workCenterId: string;
    sectors: SectorOption[];
    profile: SeatingProfile | null;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const label = profile === null ? 'Declarar sector' : 'Editar declaración';

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title={label}
            description="Queda con fecha en el expediente del centro."
            form={update.form([tenantSlug, workCenterId])}
            submit="Guardar declaración"
            trigger={
                <SheetTrigger asChild>
                    <Button variant={profile === null ? 'default' : 'outline'}>
                        {label}
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <SettingRow
                        icon={Factory}
                        title="Sector del centro"
                        description="La ley alcanza a servicios, comercio y análogos; a los industriales, solo donde la naturaleza del trabajo permite el asiento."
                    >
                        <fieldset className="grid gap-2">
                            <legend className="sr-only">Sector</legend>
                            {sectors.map((sector) => (
                                <label
                                    key={sector.value}
                                    className={CHOICE_CLASS}
                                >
                                    <input
                                        type="radio"
                                        name="sector"
                                        value={sector.value}
                                        defaultChecked={
                                            profile?.sector === sector.value
                                        }
                                        className="size-5 shrink-0 accent-primary"
                                    />
                                    {sector.label}
                                </label>
                            ))}
                        </fieldset>
                        <InputError message={errors['sector']} />
                    </SettingRow>
                    <SettingRow
                        icon={Armchair}
                        title="Personas de pie"
                        description="Si en este centro nadie trabaja de pie, decláralo: queda con fecha en el expediente."
                    >
                        <input
                            type="hidden"
                            name="no_standing_positions"
                            value="0"
                        />
                        <label className={CHOICE_CLASS}>
                            <input
                                type="checkbox"
                                name="no_standing_positions"
                                value="1"
                                defaultChecked={
                                    profile?.noStandingPositions ?? false
                                }
                                className="size-5 shrink-0 accent-primary"
                            />
                            En este centro nadie trabaja de pie
                        </label>
                        <Textarea
                            name="note"
                            aria-label="Nota de la declaración"
                            placeholder="Nota (opcional)"
                            defaultValue={profile?.note ?? ''}
                            rows={3}
                        />
                        <InputError message={errors['note']} />
                    </SettingRow>
                </>
            )}
        </FormSheet>
    );
}
