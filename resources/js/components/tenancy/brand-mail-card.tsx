import { Form, usePage } from '@inertiajs/react';
import { Mail, Reply } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
import SettingRow from '@/components/humetria/setting-row';
import BrandReplyToField from '@/components/tenancy/brand-reply-to-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/brand/mail';
import type { BrandPage } from '@/types';

/** The «Correo» card of «Marca»: the name in its people's inbox, and the address their replies reach once confirmed. */
export default function BrandMailCard({
    page,
}: {
    page: Pick<BrandPage, 'senderName' | 'replyTo' | 'replyToConfirmed'>;
}) {
    const slug = useTenantSlug();
    const tradeName = usePage().props.brand?.name ?? '';
    const status =
        page.replyTo === null ? null : page.replyToConfirmed ? (
            <Badge variant="secondary">Confirmado</Badge>
        ) : (
            <Badge variant="warning">Pendiente de confirmar</Badge>
        );

    return (
        <Form
            {...update.form(slug)}
            options={{ preserveScroll: true }}
            aria-label="Correo"
            className="flex flex-col gap-6 card p-6 [&>section:first-child]:border-t-0 [&>section:first-child]:pt-0"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <>
                    <SettingRow
                        icon={Mail}
                        title="Nombre del remitente"
                        description="Así aparecen los correos en la bandeja de tu gente. La dirección sigue siendo la de Humetría, verificada para que no caigan en spam."
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="sender-name">
                                Nombre del remitente
                            </Label>
                            <Input
                                id="sender-name"
                                name="sender_name"
                                defaultValue={page.senderName ?? ''}
                                placeholder={tradeName}
                                maxLength={80}
                                aria-describedby="sender-name-hint"
                            />
                            <p
                                id="sender-name-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Por omisión, tu nombre comercial.
                            </p>
                            <InputError message={errors['sender_name']} />
                        </div>
                    </SettingRow>
                    <SettingRow
                        icon={Reply}
                        title="Correo de respuesta"
                        status={status}
                        description="Si alguien de tu gente contesta un correo, le llega a esta dirección y no a Humetría. Te mandamos un enlace para confirmarla antes de usarla."
                    >
                        <BrandReplyToField
                            current={page.replyTo}
                            confirmed={page.replyToConfirmed}
                            error={errors['reply_to']}
                        />
                    </SettingRow>
                    <div className="flex justify-end border-t pt-4">
                        <Button loading={processing} done={recentlySuccessful}>
                            Guardar
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
