import { Megaphone } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings/careers';

/** What the company offers, the first thing a candidate reads: a phrase and a paragraph. */
export default function SettingsCareersProposalRow({
    headline,
    pitch,
    canManage,
}: {
    headline: string | null;
    pitch: string | null;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const written = headline !== null || pitch !== null;

    return (
        <SettingRow
            icon={Megaphone}
            title="Propuesta"
            status={
                <Badge variant={written ? 'secondary' : 'outline'}>
                    {written ? 'Escrita' : 'Sin escribir'}
                </Badge>
            }
            description="Una frase y un párrafo: por qué trabajar con ustedes, en palabras de quien se postula."
            action={
                canManage && (
                    <Button variant="outline" onClick={() => setOpen(true)}>
                        {written ? 'Editar' : 'Escribir'}
                    </Button>
                )
            }
        >
            {written && (
                <div className="grid max-w-[620px] gap-1 rounded-lg border bg-card p-4">
                    {headline !== null && (
                        <p className="font-semibold">{headline}</p>
                    )}
                    {pitch !== null && (
                        <p className="text-sm whitespace-pre-line text-muted-foreground">
                            {pitch}
                        </p>
                    )}
                </div>
            )}
            <FormSheet
                open={open}
                onOpenChange={setOpen}
                title="Propuesta"
                description="Al candidato se le habla de usted."
                form={update.form(tenantSlug)}
                submit="Guardar"
            >
                {(errors) => (
                    <div className="grid gap-5">
                        <div className="grid gap-2">
                            <Label htmlFor="careers-headline">
                                Frase principal
                            </Label>
                            <Input
                                id="careers-headline"
                                name="headline"
                                maxLength={90}
                                defaultValue={headline ?? ''}
                                aria-invalid={
                                    errors['headline'] !== undefined ||
                                    undefined
                                }
                            />
                            <InputError message={errors['headline']} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="careers-pitch">Párrafo</Label>
                            <Textarea
                                id="careers-pitch"
                                name="pitch"
                                rows={6}
                                maxLength={600}
                                defaultValue={pitch ?? ''}
                                aria-invalid={
                                    errors['pitch'] !== undefined || undefined
                                }
                            />
                            <InputError message={errors['pitch']} />
                        </div>
                    </div>
                )}
            </FormSheet>
        </SettingRow>
    );
}
