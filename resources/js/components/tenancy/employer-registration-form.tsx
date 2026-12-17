import { Form } from '@inertiajs/react';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { formatEmployerRegistration } from '@/lib/employer-registration';
import { update } from '@/routes/tenant/legal';

/** The company's employer registration with the IMSS, the one its centers use unless they have their own. */
export default function EmployerRegistrationForm({
    registration,
}: {
    registration: string | null;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <section
            aria-labelledby="legal-imss"
            className="flex flex-col gap-4 card p-6"
        >
            <div className="flex flex-col gap-1">
                <h2 id="legal-imss" className="text-card-title">
                    Registro patronal del IMSS
                </h2>
                <p className="text-sm text-muted-foreground">
                    El de la empresa. Cada centro de trabajo lo usa, salvo los
                    que tengan uno propio.
                </p>
            </div>
            <Form
                {...update.form(tenantSlug)}
                options={{ preserveScroll: true }}
                noValidate
                className="flex flex-col gap-4"
            >
                {({ processing, errors, recentlySuccessful }) => (
                    <>
                        <div className="max-w-[360px]">
                            <FormField
                                key={registration}
                                name="employer_registration"
                                idPrefix="legal"
                                label="Registro patronal"
                                optional
                                className="font-mono"
                                autoComplete="off"
                                maxLength={20}
                                defaultValue={
                                    registration === null
                                        ? ''
                                        : formatEmployerRegistration(
                                              registration,
                                          )
                                }
                                hint="Una letra y diez dígitos, como en la tarjeta del IMSS. Puedes escribirlo con o sin guiones."
                                error={errors['employer_registration']}
                            />
                        </div>
                        <div>
                            <Button
                                loading={processing}
                                done={recentlySuccessful}
                                disabled={processing}
                            >
                                Guardar
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}
