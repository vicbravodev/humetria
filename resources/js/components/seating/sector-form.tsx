import { Armchair, Factory } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import OptionCard from '@/components/humetria/option-card';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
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
                        <OptionCardGroup
                            name="sector"
                            legend="Sector"
                            legendHidden
                            options={sectors}
                            defaultValue={profile?.sector ?? undefined}
                            error={errors['sector']}
                        />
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
                        <OptionCard
                            type="checkbox"
                            name="no_standing_positions"
                            value="1"
                            defaultChecked={
                                profile?.noStandingPositions ?? false
                            }
                        >
                            En este centro nadie trabaja de pie
                        </OptionCard>
                        <Label htmlFor="seating-profile-note" optional>
                            Nota de la declaración
                        </Label>
                        <Textarea
                            id="seating-profile-note"
                            name="note"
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
