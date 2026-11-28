import { Form } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { answer } from '@/routes/tenant/recruitment/offers';
import type { SelectedOffer } from '@/types';

const ANSWERS = [
    { value: '1', label: 'Aceptó' },
    { value: '0', label: 'Declinó' },
] as const;

/**
 * «Respaldo manual»: the person answered by phone or on paper. RH records which answer, the day and the signed letter if
 * there is one; the audit trail keeps who recorded it.
 */
export default function OfferRecord({
    offer,
    today,
}: {
    offer: SelectedOffer;
    today: string;
}) {
    const tenant = useTenantSlug();
    const [accept, setAccept] = useState<'1' | '0'>('1');

    return (
        <section
            aria-labelledby="record-answer"
            className="flex min-w-0 flex-[1_1_320px] flex-col gap-6 rounded-[14px] border bg-card p-6"
        >
            <div className="flex flex-col gap-1">
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    Respaldo manual
                </p>
                <h2 id="record-answer" className="text-xl font-semibold">
                    Registrar la respuesta de {offer.candidate}
                </h2>
                <p className="text-sm text-muted-foreground">
                    Úsalo si respondió por teléfono o en papel. Queda en la
                    bitácora con tu nombre.
                </p>
            </div>
            <Form
                {...answer.form({ tenant, offer: offer.id })}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <InputError message={errors['offer']} />
                        <PillChoice
                            name="accept"
                            legend="Su respuesta"
                            options={[...ANSWERS]}
                            value={accept}
                            onChange={setAccept}
                        />
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="answered_on">
                                {accept === '1'
                                    ? 'Fecha en que aceptó'
                                    : 'Fecha en que declinó'}
                            </Label>
                            <DatePicker
                                id="answered_on"
                                name="answered_on"
                                required
                                min={offer.terms.sentOn ?? undefined}
                                max={today}
                                defaultValue={today}
                                invalid={errors['answered_on'] !== undefined}
                            />
                            <InputError message={errors['answered_on']} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <p className="text-sm font-medium">
                                Carta firmada (opcional)
                            </p>
                            <FileDropZone
                                id="letter"
                                name="letter"
                                accept="application/pdf,image/jpeg,image/png,.docx"
                                icon={Upload}
                                title="Sube la carta firmada"
                                hint="PDF, Word, JPG o PNG de hasta 10 MB."
                                invalid={errors['letter'] !== undefined}
                            />
                            <InputError message={errors['letter']} />
                        </div>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="self-start"
                        >
                            {accept === '1'
                                ? 'Registrar aceptación'
                                : 'Registrar que declinó'}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
