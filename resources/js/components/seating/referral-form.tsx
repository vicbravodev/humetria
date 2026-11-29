import { Form } from '@inertiajs/react';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/seating/referrals';

/** Records a referral to medical attention, or «evaluated, no referral», with its date and a note without clinical detail. */
export default function ReferralForm({
    assessmentId,
}: {
    assessmentId: string;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <Form
            {...store.form([tenantSlug, assessmentId])}
            options={{ preserveScroll: true }}
            resetOnSuccess
            noValidate
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <OptionCardGroup
                        name="referred"
                        legend="Qué se hizo"
                        columns={2}
                        options={[
                            { value: '1', label: 'Se canalizó' },
                            { value: '0', label: 'Evaluada, sin canalización' },
                        ]}
                        error={errors['referred']}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="referred-on">Fecha</Label>
                        <DatePicker
                            id="referred-on"
                            name="referred_on"
                            invalid={errors['referred_on'] !== undefined}
                        />
                        <InputError message={errors['referred_on']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="referral-note" optional>
                            Nota, sin detalle clínico
                        </Label>
                        <Textarea id="referral-note" name="note" rows={2} />
                        <InputError message={errors['note']} />
                    </div>
                    <Button
                        loading={processing}
                        variant="outline"
                        className="w-fit"
                    >
                        Registrar
                    </Button>
                </>
            )}
        </Form>
    );
}
