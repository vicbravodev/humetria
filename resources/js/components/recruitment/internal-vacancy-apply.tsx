import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { apply } from '@/routes/portal/internal-jobs';

/**
 * «Postularme», one click, beside `read` («Ver el puesto»). When an AI helps in the vacancy the person reads it here,
 * above the button: the notice is recorded with the application. When it cannot be taken, the reason shows here too.
 */
export default function InternalVacancyApply({
    slug,
    vacancyId,
    ai,
    read,
}: {
    slug: string;
    vacancyId: string;
    ai: boolean;
    read: ReactNode;
}) {
    return (
        <Form
            {...apply.form({ tenant: slug, vacancy: vacancyId })}
            options={{ preserveScroll: true }}
            className="flex flex-col gap-2.5"
        >
            {({ processing, errors }) => (
                <>
                    {errors['vacancy'] !== undefined && (
                        <Notice>{errors['vacancy']}</Notice>
                    )}
                    {ai && (
                        <p className="text-muted-foreground">
                            En este puesto una herramienta de inteligencia
                            artificial ayuda a Recursos Humanos a comparar los
                            CV con la vacante. Puede oponerse desde el enlace
                            que le enviaremos por correo.
                        </p>
                    )}
                    <div className="flex gap-2">
                        {read}
                        <Button
                            type="submit"
                            className="h-12 flex-1 text-base"
                            disabled={processing}
                        >
                            Postularme
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
