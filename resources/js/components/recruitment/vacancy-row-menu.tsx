import { router } from '@inertiajs/react';
import { Archive, CirclePause, Copy, Kanban, Pencil, Send } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { copyAd } from '@/lib/recruitment/share';
import {
    ad,
    close,
    edit,
    open as publish,
    pause,
    show,
} from '@/routes/tenant/recruitment/vacancies';
import type { VacancyRow } from '@/types';

/** What a vacancy can do from the list: see its process, edit it, copy its ad, publish or pause it, and close it with its reason. */
export default function VacancyRowMenu({ vacancy }: { vacancy: VacancyRow }) {
    const tenantSlug = useTenantSlug();
    const [closing, setClosing] = useState(false);
    const route = { tenant: tenantSlug, vacancy: vacancy.id };
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });
    const items: RowMenuItem[] = [
        { label: 'Ver proceso', icon: Kanban, href: show(route) },
        { label: 'Editar vacante', icon: Pencil, href: edit(route) },
        ...(vacancy.status === 'open' || vacancy.status === 'paused'
            ? [
                  {
                      label: 'Copiar anuncio',
                      icon: Copy,
                      onSelect: () => void copyVacancyAd(ad.url(route)),
                  },
              ]
            : []),
        ...(vacancy.status === 'open'
            ? [
                  {
                      label: 'Pausar publicación',
                      icon: CirclePause,
                      onSelect: () => post(pause.url(route)),
                  },
              ]
            : []),
        ...(vacancy.status === 'paused' || vacancy.status === 'draft'
            ? [
                  {
                      label: 'Publicar vacante',
                      icon: Send,
                      onSelect: () => post(publish.url(route)),
                  },
              ]
            : []),
        ...(vacancy.status === 'closed'
            ? []
            : [
                  {
                      label: 'Cerrar vacante',
                      icon: Archive,
                      destructive: true,
                      onSelect: () => setClosing(true),
                  },
              ]),
    ];

    return (
        <>
            <RowMenu label={`Acciones de ${vacancy.title}`} items={items} />
            <FormDialog
                open={closing}
                onOpenChange={setClosing}
                title="Cerrar vacante"
                description="Deja de recibir postulaciones y sus plazas abiertas se cancelan; las cubiertas se quedan. Las postulaciones aún en proceso terminan sin correo: si quieres avisarles, recházalas antes desde el proceso."
                form={close.form(route)}
                submit="Cerrar vacante"
                tone="destructive"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Label htmlFor={`close-${vacancy.id}`}>Motivo</Label>
                        <Input
                            id={`close-${vacancy.id}`}
                            name="reason"
                            maxLength={160}
                            placeholder="Por ejemplo: se cubrió con personal interno"
                            aria-invalid={
                                errors['reason'] !== undefined || undefined
                            }
                        />
                        <InputError
                            message={errors['reason'] ?? errors['vacancy']}
                        />
                    </div>
                )}
            </FormDialog>
        </>
    );
}

/** The ad is asked for only now, never with the list: then onto the clipboard, and a toast says how it went. */
async function copyVacancyAd(url: string): Promise<void> {
    const result = await copyAd(navigator, () =>
        fetch(url, { headers: { Accept: 'application/json' } }).then(
            (response) => (response.ok ? response.json() : null),
        ),
    );

    if (result === 'copied') {
        toast.success('Anuncio copiado');
    } else {
        toast.error('No pudimos copiar el anuncio. Inténtalo de nuevo.');
    }
}
